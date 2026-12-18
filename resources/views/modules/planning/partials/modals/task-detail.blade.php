{{--
    Modal de Detalhes e Edição da Tarefa + Checklist Reativo de Subtarefas
    Props esperadas:
    - $task: instância de Task com relação 'subtasks' carregada
    - $profiles: coleção de perfis do casal para atribuição de responsável
--}}
@php
    // Serializa as subtarefas iniciais para hidratação direta no estado do Alpine.js
    $initialSubtasks = $task->subtasks->map(fn ($s) => [
        'id' => $s->id,
        'title' => $s->title,
        'description' => $s->description,
        'is_completed' => (bool) $s->is_completed,
        'update_url' => route('planning.subtasks.update', $s),
        'toggle_url' => route('planning.subtasks.toggle', $s),
        'destroy_url' => route('planning.subtasks.destroy', $s),
    ])->values();

    $checklistConfig = [
        'subtasks' => $initialSubtasks,
        'taskId' => $task->id,
        'storeUrl' => route('planning.subtasks.store', $task),
        'csrf' => csrf_token(),
    ];
@endphp

<x-modal id="taskDetailModal-{{ $task->id }}" size="modal-lg" :scrollable="true">
    <x-slot:header>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill" style="background-color: {{ $task->owner_color }}; color: #fff;">
                {{ $task->owner_name }}
            </span>
            <span class="small text-secondary">Detalhes da Tarefa</span>
        </div>
    </x-slot:header>

    {{-- Formulário de Edição dos Dados Principais da Tarefa --}}
    <form action="{{ route('planning.tasks.update', $task) }}" method="POST" class="mb-4 pb-4 border-bottom border-secondary-subtle">
        @csrf
        @method('PUT')

        <!-- Título grande editável estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input"
                   value="{{ $task->title }}"
                   placeholder="Título da tarefa..."
                   required>
        </div>

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Coluna / Status -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-columns-gap"></i>
                    <span>Status</span>
                </div>
                <div class="notion-prop-value">
                    <select name="status" class="form-select form-select-sm notion-control">
                        <option value="not_started" {{ $task->status === 'not_started' ? 'selected' : '' }}>Não Iniciado</option>
                        <option value="in_progress" {{ $task->status === 'in_progress' ? 'selected' : '' }}>Em Andamento</option>
                        <option value="completed" {{ $task->status === 'completed' ? 'selected' : '' }}>Concluído</option>
                    </select>
                </div>
            </div>

            <!-- Responsável -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-person"></i>
                    <span>Responsável</span>
                </div>
                <div class="notion-prop-value">
                    <select name="profile_id" class="form-select form-select-sm notion-control">
                        <option value="" {{ is_null($task->profile_id) ? 'selected' : '' }}>Compartilhada (Casa)</option>
                        @foreach($profiles as $p)
                            <option value="{{ $p->id }}" {{ $task->profile_id == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Data Estimada -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-calendar-event"></i>
                    <span>Data estimada</span>
                </div>
                <div class="notion-prop-value">
                    <input type="date"
                           name="due_date"
                           class="form-control form-control-sm notion-control"
                           value="{{ $task->due_date?->format('Y-m-d') }}">
                </div>
            </div>
        </div>

        <!-- Descrição Geral -->
        <div class="mb-3">
            <div class="small text-secondary mb-2 d-flex align-items-center gap-1">
                <i class="bi bi-text-left"></i>
                <span>Descrição geral</span>
            </div>
            <textarea name="description"
                      rows="2"
                      class="form-control notion-notes-area"
                      placeholder="Anotações gerais, medidas, contatos ou links...">{{ $task->description }}</textarea>
        </div>

        <button type="submit" class="btn btn-sm btn-primary px-3 fw-medium">
            <i class="bi bi-check2 me-1"></i> Salvar Alterações
        </button>
    </form>

    {{-- Checklist de Subtarefas (Estilo Google Keep + Reativo sem Reload) --}}
    <div x-data='taskSubtaskChecklist(@json($checklistConfig))'>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="text-white fw-semibold mb-0">
                <i class="bi bi-check2-square text-info me-2"></i>Checklist de Subtarefas
                <span class="text-secondary fw-normal small ms-1" x-text="`(${completedCount}/${subtasks.length})`"></span>
            </h6>
        </div>

        {{-- Lista de Subtarefas Existentes --}}
        <div class="d-flex flex-column">
            <template x-for="sub in subtasks" :key="sub.id">
                <div class="py-2 px-2 rounded-2 border-bottom border-secondary border-opacity-25">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        {{-- Checkbox + Título alinhados verticalmente --}}
                        <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                            <input type="checkbox"
                                   class="form-check-input m-0 flex-shrink-0"
                                   style="cursor: pointer;"
                                   :checked="sub.is_completed"
                                   x-on:change="toggleSubtask(sub)">

                            <button type="button"
                                    x-on:click="toggleExpand(sub.id)"
                                    class="btn btn-link p-0 border-0 text-start text-decoration-none d-inline-flex align-items-center gap-2 flex-grow-1 min-w-0"
                                    style="line-height: 1.35;"
                                    :class="sub.is_completed ? 'text-secondary text-decoration-line-through' : 'text-white'">
                                <span class="text-truncate" x-text="sub.title"></span>
                                <i x-show="sub.description"
                                   class="bi bi-text-paragraph text-info small flex-shrink-0"
                                   title="Possui descrição detalhada"></i>
                            </button>
                        </div>

                        {{-- Ações da Subtarefa --}}
                        <div class="d-flex align-items-center gap-1 flex-shrink-0">
                            <button type="button"
                                    x-show="sub.description || expandedId === sub.id"
                                    x-on:click="toggleExpand(sub.id)"
                                    class="btn btn-sm btn-link text-secondary p-1 text-decoration-none"
                                    title="Ver ou ocultar descrição">
                                <i class="bi" :class="expandedId === sub.id ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                            </button>

                            <button type="button"
                                    x-on:click="startEdit(sub)"
                                    class="btn btn-sm btn-link text-secondary p-1 text-decoration-none"
                                    title="Editar item">
                                <i class="bi bi-pencil"></i>
                            </button>

                            <button type="button"
                                    x-on:click="deleteSubtask(sub)"
                                    class="btn btn-sm btn-link text-danger p-1 text-decoration-none"
                                    title="Excluir item">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Painel Expansível: Visualização da Descrição ou Formulário de Edição Inline --}}
                    <div x-show="expandedId === sub.id" x-cloak class="mt-2 ps-4">
                        <div x-show="editingId !== sub.id">
                            <p x-show="sub.description"
                               class="small text-light mb-0"
                               x-html="linkifyText(sub.description)"></p>
                            <p x-show="!sub.description"
                               class="small text-secondary fst-italic mb-0">
                                Sem detalhes adicionais. Clique no lápis para adicionar.
                            </p>
                        </div>

                        <div x-show="editingId === sub.id" class="mt-1">
                            <div class="mb-2">
                                <input type="text"
                                       class="form-control form-control-sm notion-control"
                                       x-model="editTitle"
                                       x-on:keydown.enter.prevent="saveEdit(sub)"
                                       x-on:keydown.escape="cancelEdit()"
                                       placeholder="Título do item...">
                            </div>
                            <div class="mb-2">
                                <textarea rows="2"
                                          class="form-control form-control-sm notion-notes-area"
                                          x-model="editDescription"
                                          placeholder="Detalhes, medidas, links ou observações..."></textarea>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="button"
                                        x-on:click="saveEdit(sub)"
                                        :disabled="savingEdit"
                                        class="btn btn-sm btn-info fw-medium">
                                    Salvar
                                </button>
                                <button type="button"
                                        x-on:click="cancelEdit()"
                                        class="btn btn-sm btn-link text-secondary text-decoration-none">
                                    Cancelar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            {{-- Linha "+ Adicionar item" integrada à lista (estilo Google Keep) --}}
            <div class="py-2 px-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-plus-lg text-secondary flex-shrink-0" style="width: 1rem; text-align: center;"></i>

                    <input type="text"
                           x-model="newTitle"
                           x-on:keydown.enter.prevent="addSubtask()"
                           class="form-control form-control-sm bg-transparent border-0 shadow-none text-white px-0"
                           placeholder="Adicionar item ao checklist...">

                    <button type="button"
                            x-show="newTitle.trim().length > 0 || showNewDesc"
                            x-on:click="showNewDesc = !showNewDesc"
                            class="btn btn-sm btn-link text-secondary text-decoration-none text-nowrap px-2"
                            :class="{ 'text-info': showNewDesc }"
                            title="Adicionar descrição detalhada">
                        <i class="bi bi-text-paragraph me-1"></i>Detalhes
                    </button>

                    <button type="button"
                            x-show="newTitle.trim().length > 0"
                            x-on:click="addSubtask()"
                            :disabled="savingNew"
                            class="btn btn-sm btn-info fw-medium text-nowrap py-0 px-2">
                        Adicionar
                    </button>
                </div>

                <div x-show="showNewDesc" x-cloak class="mt-2 ps-4">
                    <textarea rows="2"
                              x-model="newDescription"
                              class="form-control form-control-sm notion-notes-area"
                              placeholder="Descrição opcional (visível ao clicar no item)..."></textarea>
                </div>
            </div>
        </div>
    </div>

    <x-slot:footer>
        <div class="w-100 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <form action="{{ route('planning.tasks.destroy', $task) }}" method="POST"
                  data-confirm="Excluir esta tarefa permanentemente?">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash me-1"></i> Excluir Tarefa
                </button>
            </form>

            <div class="d-flex align-items-center gap-2">
                @if($task->status === 'completed')
                    <button type="button"
                            class="btn btn-sm btn-outline-info fw-medium"
                            onclick='openTaskSimulator(@json($task->id), @json($task->title), @json($task->profile_id), @json($task->description))'>
                        <i class="bi bi-calculator me-1"></i> Simular / Lançar Conta
                    </button>
                @endif

                <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </x-slot:footer>
