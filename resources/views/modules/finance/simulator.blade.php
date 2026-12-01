@extends('layouts.app')

@section('title', 'Simulador de Impacto Futuro - OrganizaCasal')

@section('content')
<div x-data="simulatorApp({{ \Illuminate\Support\Js::from($projections) }})">
    <!-- Cabeçalho e Filtro de Escopo -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h2 class="h4 mb-1 fw-semibold text-white">Simulador de Compras & Comprometimento</h2>
            <p class="text-secondary small mb-0">Teste o impacto de novas parcelas nas receitas e no saldo livre dos próximos 12 meses.</p>
        </div>

        <div class="btn-group" role="group">
            <button type="button"
                    @click="scope = 'all'"
                    class="btn btn-sm"
                    :class="scope === 'all' ? 'btn-light fw-semibold' : 'btn-outline-secondary'">
                Orçamento Total da Casa
            </button>
            <button type="button"
                    @click="scope = 'mine_and_house'"
                    class="btn btn-sm"
                    :class="scope === 'mine_and_house' ? 'btn-light fw-semibold' : 'btn-outline-secondary'">
                Minhas + Casa ({{ $activeProfile->name }})
            </button>
        </div>
    </div>

    <div class="row g-4">
        <!-- Coluna Esquerda: Formulário de Simulação ao Vivo + Salvar Cenário -->
        <div class="col-lg-5">
            <div class="card-dark p-4 mb-4">
                <h5 class="fw-semibold text-white mb-3">
                    <i class="bi bi-sliders2 text-primary me-2"></i>Testar Nova Compra
                </h5>

                <form action="{{ route('finance.simulator.store') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label small">O que vocês estão pensando em comprar?</label>
                        <input type="text" name="title" x-model="title"
                               class="form-control @error('title', 'createSimulation') is-invalid @enderror"
                               placeholder="Ex: Geladeira Nova, Viagem, Celular..." required>
                        @error('title', 'createSimulation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small">Valor da Parcela (R$)</label>
                            <input type="text" inputmode="decimal" name="base_amount" x-model="rawAmount"
                                   class="form-control @error('base_amount', 'createSimulation') is-invalid @enderror"
                                   placeholder="Ex: 350,00" required>
                            @error('base_amount', 'createSimulation')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Qtd. de Parcelas</label>
                            <input type="number" name="total_installments" x-model.number="installments"
                                   min="1" max="60"
                                   class="form-control @error('total_installments', 'createSimulation') is-invalid @enderror" required>
                            @error('total_installments', 'createSimulation')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small">Mês da 1ª Parcela</label>
                            <select x-model="startMonthIndex" class="form-select">
                                @foreach($projections['all'] as $idx => $month)
                                    <option value="{{ $idx }}">
                                        {{ $month['label'] }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="hidden" name="start_date" :value="selectedStartDate">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Responsável</label>
                            <select name="profile_id" x-model="selectedProfileId" class="form-select">
                                <option value="">Compartilhada (Casa)</option>
                                @foreach($profiles as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <input type="hidden" name="category" value="Simulação">
                    <input type="hidden" name="due_day" value="10">

                    <!-- Resumo Instantâneo do Teste -->
                    <div class="p-3 rounded-3 mb-3" style="background-color: #252525; border: 1px solid #333;">
                        <div class="d-flex justify-content-between small text-secondary mb-1">
                            <span>Valor Total da Compra:</span>
                            <strong class="text-white" x-text="formatMoney(parsedAmount * (installments || 0))"></strong>
                        </div>
                        <div class="d-flex justify-content-between small text-secondary">
                            <span>Impacto Mensal:</span>
                            <strong class="text-warning" x-text="'+ ' + formatMoney(parsedAmount) + ' / mês'"></strong>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 fw-medium">
                        <i class="bi bi-bookmark-plus me-1"></i> Salvar Cenário na Projeção
                    </button>
                </form>
            </div>

            <!-- Lista de Cenários Salvos -->
            <div class="card-dark p-4">
                <h6 class="fw-semibold text-white mb-3">
                    <i class="bi bi-layers-half text-info me-2"></i>Cenários Salvos ({{ $savedSimulations->count() }})
                </h6>

                @if($savedSimulations->isEmpty())
                    <p class="text-secondary small mb-0">Nenhum cenário salvo ainda. Use o formulário acima para guardar uma simulação e comparar.</p>
                @else
                    <div class="d-flex flex-column gap-2">
                        @foreach($savedSimulations as $sim)
                            <div class="p-3 rounded-3 d-flex justify-content-between align-items-center gap-2" style="background-color: #252525;">
                                <div>
                                    <div class="fw-medium text-white">
                                        {{ $sim->title }}
                                        <span class="badge rounded-pill ms-1" style="background-color: {{ $sim->owner_color }};">
                                            {{ $sim->owner_name }}
                                        </span>
                                    </div>
                                    <div class="small text-secondary">
                                        {{ $sim->total_installments }}x de R$ {{ number_format($sim->base_amount, 2, ',', '.') }}
                                        (início {{ $sim->start_date->translatedFormat('M/Y') }})
                                    </div>
                                </div>

                                <div class="d-flex gap-1">
                                    <!-- Botão Efetivar Compra -->
                                    <form action="{{ route('finance.simulator.promote', $sim) }}" method="POST"
                                          onsubmit="return confirm('Efetivar esta compra e lançá-la nas contas reais da casa?')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success" title="Efetivar compra (transformar em conta real)">
                                            <i class="bi bi-check-circle me-1"></i>Efetivar
                                        </button>
                                    </form>

                                    <!-- Botão Descartar Simulação -->
                                    <form action="{{ route('finance.simulator.destroy', $sim) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Descartar cenário">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Coluna Direita: Tabela de Projeção dos Próximos 12 Meses com Receitas e Saldo Livre -->
        <div class="col-lg-7">
            <div class="card-dark overflow-hidden">
                <div class="p-3 border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <span class="fw-semibold text-white">Projeção dos Próximos 12 Meses</span>
                    <span class="badge bg-warning text-dark" x-show="parsedAmount > 0">
                        Pré-visualizando teste ao vivo
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-dark table-hover align-middle mb-0">
                        <thead class="table-active text-secondary small text-uppercase">
                            <tr>
                                <th class="ps-3">Mês</th>
                                <th class="text-end">Receitas</th>
                                <th class="text-end">Contas Reais</th>
                                <th class="text-end">Simulações</th>
                                <th class="text-end">Total Saídas</th>
                                <th class="text-end pe-3">Saldo Livre</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, index) in rows" :key="row.month_key">
                                <tr :class="liveTestForMonth(index) > 0 ? 'table-active' : ''">
                                    <td class="ps-3 fw-medium text-white" x-text="row.label"></td>
                                    <td class="text-end text-info" x-text="formatMoney(row.income_total)"></td>
                                    <td class="text-end text-secondary" x-text="formatMoney(row.real_total)"></td>
                                    <td class="text-end text-warning"
                                        x-text="(row.simulated_total + liveTestForMonth(index)) > 0 ? '+ ' + formatMoney(row.simulated_total + liveTestForMonth(index)) : '-'">
                                    </td>
                                    <td class="text-end fw-semibold text-white"
                                        x-text="formatMoney(row.combined_total + liveTestForMonth(index))">
                                    </td>
                                    <td class="text-end pe-3 fw-bold"
                                        :class="freeBalanceForMonth(row, index) >= 0 ? 'text-success' : 'text-danger'"
                                        x-text="formatMoney(freeBalanceForMonth(row, index))">
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function simulatorApp(allProjections) {
        return {
            projections: allProjections,
            scope: 'all',
            title: '{{ old('title', '') }}',
            rawAmount: '{{ old('base_amount', '') }}',
            installments: {{ old('total_installments', 6) }},
            startMonthIndex: 1,
            selectedProfileId: '',

            get rows() {
                return this.projections[this.scope] || [];
            },

            get parsedAmount() {
                if (!this.rawAmount) return 0;
                const cleaned = String(this.rawAmount).replace(/\./g, '').replace(',', '.');
                const val = parseFloat(cleaned);
                return isNaN(val) || val < 0 ? 0 : val;
            },

            get selectedStartDate() {
                const row = this.rows[this.startMonthIndex] || this.rows[0];
                return row ? row.month_key + '-01' : '';
            },

            liveTestForMonth(monthIndex) {
                const start = parseInt(this.startMonthIndex) || 0;
                const count = parseInt(this.installments) || 0;
                if (this.parsedAmount <= 0 || count <= 0) return 0;

                if (monthIndex >= start && monthIndex < (start + count)) {
                    if (this.scope === 'mine_and_house') {
                        // Compartilhada (Casa): soma metade
                        if (this.selectedProfileId === '') {
                            return this.parsedAmount / 2;
                        }
                        // Outro perfil (ex: Júlia): não entra no orçamento de Genival
                        if (String(this.selectedProfileId) !== '{{ $activeProfile->id }}') {
                            return 0;
                        }
                    }
                    return this.parsedAmount;
                }
                return 0;
            },

            freeBalanceForMonth(row, monthIndex) {
                const totalOut = Number(row.combined_total || 0) + this.liveTestForMonth(monthIndex);
                return Number(row.income_total || 0) - totalOut;
            },

            formatMoney(value) {
                return Number(value || 0).toLocaleString('pt-BR', {
                    style: 'currency',
                    currency: 'BRL'
                });
            }
        }
    }
</script>
@endsection