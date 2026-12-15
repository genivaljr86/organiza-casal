<x-modal id="newIncomeModal" title="Nova Receita" x-data="{ incomeType: '{{ old('type', 'fixed') }}' }">
    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi bi-wallet2 text-info"></i>
            <span>Receitas / <strong class="text-light fw-medium">Nova Receita</strong></span>
        </span>
    </x-slot:header>

    <form id="newIncomeForm" action="{{ route('finance.incomes.store') }}" method="POST">
        @csrf

        <!-- Título grande estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input @error('title', 'createIncome') is-invalid @enderror"
                   value="{{ old('title') }}"
                   placeholder="Sem título (ex: Salário UFSC, 13º, Freela...)"
                   autofocus
                   required>
            @error('title', 'createIncome')
                <div class="invalid-feedback ps-2">{{ $message }}</div>
            @enderror
        </div>

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Beneficiário -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-person"></i>
                    <span>Beneficiário</span>
                </div>
                <div class="notion-prop-value">
                    <select name="profile_id" class="form-select form-select-sm notion-control @error('profile_id', 'createIncome') is-invalid @enderror">
                        @foreach($profiles as $p)
                            <option value="{{ $p->id }}" {{ old('profile_id', $activeProfile->id) == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                        <option value="" {{ old('profile_id') === '' ? 'selected' : '' }}>Renda Conjunta (Casa)</option>
                    </select>
                    @error('profile_id', 'createIncome')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Frequência -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-arrow-repeat"></i>
                    <span>Frequência</span>
                </div>
                <div class="notion-prop-value">
                    <select name="type" class="form-select form-select-sm notion-control @error('type', 'createIncome') is-invalid @enderror" x-model="incomeType">
                        <option value="fixed">Salário / Fixa Mensal</option>
                        <option value="one_off">Extra / Esporádica (Só neste mês)</option>
                    </select>
                    @error('type', 'createIncome')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Valor Líquido -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-currency-dollar"></i>
                    <span>Valor Líquido</span>
                </div>
                <div class="notion-prop-value">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-transparent border-0 text-secondary pe-1">R$</span>
                        <input type="number" step="0.01" name="amount"
                               class="form-control form-control-sm notion-control fw-semibold text-info @error('amount', 'createIncome') is-invalid @enderror"
                               value="{{ old('amount') }}"
                               placeholder="0,00" required>
                    </div>
                    @error('amount', 'createIncome')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Dia Previsto -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-event"></i>
                    <span>Recebimento</span>
                </div>
                <div class="notion-prop-value d-flex align-items-center gap-2">
                    <span class="small text-secondary ps-2">Todo dia</span>
                    <input type="number" name="receipt_day"
                           class="form-control form-control-sm notion-control text-center @error('receipt_day', 'createIncome') is-invalid @enderror"
                           style="max-width: 72px;"
                           value="{{ old('receipt_day', 5) }}"
                           min="1" max="31" required>
                    @error('receipt_day', 'createIncome')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <!-- Vigência / Mês do Recebimento -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-check"></i>
                    <span x-text="incomeType === 'fixed' ? 'Vigente desde' : 'Mês'"></span>
                </div>
                <div class="notion-prop-value">
                    <input type="date" name="start_date"
                           class="form-control form-control-sm notion-control @error('start_date', 'createIncome') is-invalid @enderror"
                           value="{{ old('start_date', $currentMonth->format('Y-m-01')) }}" required>
                    @error('start_date', 'createIncome')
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
                      class="form-control notion-notes-area"
                      placeholder="Adicione detalhes como parcela do 13º, extras de fim de semana...">{{ old('notes') }}</textarea>
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newIncomeForm" class="btn btn-sm btn-info px-3 fw-medium">Salvar Receita</button>
    </x-slot:footer>
</x-modal>

@if($errors->createIncome->any())
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            new bootstrap.Modal(document.getElementById('newIncomeModal')).show();
        });
    </script>
    @endpush
@endif