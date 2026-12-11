<x-modal id="newIncomeModal" title="Cadastrar Receita / Ganho Extra" x-data="{ incomeType: '{{ old('type', 'fixed') }}' }">
    <form id="newIncomeForm" action="{{ route('finance.incomes.store') }}" method="POST">
        @csrf

        <div class="mb-3">
            <label class="form-label">Descrição da Receita</label>
            <input type="text" name="title"
                   class="form-control @error('title', 'createIncome') is-invalid @enderror"
                   value="{{ old('title') }}"
                   placeholder="Ex: Salário UFSC, 13º Salário, Freela, 99/Uber..." required>
            @error('title', 'createIncome')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">Beneficiário</label>
                <select name="profile_id" class="form-select @error('profile_id', 'createIncome') is-invalid @enderror">
                    @foreach($profiles as $p)
                        <option value="{{ $p->id }}" {{ old('profile_id', $activeProfile->id) == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                    <option value="" {{ old('profile_id') === '' ? 'selected' : '' }}>Renda Conjunta (Casa)</option>
                </select>
                @error('profile_id', 'createIncome')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Frequência</label>
                <select name="type" class="form-select @error('type', 'createIncome') is-invalid @enderror" x-model="incomeType">
                    <option value="fixed">Salário / Fixa Mensal</option>
                    <option value="one_off">Extra / Esporádica (Só neste mês)</option>
                </select>
                @error('type', 'createIncome')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">Valor Líquido (R$)</label>
                <input type="number" step="0.01" name="amount"
                       class="form-control @error('amount', 'createIncome') is-invalid @enderror"
                       value="{{ old('amount') }}"
                       placeholder="0,00" required>
                @error('amount', 'createIncome')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Dia Previsto</label>
                <input type="number" name="receipt_day"
                       class="form-control @error('receipt_day', 'createIncome') is-invalid @enderror"
                       value="{{ old('receipt_day', 5) }}"
                       min="1" max="31" required>
                @error('receipt_day', 'createIncome')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label" x-text="incomeType === 'fixed' ? 'Vigente a partir de' : 'Mês do Recebimento'"></label>
            <input type="date" name="start_date"
                   class="form-control @error('start_date', 'createIncome') is-invalid @enderror"
                   value="{{ old('start_date', $currentMonth->format('Y-m-01')) }}" required>
            @error('start_date', 'createIncome')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="mb-2">
            <label class="form-label">Observações (Opcional)</label>
            <input type="text" name="notes"
                   class="form-control"
                   value="{{ old('notes') }}"
                   placeholder="Ex: 1ª parcela do 13º, corrida fim de semana...">
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newIncomeForm" class="btn btn-info fw-medium">Salvar Receita</button>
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