<x-modal
    id="newTaskModal"
    title="Nova Tarefa"
    x-data="{ defaultStatus: 'not_started' }"
    x-on:set-task-status.window="defaultStatus = $event.detail">

    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi {{ $activeBoard->icon }}" style="color: {{ $activeBoard->color }};"></i>
            <span>{{ $activeBoard->title }} / <strong class="text-light fw-medium">Nova Tarefa</strong></span>
        </span>
    </x-slot:header>

    <form id="newTaskForm" action="{{ route('planning.tasks.store', $activeBoard) }}" method="POST">
        @csrf

        <!-- Título grande estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input"
                   placeholder="Sem título (ex: Envelopamento, Mesa Retrátil...)"
                   autofocus
                   required>
        </div>

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Coluna Inicial -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-columns-gap"></i>
                    <span>Status</span>
                </div>
                <div class="notion-prop-value">
                    <select name="status" class="form-select form-select-sm notion-control" x-model="defaultStatus">
                        <option value="not_started">Não Iniciado</option>
                        <option value="in_progress">Em Andamento</option>
                        <option value="completed">Concluído</option>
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
                        <option value="">Compartilhada (Casa)</option>
                        @foreach($profiles as $p)
                            <option value="{{ $p->id }}">{{ $p->name }}</option>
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
                    <input type="date" name="due_date" class="form-control form-control-sm notion-control">
                </div>
            </div>
        </div>

        <!-- Corpo livre estilo página para descrição -->
        <div>
            <div class="small text-secondary mb-2 d-flex align-items-center gap-1">
                <i class="bi bi-text-left"></i>
                <span>Descrição (opcional)</span>
            </div>
            <textarea name="description"
                      rows="3"
                      class="form-control notion-notes-area"
                      placeholder="Detalhes, orçamento estimado, links ou observações..."></textarea>
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newTaskForm" class="btn btn-sm btn-primary px-3 fw-medium">Criar Tarefa</button>
    </x-slot:footer>
</x-modal>