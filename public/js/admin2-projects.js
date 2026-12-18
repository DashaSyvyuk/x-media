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
