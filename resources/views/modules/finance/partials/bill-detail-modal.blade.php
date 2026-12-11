<x-modal id="billDetailModal" class="text-light">
    <x-slot:header>
        <div>
            <h5 class="modal-title fw-bold text-white mb-0" id="bdTitle">Carregando...</h5>
            <small class="text-secondary">
                <span id="bdCategory"></span> • <span id="bdType"></span>
                <span id="bdInstallment" class="badge bg-secondary ms-1 d-none"></span>
            </small>
        </div>
    </x-slot:header>

    <!-- Metadados: Vencimento e Responsável -->
    <div class="d-flex justify-content-between align-items-center rounded-3 border border-secondary-subtle px-3 py-2 mb-3 small">
        <div>
            <span class="text-secondary">Vencimento:</span>
            <span id="bdDueDate" class="ms-1 fw-semibold text-white"></span>
            <span id="bdDueBadge" class="badge ms-1 d-none"></span>
        </div>
        <span id="bdOwnerBadge" class="badge"></span>
    </div>

    <!-- Status atual & Ação rápida de pagamento -->
    <div id="bdStatusBox" class="alert alert-secondary py-2 px-3 small mb-3 d-flex justify-content-between align-items-center">
        <span id="bdStatusText"></span>
        <form id="bdTogglePayForm" method="POST" class="d-inline">
            @csrf
            <button type="submit" id="bdTogglePayBtn" class="btn btn-sm btn-success">
                <i class="bi bi-check-lg me-1"></i>Marcar Paga
            </button>
        </form>
    </div>

    <!-- Aviso visual quando aberto via botão de Pagar em conta variável (needs_review) -->
    <div class="alert alert-info py-2 px-3 small mb-3 d-none" id="bdReviewPayBanner">
        <i class="bi bi-info-circle-fill me-1"></i>
        <strong>Conta variável:</strong> confira ou ajuste o valor exato deste mês antes de concluir o pagamento.
    </div>

    <!-- Formulário principal de atualização -->
    <form id="bdUpdateForm" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="mark_as_paid" id="bdMarkAsPaid" value="0">

        <div class="mb-3">
            <label for="bdAmount" class="form-label small fw-medium text-light">Valor desta fatura (R$)</label>
            <input type="text"
                   class="form-control bg-dark text-light border-secondary"
                   id="bdAmount"
                   name="amount"
                   required>
            <div class="form-check mt-2" id="bdUpdateBaseWrapper">
                <input class="form-check-input" type="checkbox" value="1" id="bdUpdateBase" name="update_base">
                <label class="form-check-label small text-secondary" for="bdUpdateBase">
                    Atualizar também o valor base para os próximos meses
                </label>
            </div>
        </div>

        <div class="mb-3">
            <label for="bdBillNotes" class="form-label small fw-medium text-light">
                <i class="bi bi-receipt text-info me-1"></i>Notas desta fatura (mês específico)
            </label>
            <textarea class="form-control bg-dark text-light border-secondary"
                      id="bdBillNotes"
                      name="bill_notes"
                      rows="2"
                      placeholder="Ex: Consumo mais alto pelo ar-condicionado, pago via PIX..."></textarea>
        </div>

        <div class="mb-0">
            <label for="bdExpenseNotes" class="form-label small fw-medium text-light">
                <i class="bi bi-card-text text-warning me-1"></i>Observações gerais da conta (todas as parcelas/meses)
            </label>
            <textarea class="form-control bg-dark text-light border-secondary"
                      id="bdExpenseNotes"
                      name="expense_notes"
                      rows="2"
                      placeholder="Ex: Portal de acesso, número do contrato, dia de fechamento..."></textarea>
        </div>
    </form>

    <x-slot:footer>
        <div class="w-100 d-flex justify-content-between align-items-center">
            <form id="bdDestroyForm" method="POST"
                    data-confirm="Excluir esta despesa removerá todas as parcelas/faturas ligadas a ela. Confirma?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash me-1"></i>Excluir Conta
                </button>
            </form>

            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                <button type="submit" form="bdUpdateForm" class="btn btn-sm btn-primary fw-medium" id="bdSubmitBtn">
                    <i class="bi bi-check2-circle me-1"></i>Salvar Alterações
                </button>
            </div>
        </div>
    </x-slot:footer>
</x-modal>

