(function () {
    const syncSaleField = (modal) => {
        if (!modal) {
            return;
        }

        const soldToggle = modal.querySelector('.js-planning-good-sold-toggle');
        const saleField = modal.querySelector('.js-sale-field');
        const saleInput = modal.querySelector('[name="sale_price"]');
        if (!soldToggle || !saleInput) {
            return;
        }

        const update = () => {
            const isSold = soldToggle.checked;
            // Keep HTML5 required off — server validates; avoids false client blocks.
            saleInput.required = false;
            saleField?.classList.toggle('opacity-50', !isSold);
        };

        soldToggle.addEventListener('change', update);
        update();
    };

    const setPayerSwitch = (switchId, value) => {
        const input = document.getElementById(switchId);
        if (!input) {
            return;
        }
        input.checked = value === 'supplier';
    };

    const togglePlanningGoodBatchLock = async (button) => {
        const batchId = button.dataset.id;
        if (!batchId || button.disabled) {
            return;
        }

        const block = button.closest('.planning-goods-block');
        const icon = button.querySelector('i');
        const formData = new FormData();
        formData.append('_token', button.dataset.csrf || '');

        button.disabled = true;

        try {
            const response = await fetch(`/admin/goods/batches/${batchId}/lock`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: formData,
            });

            if (!response.ok) {
                throw new Error('lock failed');
            }

            const data = await response.json();
            const isLocked = Boolean(data.is_locked);

            button.dataset.locked = isLocked ? '1' : '0';
            button.title = isLocked ? 'Відкрити блок' : 'Закрити блок';
            block?.classList.toggle('is-locked', isLocked);

            if (icon) {
                icon.className = isLocked ? 'bi bi-lock-fill' : 'bi bi-unlock';
            }
        } catch (error) {
            console.error(error);
        } finally {
            button.disabled = false;
        }
    };

    document.querySelectorAll('.planning-goods-blocks').forEach((container) => {
        container.addEventListener('click', (event) => {
            const lockButton = event.target.closest('.js-lock-planning-good-batch');
            if (lockButton) {
                event.preventDefault();
                event.stopPropagation();
                togglePlanningGoodBatchLock(lockButton);
                return;
            }

            const toggle = event.target.closest('[data-goods-block-toggle]');
            if (!toggle) {
                return;
            }

            const block = toggle.closest('.planning-goods-block');
            if (!block) {
                return;
            }

            const isOpen = block.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    });

    const createGoodModal = document.getElementById('createPlanningGoodModal');
    const editGoodModal = document.getElementById('editPlanningGoodModal');
    const deleteGoodModal = document.getElementById('deletePlanningGoodModal');
    const editBatchModal = document.getElementById('editPlanningGoodBatchModal');
    const deleteBatchModal = document.getElementById('deletePlanningGoodBatchModal');

    syncSaleField(createGoodModal);
    syncSaleField(editGoodModal);

    createGoodModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const batchSelect = document.getElementById('createPlanningGoodBatchId');
        if (button?.dataset.batchId && batchSelect) {
            batchSelect.value = button.dataset.batchId;
        }
        setPayerSwitch('createPurchasePaid', 'me');
        setPayerSwitch('createDeliveryPaid', 'me');
    });

    editGoodModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        document.getElementById('editPlanningGoodForm').action = `/admin/goods/${button.dataset.id}`;
        document.getElementById('editPlanningGoodName').value = button.dataset.name || '';
        document.getElementById('editPlanningGoodPurchasePrice').value = button.dataset.purchasePrice || '';
        document.getElementById('editPlanningGoodDeliveryPrice').value = button.dataset.deliveryPrice || '0';
        document.getElementById('editPlanningGoodSupplierEarnings').value = button.dataset.supplierEarnings || '0';
        document.getElementById('editPlanningGoodNotes').value = button.dataset.notes || '';
        document.getElementById('editPlanningGoodSalePrice').value = button.dataset.salePrice || '';
        document.getElementById('editPlanningGoodBatchId').value = button.dataset.batchId || '';

        setPayerSwitch('editPurchasePaid', button.dataset.purchasePaidBy);
        setPayerSwitch('editDeliveryPaid', button.dataset.deliveryPaidBy);

        const soldToggle = document.getElementById('editPlanningGoodIsSold');
        soldToggle.checked = button.dataset.isSold === '1';
        soldToggle.dispatchEvent(new Event('change'));
    });

    // Ensure edit form always has a concrete action before submit (avoids POST to wrong route).
    editGoodModal?.querySelector('form')?.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form.action || form.getAttribute('action') === '') {
            event.preventDefault();
            window.alert('Не вдалося визначити товар для збереження. Закрийте вікно і відкрийте редагування знову.');
        }
    });

    deleteGoodModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        document.getElementById('deletePlanningGoodForm').action = `/admin/goods/${button.dataset.id}/delete`;
        document.getElementById('deletePlanningGoodName').textContent = button.dataset.name || '';
    });

    editBatchModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        document.getElementById('editPlanningGoodBatchForm').action = `/admin/goods/batches/${button.dataset.id}`;
        document.getElementById('editPlanningGoodBatchName').value = button.dataset.name || '';
        document.getElementById('editPlanningGoodBatchDate').value = button.dataset.recordedDate || '';
    });

    deleteBatchModal?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button) {
            return;
        }

        const deleteForm = document.getElementById('deletePlanningGoodBatchForm');
        deleteForm.action = `/admin/goods/batches/${button.dataset.id}/delete`;
        document.getElementById('deletePlanningGoodBatchName').textContent = button.dataset.name || '';
    });
})();