</x-modal>

@once
<script>
    /**
     * Componente Alpine.js para gerenciar o checklist de subtarefas sem recarregar a página.
     */
    function taskSubtaskChecklist(config) {
        return {
            subtasks: config.subtasks || [],
            taskId: config.taskId,
            storeUrl: config.storeUrl,
            csrf: config.csrf,
            newTitle: '',
            newDescription: '',
            showNewDesc: false,
            savingNew: false,
            expandedId: null,
            editingId: null,
            editTitle: '',
            editDescription: '',
            savingEdit: false,

            get completedCount() {
                return this.subtasks.filter(s => s.is_completed).length;
            },

            syncBoardBadge() {
                const badge = document.getElementById('task-subtask-badge-' + this.taskId);
                if (!badge) return;

                const total = this.subtasks.length;
                const done = this.completedCount;

                if (total === 0) {
                    badge.classList.add('d-none');
                    return;
                }

                badge.classList.remove('d-none');
                badge.className = 'badge ' + (done === total ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary');
                badge.innerHTML = `<i class="bi bi-check2-square me-1"></i>${done}/${total}`;
            },

            toggleExpand(id) {
                if (this.editingId === id) return;
                this.expandedId = this.expandedId === id ? null : id;
            },

            startEdit(sub) {
                this.editingId = sub.id;
                this.expandedId = sub.id;
                this.editTitle = sub.title;
                this.editDescription = sub.description || '';
            },

            cancelEdit() {
                this.editingId = null;
            },

            async addSubtask() {
                const title = this.newTitle.trim();
                if (!title || this.savingNew) return;
                this.savingNew = true;

                try {
                    const res = await fetch(this.storeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                        body: JSON.stringify({
                            title: title,
                            description: this.newDescription.trim() || null,
                        }),
                    });

                    if (res.ok) {
                        const data = await res.json();
                        this.subtasks.push(data.subtask);
                        this.newTitle = '';
                        this.newDescription = '';
                        this.showNewDesc = false;
                        this.syncBoardBadge();
                    }
                } finally {
                    this.savingNew = false;
                }
            },

            async toggleSubtask(sub) {
                const prev = sub.is_completed;
                sub.is_completed = !prev;
                this.syncBoardBadge();

                try {
                    const res = await fetch(sub.toggle_url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                    });

                    if (!res.ok) {
                        sub.is_completed = prev;
                        this.syncBoardBadge();
                    }
                } catch (e) {
                    sub.is_completed = prev;
                    this.syncBoardBadge();
                }
            },

            async saveEdit(sub) {
                const title = this.editTitle.trim();
                if (!title || this.savingEdit) return;
                this.savingEdit = true;

                try {
                    const res = await fetch(sub.update_url, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                        body: JSON.stringify({
                            title: title,
                            description: this.editDescription.trim() || null,
                        }),
                    });

                    if (res.ok) {
                        const data = await res.json();
                        Object.assign(sub, data.subtask);
                        this.editingId = null;
                    }
                } finally {
                    this.savingEdit = false;
                }
            },

            async deleteSubtask(sub) {
                if (!await window.confirmAction('Remover este item do checklist?', { label: 'Remover' })) return;

                try {
                    const res = await fetch(sub.destroy_url, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                        },
                    });

                    if (res.ok) {
                        this.subtasks = this.subtasks.filter(s => s.id !== sub.id);
                        if (this.editingId === sub.id) this.editingId = null;
                        if (this.expandedId === sub.id) this.expandedId = null;
                        this.syncBoardBadge();
                    }
                } catch (e) {
                    console.error(e);
                }
            }
        };
    }

    /**
     * Fecha o modal de detalhes da tarefa, pré-preenche o Simulador com os dados
     * da tarefa concluída e abre o modal do Simulador.
     */
    function openTaskSimulator(taskId, title, profileId, notes) {
        const detailModalEl = document.getElementById('taskDetailModal-' + taskId);
        if (detailModalEl) {
            const detailInstance = bootstrap.Modal.getInstance(detailModalEl);
            if (detailInstance) {
                detailInstance.hide();
            }
        }

        window.dispatchEvent(new CustomEvent('open-simulator-with', {
            detail: {
                title: title || '',
                profileId: profileId || '',
                notes: notes || '',
            }
        }));

        const simModalEl = document.getElementById('planningSimulatorModal');
        if (simModalEl) {
            bootstrap.Modal.getOrCreateInstance(simModalEl).show();
        }
    }
</script>
@endonce