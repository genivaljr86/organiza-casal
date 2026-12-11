{{--
    Componente Reutilizável: Simulador de Compras & Comprometimento Futuro
    Pode ser embutido na tela dedicada de Finanças ou dentro de um Modal no Planejamento.

    Props:
      - $projections: array ['all' => Collection, 'mine_and_house' => Collection]
      - $profiles: Collection<Profile>
      - $categories: Collection<Category>
      - $activeProfile: Profile
      - $inModal: bool (ajusta layout e habilita pré-preenchimento dinâmico via evento)
--}}
@props([
    'projections',
    'profiles',
    'categories',
    'activeProfile',
    'inModal' => false,
])

@php
    $simulatorConfig = [
        'projections' => $projections,
        'activeProfileId' => (string) $activeProfile->id,
        'storeUrl' => route('finance.simulator.store'),
        'csrf' => csrf_token(),
        'inModal' => $inModal,
        'defaultTitle' => old('title', ''),
        'defaultCategory' => old('category', $categories->firstWhere('name', 'Geral')?->name ?? ($categories->first()?->name ?? 'Geral')),
        'defaultAmount' => old('base_amount', ''),
        'defaultInstallments' => (int) old('total_installments', 6),
        'defaultDueDay' => (int) old('due_day', 10),
    ];
@endphp

