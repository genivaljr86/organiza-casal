<x-modal id="taskDetailModal-{{ $task->id }}" size="modal-lg" :scrollable="true">
    <x-slot:header>
        <div class="d-flex align-items-center gap-2">
            <span class="badge rounded-pill" style="background-color: {{ $task->owner_color }}; color: #fff;">
                {{ $task->owner_name }}
            </span>
            <h5 class="modal-title text-white mb-0">{{ $task->title }}</h5>
        </div>
    </x-slot:header>

    <!-- Formulário de Edição dos Dados Principais da Tarefa -->
    <form action="{{ route('planning.tasks.update', $task) }}" method="POST" class="mb-4 pb-4 border-bottom border-secondary">
        @csrf
        @method('PUT')

        <div class="mb-3">
            <label class="form-label small text-secondary">Título da Tarefa</label>
            <input type="text" name="title" class="form-control" value="{{ $task->title }}" required>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-md-4">
                <label class="form-label small text-secondary">Coluna / Status</label>
                <select name="status" class="form-select">
                    <option value="not_started" {{ $task->status === 'not_started' ? 'selected' : '' }}>Não Iniciado</option>
                    <option value="in_progress" {{ $task->status === 'in_progress' ? 'selected' : '' }}>Em Andamento</option>
                    <option value="completed" {{ $task->status === 'completed' ? 'selected' : '' }}>Concluído</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small text-secondary">Responsável</label>
                <select name="profile_id" class="form-select">
                    <option value="" {{ is_null($task->profile_id) ? 'selected' : '' }}>Compartilhada (Casa)</option>
                    <?php foreach ($profiles as $p): ?>
                        <option value="{{ $p->id }}" {{ $task->profile_id == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small text-secondary">Data Estimada</label>
                <input type="date" name="due_date" class="form-control" value="{{ $task->due_date?->format('Y-m-d') }}">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label small text-secondary">Descrição Geral</label>
            <textarea name="description" rows="2" class="form-control" placeholder="Anotações gerais, medidas, contatos ou links...">{{ $task->description }}</textarea>
        </div>

        <button type="submit" class="btn btn-sm btn-primary fw-medium">
            <i class="bi bi-check2 me-1"></i> Salvar Alterações
        </button>
    </form>

    <!-- Checklist de Subtarefas -->
    <div>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="text-white fw-semibold mb-0">
                <i class="bi bi-check2-square text-info me-2"></i>Checklist de Subtarefas
                <span class="text-secondary fw-normal small ms-1">
                    ({{ $task->subtasks->where('is_completed', true)->count() }}/{{ $task->subtasks->count() }})
                </span>
            </h6>
        </div>

        <?php if ($task->subtasks->isNotEmpty()): ?>
            <div class="d-flex flex-column gap-2 mb-3">
                <?php foreach ($task->subtasks as $subtask): ?>
                    <div class="p-2 rounded-3 border border-secondary bg-black bg-opacity-25"
                         x-data="{ expanded: false, editing: false }">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2 flex-grow-1">
                                <form action="{{ route('planning.subtasks.toggle', $subtask) }}" method="POST" class="m-0">
                                    @csrf
                                    <input type="checkbox"
                                           class="form-check-input mt-0"
                                           onchange="this.form.submit()"
                                           {{ $subtask->is_completed ? 'checked' : '' }}>
                                </form>

                                <button type="button"
                                        x-on:click="expanded = !expanded"
                                        class="btn btn-link p-0 text-start text-decoration-none flex-grow-1 {{ $subtask->is_completed ? 'text-secondary text-decoration-line-through' : 'text-white fw-medium' }}">
                                    <span>{{ $subtask->title }}</span>
                                    <?php if ($subtask->description): ?>
                                        <i class="bi bi-text-paragraph text-info ms-1 small" title="Possui descrição detalhada"></i>
                                    <?php endif; ?>
                                </button>
                            </div>

                            <div class="d-flex align-items-center gap-1 text-nowrap">
                                <button type="button"
                                        x-on:click="expanded = !expanded"
                                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                                        title="Ver ou ocultar descrição">
                                    <i class="bi" x-bind:class="expanded ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </button>

                                <button type="button"
                                        x-on:click="editing = !editing; expanded = true"
                                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                                        title="Editar subtarefa">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <form action="{{ route('planning.subtasks.destroy', $subtask) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('Remover este item do checklist?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Excluir subtarefa">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div x-show="expanded" x-transition.opacity.duration.150ms x-cloak class="mt-2 pt-2 border-top border-secondary">
                            <div x-show="!editing">
                                <?php if ($subtask->description): ?>
                                    <p class="small text-light mb-0" style="white-space: pre-line;">{{ $subtask->description }}</p>
                                <?php else: ?>
                                    <p class="small text-secondary fst-italic mb-0">
                                        Nenhuma descrição adicionada. Clique no lápis para detalhar.
                                    </p>
                                <?php endif; ?>
                            </div>

                            <form x-show="editing" action="{{ route('planning.subtasks.update', $subtask) }}" method="POST" class="mt-1">
                                @csrf
                                @method('PUT')
                                <div class="mb-2">
                                    <input type="text" name="title" class="form-control form-control-sm" value="{{ $subtask->title }}" required>
                                </div>
                                <div class="mb-2">
                                    <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Detalhes, medidas, links ou observações...">{{ $subtask->description }}</textarea>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-info fw-medium">Salvar Item</button>
                                    <button type="button" x-on:click="editing = false" class="btn btn-sm btn-outline-secondary">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form action="{{ route('planning.subtasks.store', $task) }}" method="POST"
              class="p-3 rounded-3 border border-secondary bg-black bg-opacity-25"
              x-data="{ showDesc: false }">
            @csrf
            <div class="d-flex gap-2 mb-2">
                <input type="text" name="title" class="form-control form-control-sm" placeholder="+ Adicionar item ao checklist..." required>
                <button type="button"
                        x-on:click="showDesc = !showDesc"
                        class="btn btn-sm btn-outline-secondary text-nowrap"
                        title="Adicionar descrição detalhada">
                    <i class="bi bi-text-paragraph"></i> Detalhes
                </button>
                <button type="submit" class="btn btn-sm btn-info fw-medium text-nowrap">Adicionar</button>
            </div>
            <div x-show="showDesc" x-transition x-cloak>
                <textarea name="description" rows="2" class="form-control form-control-sm" placeholder="Descrição opcional (visível ao clicar no item)..."></textarea>
            </div>
        </form>
    </div>

    <x-slot:footer>
        <div class="w-100 d-flex justify-content-between align-items-center">
            <form action="{{ route('planning.tasks.destroy', $task) }}" method="POST"
                  onsubmit="return confirm('Excluir esta tarefa permanentemente?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash me-1"></i> Excluir Tarefa
                </button>
            </form>
            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Fechar</button>
        </div>
    </x-slot:footer>
</x-modal>