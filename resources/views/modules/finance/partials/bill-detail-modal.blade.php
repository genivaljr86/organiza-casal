<x-modal id="billDetailModal" class="text-light">
    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi bi-receipt text-primary"></i>
            <span>Contas / <span id="bdCategory"></span> • <span id="bdType"></span></span>
            <span id="bdInstallment" class="badge bg-secondary d-none"></span>
        </span>
    </x-slot:header>

    <!-- Título estilo página do Notion -->
    <div class="mb-3 px-1">
        <h4 class="fw-bold text-white mb-0" id="bdTitle">Carregando...</h4>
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

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Status + Ação rápida -->
            <div class="notion-prop-row" id="bdStatusBox">
                <div class="notion-prop-label">
                    <i class="bi bi-check2-circle"></i>
                    <span>Status</span>
                </div>
                <div class="notion-prop-value d-flex flex-wrap align-items-center justify-content-between gap-2 px-2">
                    <span id="bdStatusText" class="small"></span>
                    <button type="submit" form="bdTogglePayForm" id="bdTogglePayBtn" class="btn btn-sm btn-success py-0 px-2">
                        <i class="bi bi-check-lg me-1"></i>Marcar Paga
                    </button>
                </div>
            </div>

            <!-- Responsável -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-person"></i>
                    <span>Responsável</span>
                </div>
                <div class="notion-prop-value px-2">
                    <span id="bdOwnerBadge" class="badge rounded-pill"></span>
                </div>
            </div>

            <!-- Vencimento -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-event"></i>
                    <span>Vencimento</span>
                </div>
                <div class="notion-prop-value px-2 d-flex align-items-center gap-2">
                    <span id="bdDueDate" class="small fw-semibold text-white"></span>
                    <span id="bdDueBadge" class="badge d-none"></span>
                </div>
            </div>

            <!-- Valor desta fatura -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-currency-dollar"></i>
                    <span>Valor Fatura</span>
                </div>
                <div class="notion-prop-value">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-transparent border-0 text-secondary pe-1">R$</span>
                        <input type="text"
                               class="form-control form-control-sm notion-control fw-semibold"
                               id="bdAmount"
                               name="amount"
                               required>
                    </div>
                </div>
            </div>

            <!-- Opção de propagar valor base -->
            <div class="notion-prop-row" id="bdUpdateBaseWrapper">
                <div class="notion-prop-label"></div>
                <div class="notion-prop-value px-2">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" value="1" id="bdUpdateBase" name="update_base">
                        <label class="form-check-label small text-secondary" for="bdUpdateBase">
                            Atualizar valor base nos próximos meses
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Blocos de Notas Estilo Página -->
        <div class="mb-3">
            <label for="bdBillNotes" class="small text-secondary mb-1 d-flex align-items-center gap-1">
                <i class="bi bi-receipt text-info"></i>
                <span>Notas desta fatura (mês específico)</span>
            </label>
            <textarea class="form-control notion-notes-area"
                      id="bdBillNotes"
                      name="bill_notes"
                      rows="2"
                      placeholder="Ex: Consumo mais alto pelo ar-condicionado, pago via PIX..."></textarea>
        </div>

        <div class="mb-0">
            <label for="bdExpenseNotes" class="small text-secondary mb-1 d-flex align-items-center gap-1">
                <i class="bi bi-card-text text-warning"></i>
                <span>Observações gerais da conta (todas as parcelas/meses)</span>
            </label>
            <textarea class="form-control notion-notes-area"
                      id="bdExpenseNotes"
                      name="expense_notes"
                      rows="2"
                      placeholder="Ex: Portal de acesso, número do contrato, dia de fechamento..."></textarea>
        </div>
    </form>

    <!-- Formulário oculto para alternar pagamento sem aninhar <form> -->
    <form id="bdTogglePayForm" method="POST" class="d-none">
        @csrf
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
                <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Fechar</button>
                <button type="submit" form="bdUpdateForm" class="btn btn-sm btn-primary px-3 fw-medium" id="bdSubmitBtn">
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
                dueEl.className = 'small fw-semibold ' + (data.is_overdue ? 'text-danger' : (data.is_due_soon ? 'text-warning' : 'text-white'));
            }

            const dueBadge = byId('bdDueBadge');
            if (dueBadge) {
                if (data.is_overdue) {
                    dueBadge.textContent = 'Atrasada';
                    dueBadge.className = 'badge bg-danger';
                } else if (data.is_due_soon) {
                    dueBadge.textContent = 'Vence em breve';
                    dueBadge.className = 'badge bg-warning text-dark';
                } else {
                    dueBadge.className = 'badge d-none';
                }
            }

            const ownerBadge = byId('bdOwnerBadge');
            if (ownerBadge) {
                ownerBadge.textContent = data.owner_name ?? '';
                ownerBadge.style.backgroundColor = data.owner_color ?? '#6c757d';
                ownerBadge.style.color = '#fff';
            }

            const statusText = byId('bdStatusText');
            const toggleBtn = byId('bdTogglePayBtn');

            if (statusText && toggleBtn) {
                if (data.status === 'paid') {
                    statusText.className = 'small text-success';
                    statusText.innerHTML = `<i class="bi bi-check-circle-fill me-1"></i>Pago${data.paid_by_name ? ' por <strong>' + data.paid_by_name + '</strong>' : ''}${data.paid_at_formatted ? ' em ' + data.paid_at_formatted : ''}`;
                    toggleBtn.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
                    toggleBtn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i>Desfazer';
                } else {
                    statusText.className = 'small text-light';
                    statusText.innerHTML = data.status === 'needs_review'
                        ? '<i class="bi bi-pencil-square me-1 text-info"></i>Aguardando confirmação de valor'
                        : '<i class="bi bi-hourglass-split me-1 text-warning"></i>Pendente de pagamento';
                    toggleBtn.className = 'btn btn-sm btn-success py-0 px-2';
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
                    submitBtn.className = 'btn btn-sm btn-success px-3 fw-medium';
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
                    submitBtn.className = 'btn btn-sm btn-primary px-3 fw-medium';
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