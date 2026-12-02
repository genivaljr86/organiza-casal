{{--
    Componente padrão de cabeçalho para todas as páginas principais do OrganizaCasal.
    Exibe título, descrição opcional à esquerda e um slot flexível à direita
    (usado para filtros de escopo do casal ou ações principais da tela).
--}}
@props([
    'title',
    'description' => null,
])

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h2 class="h4 mb-1 fw-semibold text-white">{{ $title }}</h2>
        @if($description)
            <p class="text-secondary small mb-0">{{ $description }}</p>
        @endif
    </div>

    @if($slot->isNotEmpty())
        <div class="d-flex flex-wrap align-items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>