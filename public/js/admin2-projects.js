(function () {
    const editModal = document.getElementById('editCredentialModal');
    editModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        const form = document.getElementById('editCredentialForm');
        form.action = button.dataset.updateUrl || '';
        document.getElementById('editCredTitle').value = button.dataset.title || '';
        document.getElementById('editCredLogin').value = button.dataset.login || '';
        document.getElementById('editCredSecret').value = button.dataset.secret || '';
        document.getElementById('editCredUrl').value = button.dataset.url || '';
        document.getElementById('editCredNotes').value = button.dataset.notes || '';
    });

    const normalizeColor = (value) => String(value || '').trim().toLowerCase();

    const syncColorPicker = (root, color) => {
        const normalized = normalizeColor(color);
        const hidden = root.querySelector('.js-project-color-value');
        const custom = root.querySelector('.js-project-color-custom');
        if (hidden) {
            hidden.value = normalized;
        }
        if (custom) {
            custom.value = normalized;
        }
        root.querySelectorAll('.js-project-color-swatch').forEach((swatch) => {
            swatch.classList.toggle('is-active', normalizeColor(swatch.dataset.color) === normalized);
        });
    };

    document.querySelectorAll('.project-color-picker').forEach((picker) => {
        const root = picker.closest('form') || picker.parentElement;
        picker.addEventListener('click', (event) => {
            const swatch = event.target.closest('.js-project-color-swatch');
            if (!swatch) {
                return;
            }
            event.preventDefault();
            syncColorPicker(root, swatch.dataset.color);
        });
        picker.querySelector('.js-project-color-custom')?.addEventListener('input', (event) => {
            syncColorPicker(root, event.target.value);
        });
    });

    const kindSelect = document.getElementById('createPaymentKind');
    const coversWrap = document.querySelector('.js-covers-until-wrap');
    const syncCovers = () => {
        if (!kindSelect || !coversWrap) {
            return;
        }
        const isSub = kindSelect.value === 'subscription';
        coversWrap.classList.toggle('d-none', !isSub);
        const input = document.getElementById('createPaymentCoversUntil');
        if (input) {
            input.disabled = !isSub;
        }
    };
    kindSelect?.addEventListener('change', syncCovers);
    syncCovers();
})();
