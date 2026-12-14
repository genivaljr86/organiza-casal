@extends('layouts.app')

@section('title', 'Controle de Contas - OrganizaCasal')

@section('content')
@php
    $prevMonth = $currentMonth->copy()->subMonth()->format('Y-m');
    $nextMonth = $currentMonth->copy()->addMonth()->format('Y-m');
@endphp

<!-- 1. Cabeçalho Padrão com Título, Descrição e Filtro do Casal à direita -->
<x-page-header
    title="Controle de Contas"
    description="Acompanhe os vencimentos, receitas e o saldo livre mensal do casal.">

    <div class="btn-group" role="group" aria-label="Filtro de escopo do casal">
        <a href="{{ route('finance.bills.index', ['month' => $currentMonth->format('Y-m'), 'scope' => 'all']) }}"
           class="btn btn-sm {{ $scope === 'all' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Todas da Casa
        </a>
        <a href="{{ route('finance.bills.index', ['month' => $currentMonth->format('Y-m'), 'scope' => 'mine_and_house']) }}"
           class="btn btn-sm {{ $scope === 'mine_and_house' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Minhas + Casa
        </a>
        <a href="{{ route('finance.bills.index', ['month' => $currentMonth->format('Y-m'), 'scope' => 'only_mine']) }}"
           class="btn btn-sm {{ $scope === 'only_mine' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
            Só Minhas ({{ $activeProfile->name }})
        </a>
    </div>
</x-page-header>

