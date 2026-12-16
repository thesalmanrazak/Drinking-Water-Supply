<?php
/**
 * Private profile-image storage and upload helpers.
 * Images are served through profile-image.php so role access is enforced.
 */
function profile_image_upload(PDO $pdo, int $userId, string $role, int $supplierId, array $file): string {
    $allowedRoles = ['customer', 'owner', 'rider'];
    if (!in_array($role, $allowedRoles, true)) {
        throw new Exception('Profile image upload is not available for this account.');
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception('Please choose an image to upload.');
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new Exception('Image must be 5 MB or smaller.');
    }
    $tmp = $file['tmp_name'] ?? '';
    if (!$tmp || !is_uploaded_file($tmp)) {
        throw new Exception('The uploaded image could not be verified.');
    }
    $imageInfo = @getimagesize($tmp);
    if (!$imageInfo) {
        throw new Exception('Please upload a valid image file.');
    }
    // Use the MIME type detected from the image itself. This avoids requiring
    // PHP's optional Fileinfo extension on local WAMP installations.
    $mime = $imageInfo['mime'] ?? '';
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new Exception('Only JPG, PNG and WebP images are supported.');
    }
    if ($imageInfo[0] > 5000 || $imageInfo[1] > 5000) {
        throw new Exception('Image dimensions must not exceed 5000 × 5000 pixels.');
    }

    $relativeDir = 'uploads/profiles/' . $role;
    $absoluteDir = dirname(__DIR__) . '/' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
        throw new Exception('The profile image folder could not be created.');
    }
    $filename = bin2hex(random_bytes(18)) . '.' . $extensions[$mime];
    $relativePath = $relativeDir . '/' . $filename;
    if (!move_uploaded_file($tmp, dirname(__DIR__) . '/' . $relativePath)) {
        throw new Exception('The profile image could not be saved.');
    }

    $sql = "UPDATE users SET profile_image = ? WHERE id = ? AND role = ?";
    $params = [$relativePath, $userId, $role];
    if ($role !== 'master_admin') {
        $sql .= " AND supplier_id = ?";
        $params[] = $supplierId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ($stmt->rowCount() < 1) {
        @unlink(dirname(__DIR__) . '/' . $relativePath);
        throw new Exception('Your profile image could not be linked to this account.');
    }
    return $relativePath;
}

function profile_image_url(?string $path, int $userId): string {
    if (!$path) return '';
    return app_url('profile-image.php?id=' . $userId);
}
