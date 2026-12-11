<x-modal id="globalConfirmModal" size="modal-sm" title="Confirmar ação">
    <div class="d-flex align-items-start gap-3">
        <div id="globalConfirmIconWrap"
             class="rounded-circle bg-danger-subtle text-danger d-flex align-items-center justify-content-center flex-shrink-0"
             style="width: 38px; height: 38px;">
            <i id="globalConfirmIcon" class="bi bi-exclamation-triangle-fill"></i>
        </div>
        <div>
            <p class="text-light small mb-0" id="globalConfirmMessage">
                Tem certeza que deseja continuar?
            </p>
        </div>
    </div>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
            Cancelar
        </button>
        <button type="button" class="btn btn-sm btn-danger fw-medium" id="globalConfirmBtn">
            Confirmar
        </button>
    </x-slot:footer>
</x-modal>

@push('scripts')
<script>
    /**
     * Abre o modal global de confirmação e resolve como Promise<boolean>.
     * Uso em Alpine/JS: if (!await window.confirmAction('Mensagem?')) return;
     */
    window.confirmAction = function (message, { label = 'Confirmar', variant = 'danger' } = {}) {
        const modalEl = document.getElementById('globalConfirmModal');
        if (!modalEl) return Promise.resolve(window.confirm(message));

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const msgEl = document.getElementById('globalConfirmMessage');
        const confirmBtn = document.getElementById('globalConfirmBtn');
        const iconWrap = document.getElementById('globalConfirmIconWrap');
        const iconEl = document.getElementById('globalConfirmIcon');

        msgEl.textContent = message;
        confirmBtn.textContent = label;

        if (variant === 'success') {
            iconWrap.className = 'rounded-circle bg-success-subtle text-success d-flex align-items-center justify-content-center flex-shrink-0';
            iconEl.className = 'bi bi-check-circle-fill';
            confirmBtn.className = 'btn btn-sm btn-success fw-medium';
        } else {
            iconWrap.className = 'rounded-circle bg-danger-subtle text-danger d-flex align-items-center justify-content-center flex-shrink-0';
            iconEl.className = 'bi bi-exclamation-triangle-fill';
            confirmBtn.className = 'btn btn-sm btn-danger fw-medium';
        }

        return new Promise((resolve) => {
            let resolved = false;

            const onConfirm = () => {
                resolved = true;
                cleanup();
                modal.hide();
                resolve(true);
            };

            const onHidden = () => {
                cleanup();
                if (!resolved) resolve(false);
            };

            const cleanup = () => {
                confirmBtn.removeEventListener('click', onConfirm);
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
            };

            confirmBtn.addEventListener('click', onConfirm, { once: true });
            modalEl.addEventListener('hidden.bs.modal', onHidden, { once: true });

            modal.show();
        });
    };

    // Intercepta formulários HTML com data-confirm no <form> ou no <button type="submit">
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
        const message = submitter?.dataset.confirm || form.dataset.confirm;

        if (!message || form.dataset.confirmed === 'true') {
            return;
        }

        event.preventDefault();

        const ok = await window.confirmAction(message, {
            label: submitter?.dataset.confirmLabel || form.dataset.confirmLabel || 'Confirmar',
            variant: submitter?.dataset.confirmVariant || form.dataset.confirmVariant || 'danger',
        });

        if (!ok) return;

        form.dataset.confirmed = 'true';

        if (submitter && typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter);
        } else {
            form.submit();
        }
    });
</script>
@endpush