<!-- 2. Sub-barra: Navegação de Mês/Ano à esquerda + Indicadores de Atenção em destaque à direita -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <!-- Seletor de Mês e Ano (cor dinâmica: vermelho = atrasadas, amarelo = logo, branco = padrão) -->
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('finance.bills.index', ['month' => $prevMonth, 'scope' => $scope]) }}"
           class="btn btn-sm btn-outline-secondary" title="Mês anterior">
            <i class="bi bi-chevron-left"></i>
        </a>
        <span class="fs-5 fw-semibold {{ $monthTitleColorClass }} px-2 text-center" style="min-width: 175px;">
            {{ ucfirst($currentMonth->translatedFormat('F \d\e Y')) }}
        </span>
        <a href="{{ route('finance.bills.index', ['month' => $nextMonth, 'scope' => $scope]) }}"
           class="btn btn-sm btn-outline-secondary" title="Próximo mês">
            <i class="bi bi-chevron-right"></i>
        </a>
        @if(!$currentMonth->isCurrentMonth())
            <a href="{{ route('finance.bills.index', ['scope' => $scope]) }}" class="btn btn-sm btn-link text-decoration-none">
                Hoje
            </a>
        @endif
    </div>

    <!-- Indicadores de Atenção com Painel Flutuante Interativo -->
    @if($overdueBills->isNotEmpty() || $dueSoonBills->isNotEmpty() || $reviewBills->isNotEmpty())
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if($overdueBills->isNotEmpty())
                <div class="position-relative" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false">
                    <button type="button"
                            @click="open = !open"
                            class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 d-inline-flex align-items-center gap-2 fs-6"
                            title="Atrasada(s): {{ $overdueBills->pluck('expense.title')->join(', ') }}">
                        <i class="bi bi-exclamation-octagon-fill"></i>
                        <span class="fw-semibold">{{ $overdueBills->count() }}</span>
                        <span class="small fw-normal d-none d-sm-inline">atrasada(s)</span>
                    </button>

                    <!-- Card Flutuante de Contas Atrasadas -->
                    <div x-show="open"
                         x-transition.opacity.duration.150ms
                         x-cloak
                         class="position-absolute end-0 mt-2 p-3 rounded-3 bg-dark border border-danger shadow-lg"
                         style="min-width: 270px; z-index: 1050;">
                        <div class="small fw-semibold text-danger text-uppercase mb-2">
                            <i class="bi bi-exclamation-octagon-fill me-1"></i>Contas Atrasadas
                        </div>
                        <ul class="list-unstyled mb-0 d-flex flex-column gap-1 small">
                            @foreach($overdueBills as $item)
                                <li class="d-flex justify-content-between align-items-center text-light">
                                    <span>{{ $item->expense->title }} ({{ $item->due_date->format('d/m') }})</span>
                                    <span class="fw-semibold text-danger">R$ {{ number_format($item->getAmountForScope($scope), 2, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @if($dueSoonBills->isNotEmpty())
                <div class="position-relative" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false">
                    <button type="button"
                            @click="open = !open"
                            class="badge rounded-pill bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 d-inline-flex align-items-center gap-2 fs-6"
                            title="Vence em até 3 dias: {{ $dueSoonBills->pluck('expense.title')->join(', ') }}">
                        <i class="bi bi-clock-history"></i>
                        <span class="fw-semibold">{{ $dueSoonBills->count() }}</span>
                        <span class="small fw-normal d-none d-sm-inline">vencendo</span>
                    </button>

                    <!-- Card Flutuante de Contas Vencendo em Breve -->
                    <div x-show="open"
                         x-transition.opacity.duration.150ms
                         x-cloak
                         class="position-absolute end-0 mt-2 p-3 rounded-3 bg-dark border border-warning shadow-lg"
                         style="min-width: 270px; z-index: 1050;">
                        <div class="small fw-semibold text-warning text-uppercase mb-2">
                            <i class="bi bi-clock-history me-1"></i>Vence em até 3 dias
                        </div>
                        <ul class="list-unstyled mb-0 d-flex flex-column gap-1 small">
                            @foreach($dueSoonBills as $item)
                                <li class="d-flex justify-content-between align-items-center text-light">
                                    <span>{{ $item->expense->title }} ({{ $item->due_date->format('d/m') }})</span>
                                    <span class="fw-semibold text-warning">R$ {{ number_format($item->getAmountForScope($scope), 2, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @if($reviewBills->isNotEmpty())
                <div class="position-relative" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false">
                    <button type="button"
                            @click="open = !open"
                            class="badge rounded-pill bg-info-subtle text-info border border-info-subtle px-3 py-2 d-inline-flex align-items-center gap-2 fs-6"
                            title="Confirmar valor variável: {{ $reviewBills->pluck('expense.title')->join(', ') }}">
                        <i class="bi bi-pencil-square"></i>
                        <span class="fw-semibold">{{ $reviewBills->count() }}</span>
                        <span class="small fw-normal d-none d-sm-inline">variável(is)</span>
                    </button>

                    <!-- Card Flutuante de Contas Variáveis Pendentes -->
                    <div x-show="open"
                         x-transition.opacity.duration.150ms
                         x-cloak
                         class="position-absolute end-0 mt-2 p-3 rounded-3 bg-dark border border-info shadow-lg"
                         style="min-width: 270px; z-index: 1050;">
                        <div class="small fw-semibold text-info text-uppercase mb-2">
                            <i class="bi bi-pencil-square me-1"></i>Confirmar Valor Variável
                        </div>
                        <ul class="list-unstyled mb-0 d-flex flex-column gap-1 small">
                            @foreach($reviewBills as $item)
                                <li class="d-flex justify-content-between align-items-center text-light">
                                    <span>{{ $item->expense->title }} ({{ $item->due_date->format('d/m') }})</span>
                                    <span class="fw-semibold text-info">R$ {{ number_format($item->getAmountForScope($scope), 2, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

<!-- 3. Barra Compacta de Resumo Financeiro -->
<div class="card-dark px-3 py-2 mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <!-- Receitas -->
        <div class="d-flex align-items-baseline gap-2">
            <span class="text-secondary small text-uppercase fw-semibold">Receitas:</span>
            <span class="fw-bold text-info">R$ {{ number_format($totalIncome, 2, ',', '.') }}</span>
        </div>

        <div class="vr text-secondary d-none d-md-block"></div>

        <!-- Total de Contas (com detalhe Pago/Falta inline) -->
        <div class="d-flex flex-wrap align-items-baseline gap-2">
            <span class="text-secondary small text-uppercase fw-semibold">Contas:</span>
            <span class="fw-bold text-white">R$ {{ number_format($totalAmount, 2, ',', '.') }}</span>
            <span class="small text-secondary">
                (Pago: <span class="text-success fw-medium">R$ {{ number_format($paidAmount, 2, ',', '.') }}</span>)
            </span>
        </div>

        <div class="vr text-secondary d-none d-md-block"></div>

        <!-- Falta Pagar -->
        <div class="d-flex align-items-baseline gap-2">
            <span class="text-secondary small text-uppercase fw-semibold">Falta Pagar:</span>
            <span class="fw-bold text-warning">R$ {{ number_format($pendingAmount, 2, ',', '.') }}</span>
        </div>

        <div class="vr text-secondary d-none d-md-block"></div>

        <!-- Saldo Livre -->
        <div class="d-flex align-items-baseline gap-2">
            <span class="text-secondary small text-uppercase fw-semibold">Saldo Livre:</span>
            <span class="fw-bold {{ $freeBalance >= 0 ? 'text-success' : 'text-danger' }}">
                R$ {{ number_format($freeBalance, 2, ',', '.') }}
            </span>
        </div>
    </div>
</div>

<!-- 4. Tabela Principal de Contas -->
<div class="card-dark overflow-hidden mb-4">
    <div class="p-3 border-bottom border-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-semibold text-white">
                <i class="bi bi-receipt text-primary me-2"></i>Contas & Parcelamentos
            </span>
            <span class="badge bg-secondary-subtle text-secondary border border-secondary">
                {{ $bills->count() }}
            </span>
        </div>

        <button type="button" class="btn btn-sm btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#newExpenseModal">
            <i class="bi bi-plus-lg me-1"></i> Nova Conta / Parcelamento
        </button>
    </div>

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
                                <button type="button"
                                        onclick="openBillDetailModal({{ $bill->id }})"
                                        class="btn btn-link p-0 text-start fw-medium text-white text-decoration-none link-info">
                                    {{ $bill->expense->title }}
                                    @if($bill->installment_label)
                                        <span class="badge bg-secondary ms-1">{{ $bill->installment_label }}</span>
                                    @endif
                                    @if($bill->notes || $bill->expense->notes)
                                        <i class="bi bi-sticky-fill text-info ms-1 small" title="Possui observações"></i>
                                    @endif
                                </button>
                                <div>
                                    <small class="text-secondary">{{ $bill->expense->category }}</small>
                                </div>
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
                                @if($bill->status === 'needs_review')
                                    <button type="button"
                                            onclick="openBillDetailModal({{ $bill->id }}, { confirmPayment: true })"
                                            class="btn btn-sm btn-success"
                                            title="Confirmar valor variável antes de pagar">
                                        <i class="bi bi-check-lg"></i>
                                    </button>
                                @else
                                    <form action="{{ route('finance.bills.toggle-pay', $bill) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                class="btn btn-sm {{ $bill->status === 'paid' ? 'btn-outline-secondary' : 'btn-success' }}"
                                                title="{{ $bill->status === 'paid' ? 'Desfazer pagamento' : 'Marcar como paga' }}">
                                            <i class="bi {{ $bill->status === 'paid' ? 'bi-arrow-counterclockwise' : 'bi-check-lg' }}"></i>
                                        </button>
                                    </form>
                                @endif

                                <!-- Botão Editar / Detalhes da Fatura -->
                                <button type="button"
                                        onclick="openBillDetailModal({{ $bill->id }})"
                                        class="btn btn-sm {{ $bill->status === 'needs_review' ? 'btn-info' : 'btn-outline-secondary' }}"
                                        title="Detalhes, notas e valor deste mês">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <!-- Botão Excluir Despesa -->
                                <form action="{{ route('finance.expenses.destroy', $bill->expense) }}" method="POST" class="d-inline"
                                        data-confirm="Excluir esta despesa removerá todas as parcelas/faturas ligadas a ela. Confirma?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir despesa">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- 5. Seção de Fontes de Receita do Mês -->
<div class="card-dark overflow-hidden">
    <div class="p-3 border-bottom border-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-3">
            <span class="fw-semibold text-white">
                <i class="bi bi-wallet2 text-info me-2"></i>Receitas Vigentes em {{ ucfirst($currentMonth->translatedFormat('M/Y')) }}
            </span>
            <span class="text-info fw-semibold small">Total: R$ {{ number_format($totalIncome, 2, ',', '.') }}</span>
        </div>

        <button type="button" class="btn btn-sm btn-outline-info fw-medium" data-bs-toggle="modal" data-bs-target="#newIncomeModal">
            <i class="bi bi-cash-coin me-1"></i> Nova Receita / Extra
        </button>
    </div>

    @if($incomes->isEmpty())
        <div class="p-4 text-center text-secondary small">
            Nenhuma receita cadastrada para este mês. Clique em <strong>Nova Receita / Extra</strong> para lançar seu salário ou ganhos avulsos.
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle mb-0">
                <thead class="table-active text-secondary small text-uppercase">
                    <tr>
                        <th class="ps-3">Dia Previsto</th>
                        <th>Fonte de Renda</th>
                        <th>Beneficiário</th>
                        <th>Frequência</th>
                        <th class="text-end">Valor</th>
                        <th class="text-end pe-3">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($incomes as $income)
                        <tr>
                            <td class="ps-3 text-secondary fw-semibold">
                                Dia {{ str_pad($income->receipt_day, 2, '0', STR_PAD_LEFT) }}
                            </td>
                            <td>
                                <div class="fw-medium text-white">{{ $income->title }}</div>
                                @if($income->notes)
                                    <small class="text-secondary">{{ $income->notes }}</small>
                                @endif
                            </td>
                            <td>
                                <span class="badge rounded-pill" style="background-color: {{ $income->owner_color }}; color: #fff;">
                                    {{ $income->owner_name }}
                                </span>
                            </td>
                            <td class="small text-secondary">
                                @if($income->type === 'fixed')
                                    <i class="bi bi-arrow-repeat text-info me-1"></i>Salário / Fixa
                                @else
                                    <i class="bi bi-stars text-warning me-1"></i>Extra / Esporádica
                                @endif
                            </td>
                            <td class="text-end fw-semibold text-info">
                                R$ {{ number_format($income->getAmountForScope($scope), 2, ',', '.') }}
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                @if($income->type === 'fixed')
                                    <button type="button"
                                            class="btn btn-sm btn-outline-info"
                                            data-bs-toggle="modal"
                                            data-bs-target="#adjustIncomeModal-{{ $income->id }}"
                                            title="Reajustar valor a partir de {{ $currentMonth->translatedFormat('M/Y') }}">
                                        <i class="bi bi-graph-up-arrow"></i>
                                    </button>
                                @endif

                                <form action="{{ route('finance.incomes.destroy', $income) }}" method="POST" class="d-inline"
                                        data-confirm="{{ $income->type === 'fixed' ? 'Encerrar esta receita fixa a partir de ' . $currentMonth->translatedFormat('M/Y') . ' (mantendo meses anteriores)?' : 'Remover esta receita extra?' }}"
                                        data-confirm-label="{{ $income->type === 'fixed' ? 'Encerrar' : 'Remover' }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="stop_month" value="{{ $currentMonth->format('Y-m') }}">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Encerrar / Remover receita">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>

                        @if($income->type === 'fixed')
                            <div class="modal fade" id="adjustIncomeModal-{{ $income->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered modal-sm">
                                    <div class="modal-content bg-dark border-secondary">
                                        <form action="{{ route('finance.incomes.adjust', $income) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="effective_month" value="{{ $currentMonth->format('Y-m') }}">
                                            <div class="modal-header border-secondary">
                                                <h6 class="modal-title">Reajustar: {{ $income->title }}</h6>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p class="small text-secondary">
                                                    O novo valor valerá a partir de <strong>{{ ucfirst($currentMonth->translatedFormat('M/Y')) }}</strong>, preservando o histórico dos meses anteriores.
                                                </p>
                                                <div class="mb-2">
                                                    <label class="form-label small">Novo valor líquido (R$)</label>
                                                    <input type="number" step="0.01" name="amount"
                                                           class="form-control @if(session('failed_income_id') == $income->id && $errors->adjustIncome->has('amount')) is-invalid @endif"
                                                           value="{{ session('failed_income_id') == $income->id ? old('amount') : $income->amount }}"
                                                           required>
                                                    @if(session('failed_income_id') == $income->id)
                                                        @error('amount', 'adjustIncome')
                                                            <div class="invalid-feedback">{{ $message }}</div>
                                                        @enderror
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="modal-footer border-secondary">
                                                <button type="submit" class="btn btn-info btn-sm w-100 fw-medium">Aplicar Reajuste</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- Scripts de inicialização de Tooltips e reabertura de Modais de Reajuste -->
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            new bootstrap.Tooltip(el);
        });

        @if($errors->adjustIncome->any() && session('failed_income_id'))
            const adjustModalEl = document.getElementById('adjustIncomeModal-{{ session('failed_income_id') }}');
            if (adjustModalEl) {
                new bootstrap.Modal(adjustModalEl).show();
            }
        @endif
    });
</script>
@endpush

{{-- Modais do Módulo de Contas --}}
@include('modules.finance.partials.new-expense-modal')
@include('modules.finance.partials.new-income-modal')
@include('modules.finance.partials.bill-detail-modal')
@endsection