<x-modal id="newExpenseModal" title="Nova Conta" x-data="{ type: '{{ old('type', 'fixed') }}' }">
    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi bi-receipt text-primary"></i>
            <span>Contas / <strong class="text-light fw-medium">Nova Conta</strong></span>
        </span>
    </x-slot:header>

    <form id="newExpenseForm" action="{{ route('finance.expenses.store') }}" method="POST">
        @csrf

        <!-- Título grande estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input @error('title', 'createExpense') is-invalid @enderror"
                   value="{{ old('title') }}"
                   placeholder="Sem título (ex: Luz, Nubank, Sofá...)"
                   autofocus
                   required>
            @error('title', 'createExpense')
                <div class="invalid-feedback ps-2">{{ $message }}</div>
            @enderror
        </div>

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Responsável -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-person"></i>
                    <span>Responsável</span>
                </div>
                <div class="notion-prop-value">
                    <select name="profile_id" class="form-select form-select-sm notion-control @error('profile_id', 'createExpense') is-invalid @enderror">
                        <option value="" {{ old('profile_id') === null || old('profile_id') === '' ? 'selected' : '' }}>Compartilhada (Casa)</option>
                        @foreach($profiles as $p)
                            <option value="{{ $p->id }}" {{ old('profile_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                    @error('profile_id', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Categoria -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-tag"></i>
                    <span>Categoria</span>
                </div>
                <div class="notion-prop-value">
                    <select name="category" class="form-select form-select-sm notion-control @error('category', 'createExpense') is-invalid @enderror">
                        @foreach(['Moradia', 'Alimentação', 'Cartão de Crédito', 'Transporte', 'Saúde', 'Lazer', 'Eletrônicos', 'Serviços', 'Geral'] as $cat)
                            <option value="{{ $cat }}" {{ old('category', 'Geral') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                    @error('category', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Tipo de Cobrança -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Cobrança</span>
                </div>
                <div class="notion-prop-value">
                    <select name="type" class="form-select form-select-sm notion-control @error('type', 'createExpense') is-invalid @enderror" x-model="type">
                        <option value="fixed">Fixa Mensal</option>
                        <option value="variable">Variável Mensal</option>
                        <option value="installment">Parcelada (X vezes)</option>
                    </select>
                    @error('type', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Valor -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-currency-dollar"></i>
                    <span x-text="type === 'variable' ? 'Valor Estimado' : (type === 'installment' ? 'Valor Parcela' : 'Valor Mensal')"></span>
                </div>
                <div class="notion-prop-value">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-transparent border-0 text-secondary pe-1">R$</span>
                        <input type="number" step="0.01" name="base_amount"
                               class="form-control form-control-sm notion-control fw-semibold @error('base_amount', 'createExpense') is-invalid @enderror"
                               value="{{ old('base_amount') }}"
                               placeholder="0,00" required>
                    </div>
                    @error('base_amount', 'createExpense')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Nº de Parcelas (exibido apenas quando Parcelada) -->
            <div class="notion-prop-row" x-show="type === 'installment'" x-transition>
                <div class="notion-prop-label">
                    <i class="bi bi-layers"></i>
                    <span>Parcelas</span>
                </div>
                <div class="notion-prop-value">
                    <input type="number" name="total_installments"
                           class="form-control form-control-sm notion-control @error('total_installments', 'createExpense') is-invalid @enderror"
                           value="{{ old('total_installments') }}"
                           min="2" max="120" placeholder="Ex: 10">
                    @error('total_installments', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Dia do Vencimento -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-event"></i>
                    <span>Vencimento</span>
                </div>
                <div class="notion-prop-value d-flex align-items-center gap-2">
                    <span class="small text-secondary ps-2">Todo dia</span>
                    <input type="number" name="due_day"
                           class="form-control form-control-sm notion-control text-center @error('due_day', 'createExpense') is-invalid @enderror"
                           style="max-width: 72px;"
                           value="{{ old('due_day', 10) }}"
                           min="1" max="31" required>
                    @error('due_day', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Mês de Início -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-check"></i>
                    <span>Início</span>
                </div>
                <div class="notion-prop-value">
                    <input type="date" name="start_date"
                           class="form-control form-control-sm notion-control @error('start_date', 'createExpense') is-invalid @enderror"
                           value="{{ old('start_date', $currentMonth->format('Y-m-01')) }}" required>
                    @error('start_date', 'createExpense')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Corpo livre estilo página para observações -->
        <div>
            <div class="small text-secondary mb-2 d-flex align-items-center gap-1">
                <i class="bi bi-text-left"></i>
                <span>Observações</span>
            </div>
            <textarea name="notes"
                      rows="2"
                      class="form-control notion-notes-area @error('notes', 'createExpense') is-invalid @enderror"
                      placeholder="Adicione detalhes como débito automático, portal da fatura ou observações...">{{ old('notes') }}</textarea>
            @error('notes', 'createExpense')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newExpenseForm" class="btn btn-sm btn-primary px-3 fw-medium">Salvar Conta</button>
    </x-slot:footer>
</x-modal>

@if($errors->createExpense->any())
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            new bootstrap.Modal(document.getElementById('newExpenseModal')).show();
        });
    </script>
    @endpush
@endif