@php
    $modalTitle = 'Nova Tarefa em "' . $activeBoard->title . '"';
@endphp

<x-modal
    id="newTaskModal"
    :title="$modalTitle"
    x-data="{ defaultStatus: 'not_started' }"
    x-on:set-task-status.window="defaultStatus = $event.detail">

    <form id="newTaskForm" action="{{ route('planning.tasks.store', $activeBoard) }}" method="POST">
        @csrf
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
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newTaskForm" class="btn btn-primary">Criar Tarefa</button>
    </x-slot:footer>
</x-modal>