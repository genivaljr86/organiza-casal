@extends('layouts.app')

@section('title', 'Gestão de Contas - OrganizaCasal')

@section('content')
@php
    $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
    $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');
@endphp

<!-- Cabeçalho: Navegação de Mês + Botão Nova Conta -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('finance.dashboard', ['month' => $prevMonth, 'scope' => $scope]) }}" class="btn btn-outline-secondary">
            <i class="bi bi-chevron-left"></i>
        </a>
        <h2 class="h4 mb-0 px-3 fw-semibold" style="min-width: 190px; text-align: center;">
            {{ ucfirst($currentMonth->translatedFormat('F \d\e Y')) }}
        </h2>
        <a href="{{ route('finance.dashboard', ['month' => $nextMonth, 'scope' => $scope]) }}" class="btn btn-outline-secondary">
            <i class="bi bi-chevron-right"></i>
        </a>
        @if(!$currentMonth->isCurrentMonth())
            <a href="{{ route('finance.dashboard', ['scope' => $scope]) }}" class="btn btn-sm btn-link text-decoration-none">
                Hoje
            </a>
        @endif
    </div>

    <button type="button" class="btn btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#newExpenseModal">
        <i class="bi bi-plus-lg me-1"></i> Nova Conta / Parcelamento
    </button>
</div>

<!-- Faixa de Alertas Inteligentes (Resolvendo as dores da planilha!) -->
@if($overdueBills->isNotEmpty() || $reviewBills->isNotEmpty() || $dueSoonBills->isNotEmpty())
    <div class="d-flex flex-column gap-2 mb-4">
        @if($overdueBills->isNotEmpty())
            <div class="alert alert-danger d-flex align-items-center mb-0 py-2">
                <i class="bi bi-exclamation-octagon-fill fs-5 me-3"></i>
                <div>
                    <strong>Atenção!</strong> Vocês têm <strong>{{ $overdueBills->count() }} conta(s) atrasada(s)</strong> neste mês:
                    {{ $overdueBills->pluck('expense.title')->join(', ') }}.
                </div>
            </div>
        @endif

        @if($reviewBills->isNotEmpty())
            <div class="alert alert-info d-flex align-items-center mb-0 py-2">
                <i class="bi bi-pencil-square fs-5 me-3"></i>
                <div>
                    <strong>Valor Variável Pendente:</strong> Atualize o valor real da fatura de
                    <strong>{{ $reviewBills->pluck('expense.title')->join(', ') }}</strong> antes de pagar.
                </div>
            </div>
        @endif

        @if($dueSoonBills->isNotEmpty())
            <div class="alert alert-warning d-flex align-items-center mb-0 py-2">
                <i class="bi bi-clock-history fs-5 me-3"></i>
                <div>
                    <strong>Vencendo em breve (próximos 3 dias):</strong>
                    {{ $dueSoonBills->pluck('expense.title')->join(', ') }}.
                </div>
            </div>
        @endif
    </div>
@endif

