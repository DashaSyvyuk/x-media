(function () {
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
})();
