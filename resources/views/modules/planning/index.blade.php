@extends('layouts.app')

@section('title', ($activeBoard ? $activeBoard->title . ' - ' : '') . 'Planejamento - OrganizaCasal')

@section('content')
<style>
    .kanban-col-not_started {
        background-color: rgba(255, 255, 255, 0.03);
        border: 1px solid rgba(255, 255, 255, 0.08);
    }
    .kanban-col-in_progress {
        background-color: rgba(13, 110, 253, 0.07);
        border: 1px solid rgba(13, 110, 253, 0.22);
    }
    .kanban-col-completed {
        background-color: rgba(25, 135, 84, 0.07);
        border: 1px solid rgba(25, 135, 84, 0.22);
    }
    .kanban-card {
        background-color: #181a1f;
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 0.65rem;
        cursor: pointer;
        transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .kanban-card:hover {
        transform: translateY(-2px);
        border-color: rgba(255, 255, 255, 0.28);
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
    }
    .kanban-drop-active {
        outline: 2px dashed rgba(255, 255, 255, 0.35);
        outline-offset: -4px;
    }
    .board-nav-item {
        border-radius: 0.5rem;
        transition: background-color 0.15s ease, color 0.15s ease;
    }
    .board-nav-item:hover {
        background-color: rgba(255, 255, 255, 0.07);
    }
    .board-nav-item.active {
        background-color: rgba(255, 255, 255, 0.12);
        color: #fff !important;
        font-weight: 600;
    }
</style>

@php
    $boardIcons = [
        'bi-kanban' => 'Quadro Kanban',
        'bi-house-heart' => 'Casa / Reforma',
        'bi-cup-hot' => 'Cozinha',
        'bi-droplet' => 'Lavanderia',
        'bi-airplane' => 'Viagem',
        'bi-balloon-heart' => 'Festa / Evento',
        'bi-tools' => 'Serviços / Manutenção',
        'bi-bag-heart' => 'Compras / Enxoval',
    ];

    $columnKeys = ['not_started', 'in_progress', 'completed'];

    $columns = [
        'not_started' => [
            'label' => 'Não Iniciado',
            'badgeClass' => 'bg-secondary-subtle text-light border border-secondary',
            'dotColor' => '#adb5bd',
            'btnClass' => 'btn-outline-secondary text-light',
        ],
        'in_progress' => [
            'label' => 'Em Andamento',
            'badgeClass' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'dotColor' => '#0d6efd',
            'btnClass' => 'btn-outline-primary',
        ],
        'completed' => [
            'label' => 'Concluído',
            'badgeClass' => 'bg-success-subtle text-success border border-success-subtle',
            'dotColor' => '#198754',
            'btnClass' => 'btn-outline-success',
        ],
    ];
@endphp

<div class="row g-4">
    <!-- SIDEBAR DE QUADROS (Desktop estilo Gemini) -->
    <aside class="col-lg-3 col-xl-2 d-none d-lg-block">
        <div class="card-dark p-3 sticky-top" style="top: 1.25rem;">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="text-secondary small text-uppercase fw-semibold">Meus Quadros</span>
                <button type="button"
                        class="btn btn-sm btn-primary py-0 px-2"
                        data-bs-toggle="modal"
                        data-bs-target="#newBoardModal"
                        title="Criar novo quadro Kanban">
                    <i class="bi bi-plus-lg"></i>
                </button>
            </div>

            <?php if ($boards->isEmpty()): ?>
                <p class="small text-secondary mb-3">
                    {{ $showArchived ? 'Nenhum quadro arquivado.' : 'Nenhum quadro ativo ainda.' }}
                </p>
            <?php else: ?>
                <nav class="d-flex flex-column gap-1 mb-3">
                    <?php foreach ($boards as $item): ?>
                        <a href="{{ route('planning.index', ['board' => $item->id, 'scope' => $scope, 'archived' => $showArchived ? 1 : null]) }}"
                           class="board-nav-item d-flex justify-content-between align-items-center px-2 py-2 text-decoration-none {{ $activeBoard && $activeBoard->id === $item->id ? 'active text-white' : 'text-secondary' }}">
                            <span class="d-flex align-items-center gap-2 text-truncate">
                                <i class="bi {{ $item->icon }}" style="color: {{ $item->color }};"></i>
                                <span class="text-truncate small">{{ $item->title }}</span>
                            </span>
                            <span class="badge bg-dark border border-secondary text-secondary ms-1" style="font-size: 0.7rem;">
                                {{ $item->completed_tasks_count }}/{{ $item->total_tasks_count }}
                            </span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <div class="pt-2 border-top border-secondary d-flex flex-column gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-light w-100 text-start"
                        data-bs-toggle="modal"
                        data-bs-target="#newBoardModal">
                    <i class="bi bi-plus-circle me-1"></i> Novo Quadro
                </button>

                <?php if ($showArchived): ?>
                    <a href="{{ route('planning.index', ['scope' => $scope]) }}"
                       class="btn btn-sm btn-link text-secondary text-decoration-none text-start px-1">
                        <i class="bi bi-arrow-left me-1"></i> Voltar aos ativos
                    </a>
                <?php elseif ($archivedCount > 0): ?>
                    <a href="{{ route('planning.index', ['archived' => 1, 'scope' => $scope]) }}"
                       class="btn btn-sm btn-link text-secondary text-decoration-none text-start px-1">
                        <i class="bi bi-archive me-1"></i> Arquivados ({{ $archivedCount }})
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </aside>

    <!-- ÁREA PRINCIPAL DO QUADRO KANBAN -->
    <section class="col-12 col-lg-9 col-xl-10">
        <?php if (!$activeBoard): ?>
            <x-page-header
                title="Planejamento de Tarefas"
                description="Organize reformas, compras, viagens e projetos do casal em quadros Kanban." />

            <div class="card-dark p-5 text-center">
                <i class="bi bi-kanban fs-1 text-primary d-block mb-3"></i>
                <h5 class="text-white fw-semibold mb-2">Crie seu primeiro quadro de planejamento</h5>
                <p class="text-secondary small mx-auto mb-4" style="max-width: 460px;">
                    Separe seus projetos por tema — como <strong>Cozinha</strong>, <strong>Lavanderia</strong>, <strong>Viagem</strong> ou <strong>Festa</strong> — e acompanhe cada etapa com checklists detalhados.
                </p>
                <button type="button" class="btn btn-primary fw-medium" data-bs-toggle="modal" data-bs-target="#newBoardModal">
                    <i class="bi bi-plus-lg me-1"></i> Criar Primeiro Quadro
                </button>
            </div>
        <?php else: ?>
            @php
                $headerDescription = $activeBoard->description ?: 'Acompanhe o progresso das etapas e checklists deste quadro.';
                $archiveIcon = $activeBoard->is_archived ? 'bi-arrow-counterclockwise' : 'bi-archive';
                $archiveLabel = $activeBoard->is_archived ? 'Desarquivar Quadro' : 'Arquivar Quadro';
            @endphp

            <x-page-header :title="$activeBoard->title" :description="$headerDescription">
                <button type="button"
                        class="btn btn-sm btn-outline-secondary d-lg-none"
                        data-bs-toggle="offcanvas"
                        data-bs-target="#mobileBoardsOffcanvas">
                    <i class="bi bi-layout-sidebar me-1"></i> Quadros ({{ $boards->count() }})
                </button>

                <div class="btn-group" role="group" aria-label="Filtro de responsável">
                    <a href="{{ route('planning.index', ['board' => $activeBoard->id, 'scope' => 'all', 'archived' => $showArchived ? 1 : null]) }}"
                       class="btn btn-sm {{ $scope === 'all' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
                        Todos
                    </a>
                    <a href="{{ route('planning.index', ['board' => $activeBoard->id, 'scope' => 'mine_and_house', 'archived' => $showArchived ? 1 : null]) }}"
                       class="btn btn-sm {{ $scope === 'mine_and_house' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
                        Minhas + Casa
                    </a>
                    <a href="{{ route('planning.index', ['board' => $activeBoard->id, 'scope' => 'only_mine', 'archived' => $showArchived ? 1 : null]) }}"
                       class="btn btn-sm {{ $scope === 'only_mine' ? 'btn-light fw-semibold' : 'btn-outline-secondary' }}">
                        Só Minhas ({{ $activeProfile->name }})
                    </a>
                </div>

                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="dropdown" title="Opções do quadro">
                        <i class="bi bi-three-dots-vertical"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end border-secondary">
                        <li>
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editBoardModal">
                                <i class="bi bi-pencil me-2"></i>Editar Quadro
                            </button>
                        </li>
                        <li>
                            <form action="{{ route('planning.boards.archive', $activeBoard) }}" method="POST">
                                @csrf
                                <button type="submit" class="dropdown-item">
                                    <i class="bi {{ $archiveIcon }} me-2"></i>{{ $archiveLabel }}
                                </button>
                            </form>
                        </li>
                        <li><hr class="dropdown-divider border-secondary"></li>
                        <li>
                            <form action="{{ route('planning.boards.destroy', $activeBoard) }}" method="POST"
                                  onsubmit="return confirm('Excluir este quadro apagará todas as tarefas e subtarefas dele. Confirma?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="bi bi-trash me-2"></i>Excluir Quadro
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </x-page-header>

            <!-- Barra de Progresso Geral do Quadro -->
            @php
                $totalBoardTasks = $groupedTasks['not_started']->count() + $groupedTasks['in_progress']->count() + $groupedTasks['completed']->count();
                $completedBoardTasks = $groupedTasks['completed']->count();
                $boardPercent = $totalBoardTasks > 0 ? (int) round(($completedBoardTasks / $totalBoardTasks) * 100) : 0;
            @endphp
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="progress flex-grow-1 bg-dark border border-secondary" style="height: 8px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: {{ $boardPercent }}%;"></div>
                </div>
                <span class="small text-secondary text-nowrap">
                    <strong class="text-white">{{ $completedBoardTasks }}/{{ $totalBoardTasks }}</strong> concluídas ({{ $boardPercent }}%)
                </span>
            </div>

            <!-- QUADRO KANBAN DE 3 COLUNAS -->
            <div class="row g-3" x-data="kanbanBoard('{{ csrf_token() }}')">
                <?php foreach ($columns as $statusKey => $col): ?>
                    @php
                        $columnTasks = $groupedTasks[$statusKey];
                    @endphp
                    <div class="col-12 col-md-4">
                        <div class="rounded-3 p-3 h-100 d-flex flex-column kanban-col-{{ $statusKey }}"
                             x-bind:class="{ 'kanban-drop-active': dragOverStatus === '{{ $statusKey }}' }"
                             x-on:dragover.prevent="dragOverStatus = '{{ $statusKey }}'"
                             x-on:dragleave="if (dragOverStatus === '{{ $statusKey }}') dragOverStatus = null"
                             x-on:drop.prevent="handleDrop($event, '{{ $statusKey }}')">

                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="badge rounded-pill px-3 py-1 d-inline-flex align-items-center gap-2 {{ $col['badgeClass'] }}">
                                    <span class="rounded-circle d-inline-block" style="width: 8px; height: 8px; background-color: {{ $col['dotColor'] }};"></span>
                                    <span class="fw-semibold">{{ $col['label'] }}</span>
                                </span>
                                <span class="small text-secondary fw-semibold">{{ $columnTasks->count() }}</span>
                            </div>

                            <div class="d-flex flex-column gap-2 flex-grow-1 mb-3" data-column="{{ $statusKey }}">
                                <?php foreach ($columnTasks as $task): ?>
                                    @php
                                        $subTotal = $task->subtasks->count();
                                        $subDone = $task->subtasks->where('is_completed', true)->count();
                                    @endphp
                                    <div class="kanban-card p-3"
                                         draggable="true"
                                         data-task-id="{{ $task->id }}"
                                         x-on:dragstart="handleDragStart($event, {{ $task->id }})"
                                         x-on:dragend="draggedTaskId = null; dragOverStatus = null"
                                         data-bs-toggle="modal"
                                         data-bs-target="#taskDetailModal-{{ $task->id }}">

                                        <div class="fw-medium text-white mb-2 {{ $statusKey === 'completed' ? 'text-decoration-line-through opacity-75' : '' }}">
                                            {{ $task->title }}
                                        </div>

                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="badge rounded-pill" style="background-color: {{ $task->owner_color }}; color: #fff; font-size: 0.7rem;">
                                                    {{ $task->owner_name }}
                                                </span>

                                                <?php if ($task->due_date): ?>
                                                    <span class="{{ $task->is_overdue ? 'text-danger fw-semibold' : 'text-secondary' }}" style="font-size: 0.75rem;">
                                                        <i class="bi bi-calendar-event me-1"></i>{{ $task->due_date->format('d/m/Y') }}
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <?php if ($subTotal > 0): ?>
                                                <span class="badge {{ $subDone === $subTotal ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}"
                                                      style="font-size: 0.72rem;">
                                                    <i class="bi bi-check2-square me-1"></i>{{ $subDone }}/{{ $subTotal }}
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <button type="button"
                                    class="btn btn-sm {{ $col['btnClass'] }} w-100 text-start"
                                    data-bs-toggle="modal"
                                    data-bs-target="#newTaskModal"
                                    x-on:click="$dispatch('set-task-status', '{{ $statusKey }}')">
                                <i class="bi bi-plus-lg me-1"></i> Nova tarefa
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- MODAIS DE DETALHES DA TAREFA (Com Subtarefas Expansíveis) -->
            <?php foreach ($columnKeys as $colKey): ?>
                <?php foreach ($groupedTasks[$colKey] as $task): ?>
                    <div class="modal fade" id="taskDetailModal-{{ $task->id }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                            <div class="modal-content bg-dark border-secondary">
                                <div class="modal-header border-secondary">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge rounded-pill" style="background-color: {{ $task->owner_color }}; color: #fff;">
                                            {{ $task->owner_name }}
                                        </span>
                                        <h5 class="modal-title text-white mb-0">{{ $task->title }}</h5>
                                    </div>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>

                                <div class="modal-body">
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

                                    <!-- CHECKLIST DE SUBTAREFAS (Descrição visível ao clicar) -->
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
                                </div>

                                <div class="modal-footer border-secondary justify-content-between">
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
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <!-- Modal: Nova Tarefa -->
            <div class="modal fade" id="newTaskModal" tabindex="-1" aria-hidden="true"
                 x-data="{ defaultStatus: 'not_started' }"
                 x-on:set-task-status.window="defaultStatus = $event.detail">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content bg-dark border-secondary">
                        <form action="{{ route('planning.tasks.store', $activeBoard) }}" method="POST">
                            @csrf
                            <div class="modal-header border-secondary">
                                <h5 class="modal-title">Nova Tarefa em "{{ $activeBoard->title }}"</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Título da Tarefa</label>
                                    <input type="text" name="title" class="form-control" placeholder="Ex: Envelopamento, Mesa Retrátil, Reservar Hotel..." required>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Coluna Inicial</label>
                                        <select name="status" class="form-select" x-model="defaultStatus">
                                            <option value="not_started">Não Iniciado</option>
                                            <option value="in_progress">Em Andamento</option>
                                            <option value="completed">Concluído</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Responsável</label>
                                        <select name="profile_id" class="form-select">
                                            <option value="">Compartilhada (Casa)</option>
                                            <?php foreach ($profiles as $p): ?>
                                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Data Estimada</label>
                                        <input type="date" name="due_date" class="form-control">
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label">Descrição (Opcional)</label>
                                    <textarea name="description" rows="3" class="form-control" placeholder="Detalhes, orçamento estimado, links ou observações..."></textarea>
                                </div>
                            </div>
                            <div class="modal-footer border-secondary">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Criar Tarefa</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Modal: Editar Quadro Ativo -->
            <div class="modal fade" id="editBoardModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content bg-dark border-secondary">
                        <form action="{{ route('planning.boards.update', $activeBoard) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-header border-secondary">
                                <h5 class="modal-title">Editar Quadro</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Nome do Quadro</label>
                                    <input type="text" name="title" class="form-control" value="{{ $activeBoard->title }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Descrição / Objetivo (Opcional)</label>
                                    <input type="text" name="description" class="form-control" value="{{ $activeBoard->description }}">
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <label class="form-label">Ícone</label>
                                        <select name="icon" class="form-select">
                                            <?php foreach ($boardIcons as $iconClass => $iconLabel): ?>
                                                <option value="{{ $iconClass }}" {{ $activeBoard->icon === $iconClass ? 'selected' : '' }}>{{ $iconLabel }}</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Cor</label>
                                        <input type="color" name="color" class="form-control form-control-color w-100" value="{{ $activeBoard->color }}">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer border-secondary">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Salvar Quadro</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- MODAL: CRIAR NOVO QUADRO KANBAN -->
<div class="modal fade" id="newBoardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary">
            <form action="{{ route('planning.boards.store') }}" method="POST">
                @csrf
                <div class="modal-header border-secondary">
                    <h5 class="modal-title">Criar Novo Quadro</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nome do Quadro</label>
                        <input type="text" name="title" class="form-control" placeholder="Ex: Cozinha, Lavanderia, Viagem..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descrição Curta (Opcional)</label>
                        <input type="text" name="description" class="form-control" placeholder="Ex: Melhorias e compras para a cozinha">
                    </div>
                    <div class="row g-2">
                        <div class="col-md-8">
                            <label class="form-label">Ícone</label>
                            <select name="icon" class="form-select">
                                <?php foreach ($boardIcons as $iconClass => $iconLabel): ?>
                                    <option value="{{ $iconClass }}">{{ $iconLabel }}</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cor</label>
                            <input type="color" name="color" class="form-control form-control-color w-100" value="#0d6efd">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-secondary">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Criar Quadro</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- OFFCANVAS MOBILE: LISTA DE QUADROS -->
<div class="offcanvas offcanvas-start bg-dark text-white border-secondary" tabindex="-1" id="mobileBoardsOffcanvas">
    <div class="offcanvas-header border-bottom border-secondary">
        <h5 class="offcanvas-title">Meus Quadros</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column justify-content-between">
        <nav class="d-flex flex-column gap-1">
            <?php foreach ($boards as $item): ?>
                <a href="{{ route('planning.index', ['board' => $item->id, 'scope' => $scope, 'archived' => $showArchived ? 1 : null]) }}"
                   class="board-nav-item d-flex justify-content-between align-items-center px-3 py-2 text-decoration-none {{ $activeBoard && $activeBoard->id === $item->id ? 'active text-white' : 'text-secondary' }}">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi {{ $item->icon }}" style="color: {{ $item->color }};"></i>
                        <span>{{ $item->title }}</span>
                    </span>
                    <span class="badge bg-black border border-secondary text-secondary">
                        {{ $item->completed_tasks_count }}/{{ $item->total_tasks_count }}
                    </span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="pt-3 border-top border-secondary">
            <button type="button" class="btn btn-primary w-100" data-bs-dismiss="offcanvas" data-bs-toggle="modal" data-bs-target="#newBoardModal">
                <i class="bi bi-plus-lg me-1"></i> Novo Quadro
            </button>
        </div>
    </div>
</div>

<script>
    function kanbanBoard(csrfToken) {
        return {
            draggedTaskId: null,
            dragOverStatus: null,

            handleDragStart(event, taskId) {
                this.draggedTaskId = taskId;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', taskId);
            },

            async handleDrop(event, targetStatus) {
                const taskId = this.draggedTaskId || event.dataTransfer.getData('text/plain');
                this.dragOverStatus = null;
                if (!taskId) return;

                try {
                    const response = await fetch(`/planejamento/tarefas/${taskId}/mover`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ status: targetStatus }),
                    });

                    if (response.ok) {
                        window.location.reload();
                    }
                } catch (error) {
                    console.error('Erro ao mover tarefa:', error);
                }
            },
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        <?php if (session('open_task_id')): ?>
            const taskModalEl = document.getElementById('taskDetailModal-{{ session('open_task_id') }}');
            if (taskModalEl) {
                new bootstrap.Modal(taskModalEl).show();
            }
        <?php endif; ?>
    });
</script>
@endsection