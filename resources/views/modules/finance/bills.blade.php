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

<!-- 3. Cards de Resumo Financeiro -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card-dark p-3 h-100">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Receitas no Mês</div>
            <div class="h4 mb-0 fw-bold text-info">R$ {{ number_format($totalIncome, 2, ',', '.') }}</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-dark p-3 h-100">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Total de Contas</div>
            <div class="h4 mb-0 fw-bold text-white">R$ {{ number_format($totalAmount, 2, ',', '.') }}</div>
            <div class="small text-secondary mt-1" style="font-size: 0.78rem;">
                Pago: <span class="text-success fw-medium">R$ {{ number_format($paidAmount, 2, ',', '.') }}</span> ·
                Falta: <span class="text-warning fw-medium">R$ {{ number_format($pendingAmount, 2, ',', '.') }}</span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-dark p-3 h-100">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Falta Pagar</div>
            <div class="h4 mb-0 fw-bold text-warning">R$ {{ number_format($pendingAmount, 2, ',', '.') }}</div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card-dark p-3 h-100">
            <div class="text-secondary small text-uppercase fw-semibold mb-1">Saldo Livre Previsto</div>
            <div class="h4 mb-0 fw-bold {{ $freeBalance >= 0 ? 'text-success' : 'text-danger' }}">
                R$ {{ number_format($freeBalance, 2, ',', '.') }}
            </div>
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
                                      onsubmit="return confirm('Excluir esta despesa removerá todas as parcelas/faturas ligadas a ela. Confirma?')">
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
                                      onsubmit="return confirm('{{ $income->type === 'fixed' ? 'Encerrar esta receita fixa a partir de ' . $currentMonth->translatedFormat('M/Y') . ' (mantendo meses anteriores)?' : 'Remover esta receita extra?' }}')">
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
                    <div class="mb-2">
                        <label class="form-label">Observações Gerais da Conta (Opcional)</label>
                        <textarea name="notes" rows="2"
                                  class="form-control @error('notes', 'createExpense') is-invalid @enderror"
                                  placeholder="Ex: Débito automático, login da fatura, detalhes do parcelamento...">{{ old('notes') }}</textarea>
                        @error('notes', 'createExpense')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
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

<!-- Modal: Nova Receita / Ganho Extra -->
<div class="modal fade" id="newIncomeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary" x-data="{ incomeType: '{{ old('type', 'fixed') }}' }">
            <form action="{{ route('finance.incomes.store') }}" method="POST">
                @csrf
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">Cadastrar Receita / Ganho Extra</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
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
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-info fw-medium">Salvar Receita</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Scripts de inicialização de Tooltips e reabertura de Modais com erro -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Ativa tooltips do Bootstrap nos ícones indicadores de status
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            new bootstrap.Tooltip(el);
        });

        @if($errors->createExpense->any())
            new bootstrap.Modal(document.getElementById('newExpenseModal')).show();
        @endif

        @if($errors->createIncome->any())
            new bootstrap.Modal(document.getElementById('newIncomeModal')).show();
        @endif

        @if($errors->adjustIncome->any() && session('failed_income_id'))
            const adjustModalEl = document.getElementById('adjustIncomeModal-{{ session('failed_income_id') }}');
            if (adjustModalEl) {
                new bootstrap.Modal(adjustModalEl).show();
            }
        @endif
    });
</script>

<!-- Modal Único: Detalhes, Notas e Ações da Fatura -->
<div class="modal fade" id="billDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary text-light">
            <div class="modal-header border-secondary">
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h5 class="modal-title mb-0 text-white" id="bdTitle">Carregando...</h5>
                        <span class="badge bg-secondary d-none" id="bdInstallment"></span>
                    </div>
                    <div class="small text-secondary mt-1">
                        <span id="bdCategory"></span> · <span id="bdType"></span>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <!-- Metadados rápidos -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 px-3 rounded-3 bg-black bg-opacity-25 border border-secondary-subtle mb-3 small">
                    <div>
                        <span class="text-secondary">Vencimento:</span>
                        <strong class="ms-1" id="bdDueDate"></strong>
                        <span class="badge ms-1 d-none" id="bdDueBadge"></span>
                    </div>
                    <div>
                        <span class="badge rounded-pill" id="bdOwnerBadge"></span>
                    </div>
                </div>

                <!-- Status de pagamento -->
                <div class="alert py-2 px-3 small mb-3 d-flex justify-content-between align-items-center" id="bdStatusBox">
                    <span id="bdStatusText"></span>
                    <form id="bdTogglePayForm" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-sm" id="bdTogglePayBtn"></button>
                    </form>
                </div>

                <!-- Aviso visual quando aberto via botão de Pagar em conta variável (needs_review) -->
                <div class="alert alert-info py-2 px-3 small mb-3 d-none" id="bdReviewPayBanner">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    <strong>Conta variável:</strong> confira ou ajuste o valor exato deste mês antes de concluir o pagamento.
                </div>

                <!-- Formulário de Edição de Valor e Notas -->
                <form id="bdUpdateForm" method="POST">
                    @csrf
                    @method('PUT')

                    <input type="hidden" name="mark_as_paid" id="bdMarkAsPaid" value="0">

                    <div class="mb-3">
                        <label class="form-label small text-secondary">Valor desta fatura (R$)</label>
                        <input type="number" step="0.01" name="amount" id="bdAmount" class="form-control" required>
                        <div class="form-check mt-1 d-none" id="bdUpdateBaseWrapper">
                            <input class="form-check-input" type="checkbox" name="update_base" value="1" id="bdUpdateBase">
                            <label class="form-check-label small text-secondary" for="bdUpdateBase">
                                Atualizar também o valor base para os próximos meses
                            </label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small text-secondary">
                            <i class="bi bi-receipt me-1 text-info"></i>Notas desta fatura (mês específico)
                        </label>
                        <textarea name="bill_notes" id="bdBillNotes" rows="2" class="form-control"
                                  placeholder="Ex: Consumo mais alto pelo ar-condicionado, pago via PIX..."></textarea>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small text-secondary">
                            <i class="bi bi-journal-text me-1 text-warning"></i>Observações gerais da conta (todas as parcelas/meses)
                        </label>
                        <textarea name="expense_notes" id="bdExpenseNotes" rows="2" class="form-control"
                                  placeholder="Ex: Portal de acesso, número do contrato, dia de fechamento..."></textarea>
                    </div>
                </form>
            </div>

            <div class="modal-footer border-secondary justify-content-between">
                <form id="bdDestroyForm" method="POST"
                      onsubmit="return confirm('Excluir esta despesa removerá todas as parcelas/faturas ligadas a ela. Confirma?')">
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
        </div>
    </div>