@push('scripts')
<script>
    async function openBillDetailModal(billId, options = {}) {
        const confirmPayment = Boolean(options.confirmPayment);
        const modalEl = document.getElementById('billDetailModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

        const byId = (id) => document.getElementById(id);

        if (byId('bdTitle')) byId('bdTitle').textContent = 'Carregando...';
        modal.show();

        try {
            const response = await fetch(`{{ url('/financas/faturas') }}/${billId}`, {
                headers: { 'Accept': 'application/json' }
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();

            if (byId('bdTitle')) byId('bdTitle').textContent = data.title ?? '';
            if (byId('bdCategory')) byId('bdCategory').textContent = data.category ?? '';
            if (byId('bdType')) byId('bdType').textContent = data.type_label ?? '';

            const instEl = byId('bdInstallment');
            if (instEl) {
                if (data.installment_label) {
                    instEl.textContent = data.installment_label;
                    instEl.classList.remove('d-none');
                } else {
                    instEl.classList.add('d-none');
                }
            }

            const dueEl = byId('bdDueDate');
            if (dueEl) {
                dueEl.textContent = data.due_date_formatted ?? '';
                dueEl.className = 'ms-1 fw-semibold ' + (data.is_overdue ? 'text-danger' : (data.is_due_soon ? 'text-warning' : 'text-white'));
            }

            const dueBadge = byId('bdDueBadge');
            if (dueBadge) {
                if (data.is_overdue) {
                    dueBadge.textContent = 'Atrasada';
                    dueBadge.className = 'badge bg-danger ms-1';
                } else if (data.is_due_soon) {
                    dueBadge.textContent = 'Vence em breve';
                    dueBadge.className = 'badge bg-warning text-dark ms-1';
                } else {
                    dueBadge.className = 'badge ms-1 d-none';
                }
            }

            const ownerBadge = byId('bdOwnerBadge');
            if (ownerBadge) {
                ownerBadge.textContent = data.owner_name ?? '';
                ownerBadge.style.backgroundColor = data.owner_color ?? '#6c757d';
                ownerBadge.style.color = '#fff';
            }

            const statusBox = byId('bdStatusBox');
            const statusText = byId('bdStatusText');
            const toggleBtn = byId('bdTogglePayBtn');

            if (statusBox && statusText && toggleBtn) {
                if (data.status === 'paid') {
                    statusBox.className = 'alert alert-success py-2 px-3 small mb-3 d-flex justify-content-between align-items-center';
                    statusText.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Pago${data.paid_by_name ? ' por <strong>' + data.paid_by_name + '</strong>' : ''}${data.paid_at_formatted ? ' em ' + data.paid_at_formatted : ''}`;
                    toggleBtn.className = 'btn btn-sm btn-outline-light';
                    toggleBtn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i>Desfazer';
                } else {
                    statusBox.className = 'alert alert-secondary py-2 px-3 small mb-3 d-flex justify-content-between align-items-center';
                    statusText.innerHTML = data.status === 'needs_review'
                        ? '<i class="bi bi-pencil-square me-1 text-info"></i>Aguardando confirmação de valor'
                        : '<i class="bi bi-hourglass-split me-1"></i>Pendente de pagamento';
                    toggleBtn.className = 'btn btn-sm btn-success';
                    toggleBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Marcar Paga';
                }
            }

            const amountInput = byId('bdAmount');
            if (amountInput) amountInput.value = data.amount ?? '';
            if (byId('bdBillNotes')) byId('bdBillNotes').value = data.bill_notes ?? '';
            if (byId('bdExpenseNotes')) byId('bdExpenseNotes').value = data.expense_notes ?? '';
            if (byId('bdUpdateBase')) byId('bdUpdateBase').checked = false;

            const updateBaseWrapper = byId('bdUpdateBaseWrapper');
            if (updateBaseWrapper) {
                updateBaseWrapper.classList.toggle('d-none', data.type === 'installment');
            }

            const reviewBanner = byId('bdReviewPayBanner');
            const markAsPaidInput = byId('bdMarkAsPaid');
            const submitBtn = byId('bdSubmitBtn');

            if (confirmPayment && data.status === 'needs_review') {
                reviewBanner?.classList.remove('d-none');
                if (markAsPaidInput) markAsPaidInput.value = '1';
                if (submitBtn) {
                    submitBtn.className = 'btn btn-sm btn-success fw-medium';
                    submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirmar Valor e Pagar';
                }

                if (amountInput) {
                    setTimeout(() => {
                        amountInput.focus();
                        amountInput.select();
                    }, 250);
                }
            } else {
                reviewBanner?.classList.add('d-none');
                if (markAsPaidInput) markAsPaidInput.value = '0';
                if (submitBtn) {
                    submitBtn.className = 'btn btn-sm btn-primary fw-medium';
                    submitBtn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Salvar Alterações';
                }
            }

            if (byId('bdUpdateForm')) byId('bdUpdateForm').action = data.update_url;
            if (byId('bdTogglePayForm')) byId('bdTogglePayForm').action = data.toggle_pay_url;
            if (byId('bdDestroyForm')) byId('bdDestroyForm').action = data.destroy_expense_url;
        } catch (error) {
            console.error('Erro ao abrir modal da fatura:', error);
            if (byId('bdTitle')) byId('bdTitle').textContent = 'Erro ao carregar detalhes';
        }
    }

    // Abertura automática via deep-link (?bill=ID vindo das notificações)
    document.addEventListener('DOMContentLoaded', () => {
        const params = new URLSearchParams(window.location.search);
        const billId = params.get('bill');
        if (billId) {
            openBillDetailModal(billId);
            params.delete('bill');
            const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.history.replaceState({}, '', cleanUrl);
        }
    });
</script>
@endpush