<x-modal id="newExpenseModal" title="Cadastrar Nova Conta" x-data="{ type: '{{ old('type', 'fixed') }}' }">
    <form id="newExpenseForm" action="{{ route('finance.expenses.store') }}" method="POST">
        @csrf

        <div class="mb-3">
            <label class="form-label">Descrição da Conta</label>
            <input type="text" name="title"
                   class="form-control @error('title', 'createExpense') is-invalid @enderror"
                   value="{{ old('title') }}"
                   placeholder="Ex: Conta de Luz, Cartão Nubank, Sofá..." required>
            @error('title', 'createExpense')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">Responsável</label>
                <select name="profile_id" class="form-select @error('profile_id', 'createExpense') is-invalid @enderror">
                    <option value="" {{ old('profile_id') === null || old('profile_id') === '' ? 'selected' : '' }}>Compartilhada (Casa)</option>
                    @foreach($profiles as $p)
                        <option value="{{ $p->id }}" {{ old('profile_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
                @error('profile_id', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Categoria</label>
                <select name="category" class="form-select @error('category', 'createExpense') is-invalid @enderror">
                    @foreach(['Moradia', 'Alimentação', 'Cartão de Crédito', 'Transporte', 'Saúde', 'Lazer', 'Eletrônicos', 'Serviços', 'Geral'] as $cat)
                        <option value="{{ $cat }}" {{ old('category', 'Geral') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>
                @error('category', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Tipo de Cobrança</label>
            <select name="type" class="form-select @error('type', 'createExpense') is-invalid @enderror" x-model="type">
                <option value="fixed">Fixa Mensal (Valor igual todo mês)</option>
                <option value="variable">Variável Mensal (Avisa para atualizar o valor todo mês)</option>
                <option value="installment">Parcelada (Compra em X vezes)</option>
            </select>
            @error('type', 'createExpense')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="row g-2 mb-3">
            <div class="col">
                <label class="form-label" x-text="type === 'variable' ? 'Valor Estimado (R$)' : (type === 'installment' ? 'Valor da Parcela (R$)' : 'Valor Mensal (R$)')"></label>
                <input type="number" step="0.01" name="base_amount"
                       class="form-control @error('base_amount', 'createExpense') is-invalid @enderror"
                       value="{{ old('base_amount') }}"
                       placeholder="0,00" required>
                @error('base_amount', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="col" x-show="type === 'installment'" x-transition>
                <label class="form-label">Nº de Parcelas</label>
                <input type="number" name="total_installments"
                       class="form-control @error('total_installments', 'createExpense') is-invalid @enderror"
                       value="{{ old('total_installments') }}"
                       min="2" max="120" placeholder="Ex: 10">
                @error('total_installments', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label class="form-label">Dia do Vencimento</label>
                <input type="number" name="due_day"
                       class="form-control @error('due_day', 'createExpense') is-invalid @enderror"
                       value="{{ old('due_day', 10) }}"
                       min="1" max="31" required>
                @error('due_day', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">Mês de Início</label>
                <input type="date" name="start_date"
                       class="form-control @error('start_date', 'createExpense') is-invalid @enderror"
                       value="{{ old('start_date', $currentMonth->format('Y-m-01')) }}" required>
                @error('start_date', 'createExpense')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="mb-2">
            <label class="form-label">Observações Gerais da Conta (Opcional)</label>
            <textarea name="notes" rows="2"
                      class="form-control @error('notes', 'createExpense') is-invalid @enderror"
                      placeholder="Ex: Débito automático, login da fatura, detalhes do parcelamento...">{{ old('notes') }}</textarea>
            @error('notes', 'createExpense')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newExpenseForm" class="btn btn-primary">Salvar Conta</button>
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