<div x-data='installmentSimulator(@json($simulatorConfig))'
     x-on:open-simulator-with.window="prefill($event.detail)">

    {{-- Filtro de Escopo + Alerta de Feedback (quando usado em modal sem reload) --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="btn-group" role="group" aria-label="Escopo da simulação">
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

        <span class="badge bg-warning text-dark" x-show="parsedAmount > 0" x-cloak>
            Pré-visualizando impacto ao vivo
        </span>
    </div>

    {{-- Mensagem de sucesso/erro inline para submissão via Fetch no modal --}}
    <template x-if="feedbackMessage">
        <div class="alert py-2 px-3 small d-flex justify-content-between align-items-center mb-3"
             :class="feedbackType === 'success' ? 'alert-success' : 'alert-danger'">
            <span x-text="feedbackMessage"></span>
            <button type="button" class="btn-close btn-sm" @click="feedbackMessage = ''"></button>
        </div>
    </template>

    <div class="row g-4">
        {{-- Coluna Esquerda: Formulário da Compra / Simulação --}}
        <div class="{{ $inModal ? 'col-lg-5' : 'col-12' }}">
            <form action="{{ route('finance.simulator.store') }}"
                  method="POST"
                  @if($inModal) x-on:submit.prevent="submitAjax(false)" @endif>
                @csrf

                <div class="mb-3">
                    <label class="form-label small text-secondary">Descrição da Compra / Conta</label>
                    <input type="text"
                           name="title"
                           x-model="title"
                           class="form-control @error('title', 'createSimulation') is-invalid @enderror"
                           placeholder="Ex: Geladeira Nova, Cadeira Escritório, Viagem..."
                           required>
                    @error('title', 'createSimulation')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small text-secondary">Categoria</label>
                        <select name="category" x-model="category" class="form-select" required>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->name }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small text-secondary">Responsável</label>
                        <select name="profile_id" x-model="selectedProfileId" class="form-select">
                            <option value="">Compartilhada (Casa)</option>
                            @foreach($profiles as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small text-secondary">Valor da Parcela (R$)</label>
                        <input type="text"
                               inputmode="decimal"
                               name="base_amount"
                               x-model="rawAmount"
                               class="form-control @error('base_amount', 'createSimulation') is-invalid @enderror"
                               placeholder="Ex: 350,00"
                               required>
                        @error('base_amount', 'createSimulation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label small text-secondary">Qtd. de Parcelas</label>
                        <input type="number"
                               name="total_installments"
                               x-model.number="installments"
                               min="1"
                               max="120"
                               class="form-control @error('total_installments', 'createSimulation') is-invalid @enderror"
                               required>
                        @error('total_installments', 'createSimulation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label small text-secondary">Mês da 1ª Parcela</label>
                        <select x-model="startMonthIndex" class="form-select">
                            @foreach($projections['all'] as $idx => $month)
                                <option value="{{ $idx }}">{{ $month['label'] }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="start_date" :value="selectedStartDate">
                    </div>
                    <div class="col-5">
                        <label class="form-label small text-secondary">Dia Venc.</label>
                        <input type="number"
                               name="due_day"
                               x-model.number="dueDay"
                               min="1"
                               max="31"
                               class="form-control"
                               required>
                    </div>
                </div>

                {{-- Resumo Instantâneo --}}
                <div class="p-3 rounded-3 mb-3" style="background-color: #252525; border: 1px solid #333;">
                    <div class="d-flex justify-content-between small text-secondary mb-1">
                        <span>Valor Total:</span>
                        <strong class="text-white" x-text="formatMoney(parsedAmount * (installments || 0))"></strong>
                    </div>
                    <div class="d-flex justify-content-between small text-secondary">
                        <span>Impacto Mensal:</span>
                        <strong class="text-warning" x-text="'+ ' + formatMoney(parsedAmount) + ' / mês'"></strong>
                    </div>
                </div>

                {{-- Ações: Salvar Cenário ou Lançar Direto nas Contas Reais --}}
                <div class="d-flex flex-column gap-2">
                    @if($inModal)
                        <button type="button"
                                @click="submitAjax(true)"
                                :disabled="submitting"
                                class="btn btn-success w-100 fw-medium">
                            <i class="bi bi-check2-circle me-1"></i> Lançar como Conta Real
                        </button>
                        <button type="submit"
                                :disabled="submitting"
                                class="btn btn-outline-primary w-100 fw-medium">
                            <i class="bi bi-bookmark-plus me-1"></i> Salvar Apenas como Simulação
                        </button>
                    @else
                        <button type="submit" name="launch_as_real" value="0" class="btn btn-primary w-100 fw-medium">
                            <i class="bi bi-bookmark-plus me-1"></i> Salvar Cenário na Projeção
                        </button>
                        <button type="submit"
                                name="launch_as_real"
                                value="1"
                                class="btn btn-outline-success w-100 fw-medium"
                                data-confirm="Lançar esta compra diretamente nas contas reais?"
                                data-confirm-label="Lançar Conta"
                                data-confirm-variant="success">
                            <i class="bi bi-check2-circle me-1"></i> Lançar Direto nas Contas Reais
                        </button>
                    @endif
                </div>
            </form>
        </div>

        {{-- Coluna Direita: Tabela de Projeção dos Próximos 12 Meses --}}
        <div class="{{ $inModal ? 'col-lg-7' : 'col-12 mt-4' }}">
            <div class="rounded-3 border border-secondary overflow-hidden bg-dark">
                <div class="px-3 py-2 border-bottom border-secondary d-flex justify-content-between align-items-center">
                    <span class="fw-semibold text-white small">Projeção dos Próximos 12 Meses</span>
                    <span class="text-secondary small" x-text="scope === 'all' ? 'Visão Casal' : 'Sua Visão'"></span>
                </div>

                <div class="table-responsive" style="{{ $inModal ? 'max-height: 410px;' : '' }}">
                    <table class="table table-dark table-sm table-hover align-middle mb-0">
                        <thead class="table-active text-secondary small text-uppercase">
                            <tr>
                                <th class="ps-3">Mês</th>
                                <th class="text-end">Receitas</th>
                                <th class="text-end">Reais</th>
                                <th class="text-end">Simul.</th>
                                <th class="text-end">Saídas</th>
                                <th class="text-end pe-3">Saldo Livre</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, index) in rows" :key="row.month_key">
                                <tr :class="liveTestForMonth(index) > 0 ? 'table-active' : ''">
                                    <td class="ps-3 fw-medium text-white small" x-text="row.label"></td>
                                    <td class="text-end text-info small" x-text="formatMoney(row.income_total)"></td>
                                    <td class="text-end text-secondary small" x-text="formatMoney(row.real_total)"></td>
                                    <td class="text-end text-warning small"
                                        x-text="(row.simulated_total + liveTestForMonth(index)) > 0 ? '+ ' + formatMoney(row.simulated_total + liveTestForMonth(index)) : '-'">
                                    </td>
                                    <td class="text-end fw-semibold text-white small"
                                        x-text="formatMoney(row.combined_total + liveTestForMonth(index))">
                                    </td>
                                    <td class="text-end pe-3 fw-bold small"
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

@once
<script>
    /**
     * Componente Alpine.js compartilhado pelo Simulador de Parcelas
     * (usado tanto na página dedicada quanto no modal dentro do Planejamento).
     */
    function installmentSimulator(config) {
        return {
            projections: config.projections || { all: [], mine_and_house: [] },
            activeProfileId: String(config.activeProfileId || ''),
            storeUrl: config.storeUrl,
            csrf: config.csrf,
            inModal: Boolean(config.inModal),

            scope: 'all',
            title: config.defaultTitle || '',
            category: config.defaultCategory || 'Geral',
            rawAmount: config.defaultAmount || '',
            installments: config.defaultInstallments || 6,
            startMonthIndex: 1,
            dueDay: config.defaultDueDay || 10,
            selectedProfileId: '',
            notes: '',

            submitting: false,
            feedbackMessage: '',
            feedbackType: 'success',

            /**
             * Preenche os campos automaticamente quando aberto a partir de uma tarefa do Planejamento.
             */
            prefill(detail) {
                if (!detail) return;
                this.title = detail.title || '';
                this.selectedProfileId = detail.profileId ? String(detail.profileId) : '';
                this.notes = detail.notes || '';
                this.rawAmount = '';
                this.installments = 6;
                this.feedbackMessage = '';
            },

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
                        if (this.selectedProfileId === '') {
                            return this.parsedAmount / 2;
                        }
                        if (String(this.selectedProfileId) !== this.activeProfileId) {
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
            },

            /**
             * Submete a simulação ou lançamento real via Fetch API quando usado dentro de modal.
             */
            async submitAjax(launchAsReal) {
                if (this.submitting) return;
                this.submitting = true;
                this.feedbackMessage = '';

                try {
                    const res = await fetch(this.storeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                        body: JSON.stringify({
                            title: this.title,
                            category: this.category,
                            profile_id: this.selectedProfileId || null,
                            base_amount: this.rawAmount,
                            total_installments: this.installments,
                            start_date: this.selectedStartDate,
                            due_day: this.dueDay,
                            notes: this.notes || null,
                            launch_as_real: launchAsReal,
                        }),
                    });

                    const data = await res.json();

                    if (!res.ok) {
                        this.feedbackType = 'danger';
                        this.feedbackMessage = data.message || 'Verifique os campos informados.';
                        return;
                    }

                    this.feedbackType = 'success';
                    this.feedbackMessage = data.message;
                    this.rawAmount = '';
                } catch (e) {
                    this.feedbackType = 'danger';
                    this.feedbackMessage = 'Erro de comunicação ao salvar o lançamento.';
                } finally {
                    this.submitting = false;
                }
            }
        };
    }
</script>
@endonce