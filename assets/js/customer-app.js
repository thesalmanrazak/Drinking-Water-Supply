
document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('orderItems');
    const addButton = document.getElementById('addItem');
    const orderForm = document.getElementById('orderForm');

    if (!container || !addButton) return;

    function updateRow(row) {
        const quantity = row.querySelector('.qty-input');
        const empty = row.querySelector('.empty-input');

        if (!quantity || !empty) return;

        const qty = Math.max(1, parseInt(quantity.value || '1', 10));
        quantity.value = qty;
        empty.max = qty;

        if (parseInt(empty.value || '0', 10) > qty) {
            empty.value = qty;
        }

        empty.min = 0;
    }

    function refreshRows() {
        const rows = container.querySelectorAll('.order-item-row');

        rows.forEach(function (row, index) {
            const removeButton = row.querySelector('.remove-item');

            if (removeButton) {
                removeButton.style.display = rows.length === 1 ? 'none' : 'grid';
            }

            updateRow(row);
        });
    }

    addButton.addEventListener('click', function () {
        const firstRow = container.querySelector('.order-item-row');
        if (!firstRow) return;

        const newRow = firstRow.cloneNode(true);

        const quantity = newRow.querySelector('.qty-input');
        const empty = newRow.querySelector('.empty-input');

        if (quantity) quantity.value = 1;
        if (empty) empty.value = 0;

        container.appendChild(newRow);
        refreshRows();

        newRow.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    });

    container.addEventListener('click', function (event) {
        const removeButton = event.target.closest('.remove-item');

        if (!removeButton) return;

        const rows = container.querySelectorAll('.order-item-row');

        if (rows.length > 1) {
            removeButton.closest('.order-item-row').remove();
            refreshRows();
        }
    });

    container.addEventListener('input', function (event) {
        if (event.target.classList.contains('qty-input')) {
            updateRow(event.target.closest('.order-item-row'));
        }
    });

    container.addEventListener('change', function (event) {
        if (
            event.target.classList.contains('product-select') ||
            event.target.classList.contains('qty-input')
        ) {
            updateRow(event.target.closest('.order-item-row'));
        }
    });

    if (orderForm) {
        orderForm.addEventListener('submit', function (event) {
            const rows = container.querySelectorAll('.order-item-row');

            if (!rows.length) {
                event.preventDefault();
                alert('Please add at least one bottle.');
                return;
            }

            let valid = true;

            rows.forEach(function (row) {
                const qty = parseInt(row.querySelector('.qty-input').value || '0', 10);
                const empty = parseInt(row.querySelector('.empty-input').value || '0', 10);

                if (qty < 1 || empty < 0 || empty > qty) {
                    valid = false;
                }
            });

            if (!valid) {
                event.preventDefault();
                alert('Please check quantities and returned empty bottles.');
            }
        });
    }

    refreshRows();
});
