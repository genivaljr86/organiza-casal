<x-modal id="newBoardModal" title="Criar Novo Quadro">
    <form id="newBoardForm" action="{{ route('planning.boards.store') }}" method="POST">
        @csrf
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
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newBoardForm" class="btn btn-primary">Criar Quadro</button>
    </x-slot:footer>
</x-modal>