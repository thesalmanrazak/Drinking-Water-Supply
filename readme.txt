water-supply/
│
├── admin/
│   ├── index.php
│   ├── login.php
│   └── logout.php
│
├── app/
│   ├── customer/
│   ├── owner/
│   └── rider/
│
├── auth/
│   ├── login.php
│   ├── register.php
│   └── logout.php
│
├── config/
│   ├── app.php
│   ├── database.php
│   └── session.php
│
├── includes/
│   ├── auth-check.php
│   ├── role-check.php
│   └── functions.php
│
├── assets/
│   ├── css/
│   ├── js/
│   ├── images/
│   └── icons/
│
├── uploads/
│
├── index.php
└── .htaccess





URLs for local testing
Assuming your WAMP project folder is www/water-supply:
Page	URL
Main application	localhost/water-supply/
Customer login	localhost/water-supply/auth/login.php
Customer registration	localhost/water-supply/auth/register.php
Master Admin setup	localhost/water-supply/setup-admin.php
Master Admin login	localhost/water-supply/admin/login.php
Master Admin dashboard	localhost/water-supply/admin/