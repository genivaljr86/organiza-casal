<x-modal id="editBoardModal" title="Editar Quadro">
    <x-slot:header>
        <span class="small text-secondary d-flex align-items-center gap-2">
            <i class="bi {{ $activeBoard->icon }}" style="color: {{ $activeBoard->color }};"></i>
            <span>Planejamento / <strong class="text-light fw-medium">Editar Quadro</strong></span>
        </span>
    </x-slot:header>

    <form id="editBoardForm" action="{{ route('planning.boards.update', $activeBoard) }}" method="POST">
        @csrf
        @method('PUT')

        <!-- Título grande estilo página do Notion -->
        <div class="mb-3">
            <input type="text"
                   name="title"
                   class="form-control notion-title-input"
                   value="{{ $activeBoard->title }}"
                   placeholder="Nome do quadro..."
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
                            <option value="{{ $iconClass }}" {{ $activeBoard->icon === $iconClass ? 'selected' : '' }}>{{ $iconLabel }}</option>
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
                           value="{{ $activeBoard->color }}">
                </div>
            </div>
        </div>

        <!-- Descrição / Objetivo -->
        <div>
            <div class="small text-secondary mb-2 d-flex align-items-center gap-1">
                <i class="bi bi-text-left"></i>
                <span>Descrição / Objetivo (opcional)</span>
            </div>
            <input type="text"
                   name="description"
                   class="form-control notion-notes-area"
                   value="{{ $activeBoard->description }}"
                   placeholder="Objetivo ou resumo deste quadro...">
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" form="editBoardForm" class="btn btn-sm btn-primary px-3 fw-medium">Salvar Quadro</button>
    </x-slot:footer>
</x-modal>