</div>

<script>
    async function openBillDetailModal(billId, options = {}) {
        const confirmPayment = Boolean(options.confirmPayment);
        const modalEl = document.getElementById('billDetailModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

        document.getElementById('bdTitle').textContent = 'Carregando...';
        modal.show();

        try {
            const response = await fetch(`{{ url('/financas/faturas') }}/${billId}`, {
                headers: { 'Accept': 'application/json' }
            });

            if (!response.ok) throw new Error('Falha ao carregar fatura');
            const data = await response.json();

            document.getElementById('bdTitle').textContent = data.title;
            document.getElementById('bdCategory').textContent = data.category;
            document.getElementById('bdType').textContent = data.type_label;

            const instEl = document.getElementById('bdInstallment');
            if (data.installment_label) {
                instEl.textContent = data.installment_label;
                instEl.classList.remove('d-none');
            } else {
                instEl.classList.add('d-none');
            }

            const dueEl = document.getElementById('bdDueDate');
            dueEl.textContent = data.due_date_formatted;
            dueEl.className = 'ms-1 fw-semibold ' + (data.is_overdue ? 'text-danger' : (data.is_due_soon ? 'text-warning' : 'text-white'));

            const dueBadge = document.getElementById('bdDueBadge');
            if (data.is_overdue) {
                dueBadge.textContent = 'Atrasada';
                dueBadge.className = 'badge bg-danger ms-1';
            } else if (data.is_due_soon) {
                dueBadge.textContent = 'Vence em breve';
                dueBadge.className = 'badge bg-warning text-dark ms-1';
            } else {
                dueBadge.className = 'badge ms-1 d-none';
            }

            const ownerBadge = document.getElementById('bdOwnerBadge');
            ownerBadge.textContent = data.owner_name;
            ownerBadge.style.backgroundColor = data.owner_color;
            ownerBadge.style.color = '#fff';

            const statusBox = document.getElementById('bdStatusBox');
            const statusText = document.getElementById('bdStatusText');
            const toggleBtn = document.getElementById('bdTogglePayBtn');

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

            document.getElementById('bdAmount').value = data.amount;
            document.getElementById('bdBillNotes').value = data.bill_notes;
            document.getElementById('bdExpenseNotes').value = data.expense_notes;
            document.getElementById('bdUpdateBase').checked = false;

            const updateBaseWrapper = document.getElementById('bdUpdateBaseWrapper');
            if (data.type !== 'installment') {
                updateBaseWrapper.classList.remove('d-none');
            } else {
                updateBaseWrapper.classList.add('d-none');
            }

            const reviewBanner = document.getElementById('bdReviewPayBanner');
            const markAsPaidInput = document.getElementById('bdMarkAsPaid');
            const submitBtn = document.getElementById('bdSubmitBtn');
            const amountInput = document.getElementById('bdAmount');

            if (confirmPayment && data.status === 'needs_review') {
                reviewBanner.classList.remove('d-none');
                markAsPaidInput.value = '1';
                submitBtn.className = 'btn btn-sm btn-success fw-medium';
                submitBtn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Confirmar Valor e Pagar';

                setTimeout(() => {
                    amountInput.focus();
                    amountInput.select();
                }, 250);
            } else {
                reviewBanner.classList.add('d-none');
                markAsPaidInput.value = '0';
                submitBtn.className = 'btn btn-sm btn-primary fw-medium';
                submitBtn.innerHTML = '<i class="bi bi-check2-circle me-1"></i>Salvar Alterações';
            }

            document.getElementById('bdUpdateForm').action = data.update_url;
            document.getElementById('bdTogglePayForm').action = data.toggle_pay_url;
            document.getElementById('bdDestroyForm').action = data.destroy_expense_url;
        } catch (error) {
            document.getElementById('bdTitle').textContent = 'Erro ao carregar detalhes';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const params = new URLSearchParams(window.location.search);
        const billId = params.get('bill');
        if (billId) {
            openBillDetailModal(billId);
            // Limpa o parâmetro da URL para não reabrir se o usuário recarregar manualmente
            params.delete('bill');
            const cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.history.replaceState({}, '', cleanUrl);
        }
    });
</script>
@endsection