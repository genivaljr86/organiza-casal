<x-modal id="editBoardModal" title="Editar Quadro">
    <form id="editBoardForm" action="{{ route('planning.boards.update', $activeBoard) }}" method="POST">
        @csrf
        @method('PUT')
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
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="editBoardForm" class="btn btn-primary">Salvar Quadro</button>
    </x-slot:footer>
</x-modal>