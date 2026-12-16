
document.addEventListener('DOMContentLoaded', function () {
    // Confirm destructive actions.
    document.querySelectorAll('form[onsubmit]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const confirmation = form.getAttribute('onsubmit');
            if (confirmation && confirmation.includes('confirm(')) {
                // The inline confirmation remains responsible for the decision.
            }
        });
    });

    // Prevent empty or invalid empty-bottle quantities.
    document.querySelectorAll('.rider-return input[type="number"]').forEach(function (input) {
        input.addEventListener('change', function () {
            const min = Number(input.min || 0);
            const max = Number(input.max || 0);
            let value = Number(input.value || 0);

            if (value < min) value = min;
            if (value > max) value = max;

            input.value = value;
        });
    });
});
