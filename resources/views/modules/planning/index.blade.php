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
    .kanban-card.is-dragging {
        opacity: 0.45;
        transform: scale(0.98);
        border-style: dashed;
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
                                  data-confirm="Excluir este quadro apagará todas as tarefas e subtarefas dele. Confirma?">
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
                             x-on:dragover.prevent="handleDragOver($event, '{{ $statusKey }}')"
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
                                         x-on:dragend="handleDragEnd($event)"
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
                                                <span id="task-subtask-badge-{{ $task->id }}"
                                                    class="badge {{ $subDone === $subTotal ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} {{ $subTotal === 0 ? 'd-none' : '' }}"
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

            <!-- MODAIS DO QUADRO ATIVO -->
            <?php foreach ($columnKeys as $colKey): ?>
                <?php foreach ($groupedTasks[$colKey] as $task): ?>
                    @include('modules.planning.partials.modals.task-detail', ['task' => $task, 'profiles' => $profiles])
                <?php endforeach; ?>
            <?php endforeach; ?>

            @include('modules.planning.partials.modals.task-create', ['activeBoard' => $activeBoard, 'profiles' => $profiles])
            @include('modules.planning.partials.modals.board-edit', ['activeBoard' => $activeBoard, 'boardIcons' => $boardIcons])
            @include('modules.planning.partials.modals.simulator', [
                'projections' => $projections,
                'profiles' => $profiles,
                'categories' => $categories,
                'activeProfile' => $activeProfile,
            ])
        <?php endif; ?>
    </section>
</div>

<!-- MODAL: CRIAR NOVO QUADRO KANBAN -->
@include('modules.planning.partials.modals.board-create', ['boardIcons' => $boardIcons])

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
            draggedEl: null,
            dragOverStatus: null,
            originalColumn: null,
            originalNextSibling: null,

            handleDragStart(event, taskId) {
                this.draggedTaskId = taskId;
                this.draggedEl = event.currentTarget;
                this.originalColumn = this.draggedEl.parentElement;
                this.originalNextSibling = this.draggedEl.nextElementSibling;

                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', taskId);

                // Atraso de 0ms para o navegador capturar o ghost image opaco antes de esmaecer o card
                requestAnimationFrame(() => {
                    this.draggedEl?.classList.add('is-dragging');
                });
            },

            handleDragOver(event, targetStatus) {
                this.dragOverStatus = targetStatus;
                if (!this.draggedEl) return;

                const columnContainer = event.currentTarget.querySelector(`[data-column="${targetStatus}"]`);
                if (!columnContainer) return;

                const afterElement = this.getDragAfterElement(columnContainer, event.clientY);

                if (afterElement == null) {
                    columnContainer.appendChild(this.draggedEl);
                } else if (afterElement !== this.draggedEl) {
                    columnContainer.insertBefore(this.draggedEl, afterElement);
                }
            },

            getDragAfterElement(container, mouseY) {
                const siblings = [...container.querySelectorAll('.kanban-card:not(.is-dragging)')];

                return siblings.reduce((closest, child) => {
                    const box = child.getBoundingClientRect();
                    const offset = mouseY - box.top - box.height / 2;

                    if (offset < 0 && offset > closest.offset) {
                        return { offset: offset, element: child };
                    }
                    return closest;
                }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
            },

            async handleDrop(event, targetStatus) {
                const taskId = Number(this.draggedTaskId || event.dataTransfer.getData('text/plain'));
                const movedBetweenColumns = this.originalColumn?.dataset.column !== targetStatus;
                this.dragOverStatus = null;

                if (!taskId) return;

                const columnContainer = event.currentTarget.querySelector(`[data-column="${targetStatus}"]`);
                const taskIds = Array.from(columnContainer.querySelectorAll('.kanban-card[data-task-id]'))
                    .map(el => Number(el.dataset.taskId));

                try {
                    const response = await fetch('{{ route('planning.tasks.reorder') }}', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            board_id: {{ $activeBoard?->id ?? 'null' }},
                            task_id: taskId,
                            status: targetStatus,
                            task_ids: taskIds,
                        }),
                    });

                    if (response.ok && movedBetweenColumns) {
                        // Recarrega apenas se mudou de coluna para atualizar contadores e barra de progresso
                        window.location.reload();
                    }
                } catch (error) {
                    console.error('Erro ao reordenar tarefa:', error);
                } finally {
                    this.cleanupDrag();
                }
            },

            handleDragEnd() {
                // Se o usuário soltou fora de uma coluna válida (ESC ou fora do quadro), restaura posição original
                if (this.draggedEl && this.dragOverStatus !== null && this.originalColumn) {
                    this.originalColumn.insertBefore(this.draggedEl, this.originalNextSibling);
                }
                this.cleanupDrag();
            },

            cleanupDrag() {
                this.draggedEl?.classList.remove('is-dragging');
                this.draggedTaskId = null;
                this.draggedEl = null;
                this.dragOverStatus = null;
                this.originalColumn = null;
                this.originalNextSibling = null;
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