<!-- Cards de Resumo Financeiro -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card-dark p-3">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Total Previsto no Mês</div>
            <div class="h3 mb-0 fw-bold text-white">R$ {{ number_format($totalAmount, 2, ',', '.') }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-dark p-3">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Já Pago</div>
            <div class="h3 mb-0 fw-bold text-success">R$ {{ number_format($paidAmount, 2, ',', '.') }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-dark p-3">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Falta Pagar</div>
            <div class="h3 mb-0 fw-bold text-warning">R$ {{ number_format($pendingAmount, 2, ',', '.') }}</div>
        </div>
    </div>
</div>

<!-- Barra de Filtros do Casal -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group" role="group">
        <a href="{{ route('finance.dashboard', ['month' => $currentMonth->format('Y-m'), 'scope' => 'all']) }}"
           class="btn btn-sm {{ $scope === 'all' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Todas da Casa
        </a>
        <a href="{{ route('finance.dashboard', ['month' => $currentMonth->format('Y-m'), 'scope' => 'mine_and_house']) }}"
           class="btn btn-sm {{ $scope === 'mine_and_house' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Minhas + Casa
        </a>
        <a href="{{ route('finance.dashboard', ['month' => $currentMonth->format('Y-m'), 'scope' => 'only_mine']) }}"
           class="btn btn-sm {{ $scope === 'only_mine' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Só Minhas ({{ $activeProfile->name }})
        </a>
    </div>

    <span class="text-secondary small">{{ $bills->count() }} lançamento(s) exibido(s)</span>
</div>

<!-- Tabela Principal de Contas -->
<div class="card-dark overflow-hidden">
    @if($bills->isEmpty())
        <div class="p-5 text-center text-secondary">
            <i class="bi bi-inbox fs-1 d-block mb-2"></i>
            Nenhuma conta encontrada para este mês com o filtro selecionado.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle mb-0">
                <thead class="table-active text-secondary small text-uppercase">
                    <tr>
                        <th class="ps-3">Vencimento</th>
                        <th>Conta / Descrição</th>
                        <th>Responsável</th>
                        <th>Tipo</th>
                        <th class="text-end">Valor</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($bills as $bill)
                        <tr class="{{ $bill->status === 'paid' ? 'opacity-50' : '' }}">
                            <!-- Vencimento -->
                            <td class="ps-3 text-nowrap">
                                <span class="fw-semibold {{ $bill->is_overdue ? 'text-danger' : ($bill->is_due_soon ? 'text-warning' : '') }}">
                                    {{ $bill->due_date->format('d/m') }}
                                </span>
                                @if($bill->is_overdue)
                                    <span class="badge bg-danger ms-1">Atrasada</span>
                                @elseif($bill->is_due_soon)
                                    <span class="badge bg-warning text-dark ms-1">Logo</span>
                                @endif
                            </td>

                            <!-- Título e Parcela -->
                            <td>
                                <div class="fw-medium text-white">
                                    {{ $bill->expense->title }}
                                    @if($bill->installment_label)
                                        <span class="badge bg-secondary ms-1">{{ $bill->installment_label }}</span>
                                    @endif
                                </div>
                                <small class="text-secondary">{{ $bill->expense->category }}</small>
                            </td>

                            <!-- Etiqueta Colorida do Dono -->
                            <td>
                                <span class="badge rounded-pill" style="background-color: {{ $bill->expense->owner_color }}; color: #fff;">
                                    {{ $bill->expense->owner_name }}
                                </span>
                            </td>

                            <!-- Tipo de Conta -->
                            <td class="small text-secondary">
                                @if($bill->expense->type === 'fixed')
                                    <i class="bi bi-arrow-repeat me-1"></i>Fixa
                                @elseif($bill->expense->type === 'variable')
                                    <i class="bi bi-sliders me-1 text-info"></i>Variável
                                @else
                                    <i class="bi bi-layers me-1"></i>Parcelada
                                @endif
                            </td>

                            <!-- Valor -->
                            <td class="text-end fw-semibold text-white">
                                @php
                                    $isSplitView = ($scope === 'mine_and_house' && is_null($bill->expense->profile_id));
                                    $displayAmount = $bill->getAmountForScope($scope);
                                @endphp

                                <div>
                                    R$ {{ number_format($displayAmount, 2, ',', '.') }}
                                </div>

                                @if($isSplitView)
                                    <div class="small fw-normal text-info" style="font-size: 0.75rem;">
                                        ½ de R$ {{ number_format($bill->amount, 2, ',', '.') }}
                                    </div>
                                @endif
                            </td>

                            <!-- Status -->
                            <td>
                                @if($bill->status === 'paid')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="bi bi-check2 me-1"></i>Pago {{ $bill->paidBy ? 'por ' . $bill->paidBy->name : '' }}
                                    </span>
                                @elseif($bill->status === 'needs_review')
                                    <span class="badge bg-info-subtle text-info border border-info-subtle">
                                        Confirmar Valor
                                    </span>
                                @else
                                    <span class="badge bg-secondary-subtle text-light border border-secondary">
                                        Pendente
                                    </span>
                                @endif
                            </td>

                            <!-- Ações -->
                            <td class="text-end pe-3 text-nowrap">
                                <!-- Botão Pagar / Desfazer -->
                                <form action="{{ route('finance.bills.toggle-pay', $bill) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit"
                                            class="btn btn-sm {{ $bill->status === 'paid' ? 'btn-outline-secondary' : 'btn-success' }}"
                                            title="{{ $bill->status === 'paid' ? 'Desfazer pagamento' : 'Marcar como paga' }}">
                                        <i class="bi {{ $bill->status === 'paid' ? 'bi-arrow-counterclockwise' : 'bi-check-lg' }}"></i>
                                    </button>
                                </form>

                                <!-- Botão Editar Valor (ideal para contas variáveis!) -->
                                <button type="button"
                                        class="btn btn-sm {{ $bill->status === 'needs_review' ? 'btn-info' : 'btn-outline-secondary' }}"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editAmountModal-{{ $bill->id }}"
                                        title="Ajustar valor deste mês">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <!-- Botão Excluir Despesa -->
                                <form action="{{ route('finance.expenses.destroy', $bill->expense) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('Excluir esta despesa removerá todas as parcelas/faturas ligadas a ela. Confirma?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir despesa">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>

                        <!-- Modal para Editar Valor da Fatura (Conta Variável) -->
                        <div class="modal fade" id="editAmountModal-{{ $bill->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-sm">
                                <div class="modal-content bg-dark border-secondary">
                                    <form action="{{ route('finance.bills.update-amount', $bill) }}" method="POST">
                                        @csrf
                                        @method('PUT')
                                        <div class="modal-header border-secondary">
                                            <h6 class="modal-title">Valor: {{ $bill->expense->title }}</h6>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label small">Valor exato deste mês (R$)</label>
                                                <input type="number" step="0.01" name="amount"
                                                    class="form-control @if(session('failed_bill_id') == $bill->id && $errors->editBill->has('amount')) is-invalid @endif"
                                                    value="{{ session('failed_bill_id') == $bill->id ? old('amount') : $bill->amount }}"
                                                    required autofocus>
                                                @if(session('failed_bill_id') == $bill->id)
                                                    @error('amount', 'editBill')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                @endif
                                            </div>
                                            @if($bill->expense->type !== 'installment')
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="update_base" value="1" id="updateBase-{{ $bill->id }}"
                                                        {{ session('failed_bill_id') == $bill->id && old('update_base') ? 'checked' : '' }}>
                                                    <label class="form-check-label small text-secondary" for="updateBase-{{ $bill->id }}">
                                                        Usar este valor como base para os próximos meses
                                                    </label>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="modal-footer border-secondary">
                                            <button type="submit" class="btn btn-primary btn-sm w-100">Salvar Valor</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- Modal: Nova Conta / Parcelamento (com Alpine.js para alternar campos dinâmicos) -->
<!-- Modal: Nova Conta / Parcelamento -->
<div class="modal fade" id="newExpenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary" x-data="{ type: '{{ old('type', 'fixed') }}' }">
            <form action="{{ route('finance.expenses.store') }}" method="POST">
                @csrf
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">Cadastrar Nova Conta</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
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
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Conta</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Script para reabrir automaticamente o modal que teve erro de validação -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        @if($errors->createExpense->any())
            new bootstrap.Modal(document.getElementById('newExpenseModal')).show();
        @endif

        @if($errors->editBill->any() && session('failed_bill_id'))
            const editModalEl = document.getElementById('editAmountModal-{{ session('failed_bill_id') }}');
            if (editModalEl) {
                new bootstrap.Modal(editModalEl).show();
            }
        @endif
    });
</script>
@endsection