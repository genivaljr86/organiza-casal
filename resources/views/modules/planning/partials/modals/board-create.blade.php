<x-modal id="newBoardModal" title="Novo Quadro">
    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi bi-kanban text-primary"></i>
            <span>Planejamento / <strong class="text-light fw-medium">Novo Quadro</strong></span>
        </span>
    </x-slot:header>

    <form id="newBoardForm" action="{{ route('planning.boards.store') }}" method="POST">
        @csrf

        <!-- Título grande estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input"
                   placeholder="Sem título (ex: Cozinha, Lavanderia, Viagem...)"
                   autofocus
                   required>
        </div>

        <!-- Lista de Propriedades Estilo Notion -->
        <div class="d-flex flex-column gap-1 pb-3 mb-3 border-bottom border-secondary-subtle">
            <!-- Ícone -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-stars"></i>
                    <span>Ícone</span>
                </div>
                <div class="notion-prop-value">
                    <select name="icon" class="form-select form-select-sm notion-control">
                        @foreach($boardIcons as $iconClass => $iconLabel)
                            <option value="{{ $iconClass }}">{{ $iconLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Cor -->
            <div class="notion-prop-row">
                <div class="notion-prop-label">
                    <i class="bi bi-palette"></i>
                    <span>Cor</span>
                </div>
                <div class="notion-prop-value px-1">
                    <input type="color"
                           name="color"
                           class="form-control form-control-color bg-transparent border-0 p-0"
                           style="width: 40px; height: 28px; cursor: pointer;"
                           value="#0d6efd">
                </div>
            </div>
        </div>

        <!-- Descrição curta -->
        <div>
            <div class="small text-secondary mb-2 d-flex align-items-center gap-1">
                <i class="bi bi-text-left"></i>
                <span>Descrição curta (opcional)</span>
            </div>
            <input type="text"
                   name="description"
                   class="form-control notion-notes-area"
                   placeholder="Ex: Melhorias e compras para a cozinha">
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="newBoardForm" class="btn btn-sm btn-primary px-3 fw-medium">Criar Quadro</button>
    </x-slot:footer>
</x-modal>