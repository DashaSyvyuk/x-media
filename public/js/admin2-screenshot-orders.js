(function () {
    const tableBody = document.querySelector('.screenshot-orders-table tbody');

    const showEmptyRow = () => {
        if (!tableBody || tableBody.querySelector('.js-hide-order') || tableBody.querySelector('.js-empty-row')) {
            return;
        }
        const row = document.createElement('tr');
        row.className = 'js-empty-row';
        row.innerHTML = '<td colspan="7" class="text-center text-muted py-4">Замовлень немає.</td>';
        tableBody.appendChild(row);
    };

    document.querySelectorAll('.js-hide-order').forEach((button) => {
        button.addEventListener('click', async () => {
            if (button.disabled) {
                return;
            }

            const formData = new FormData();
            formData.append('_token', button.dataset.csrf || '');
            formData.append('key', button.dataset.key || '');
            button.disabled = true;

            try {
                const response = await fetch(button.dataset.url || '/orders/hide', {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: formData,
                });

                if (!response.ok) {
                    throw new Error('hide failed');
                }

                button.closest('tr')?.remove();
                showEmptyRow();
            } catch (error) {
                console.error(error);
                button.disabled = false;
            }
        });
    });

    document.querySelectorAll('.js-phone-toggle').forEach((button) => {
        button.addEventListener('click', () => {
            const wrap = button.closest('.screenshot-phone');
            if (!wrap) {
                return;
            }
            const masked = wrap.querySelector('.js-phone-masked');
            const full = wrap.querySelector('.js-phone-full');
            const icon = button.querySelector('i');
            const showing = full && !full.classList.contains('d-none');
            masked?.classList.toggle('d-none', !showing);
            full?.classList.toggle('d-none', showing);
            if (icon) {
                icon.className = showing ? 'bi bi-eye' : 'bi bi-eye-slash';
            }
            button.title = showing ? 'Показати номер' : 'Сховати номер';
        });
    });

    const modal = document.getElementById('editDeliveryModal');
    const ttnWrap = modal?.querySelector('.js-ttn-wrap');
    const ttnInput = document.getElementById('editDeliveryTtn');

    const syncTtnField = () => {
        const selected = modal?.querySelector('.js-delivery-type:checked');
        const isTtn = selected?.value === 'ttn';
        ttnWrap?.classList.toggle('d-none', !isTtn);
        if (ttnInput) {
            ttnInput.required = Boolean(isTtn);
        }
    };

    modal?.querySelectorAll('.js-delivery-type').forEach((input) => {
        input.addEventListener('change', syncTtnField);
    });

    modal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        document.getElementById('editDeliveryKey').value = button.dataset.key || '';
        const type = button.dataset.type || (button.dataset.ttn ? 'ttn' : '');
        modal.querySelectorAll('.js-delivery-type').forEach((input) => {
            input.checked = input.value === type;
        });
        if (ttnInput) {
            ttnInput.value = button.dataset.ttn || '';
        }
        syncTtnField();
    });

    const deliveryForm = document.getElementById('editDeliveryForm');
    deliveryForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const submitButton = deliveryForm.querySelector('[type="submit"]');
        if (submitButton) {
            submitButton.disabled = true;
        }

        try {
            const response = await fetch(deliveryForm.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: new FormData(deliveryForm),
            });
            const data = await response.json();
            if (!response.ok || !data.ok) {
                throw new Error(data.error || 'delivery failed');
            }

            const editButton = document.querySelector(`.js-edit-delivery[data-key="${CSS.escape(data.key)}"]`);
            const row = editButton?.closest('tr');
            const cell = row?.querySelector('.js-delivery-cell');
            if (cell) {
                cell.textContent = data.delivery || '—';
            }
            if (editButton) {
                editButton.dataset.type = data.type || '';
                editButton.dataset.ttn = data.ttn || '';
            }

            window.bootstrap?.Modal.getInstance(modal)?.hide();
        } catch (error) {
            console.error(error);
            window.alert(error.message || 'Не вдалося зберегти доставку.');
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
            }
        }
    });
})();
