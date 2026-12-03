@props([
    'id',
    'title' => null,
    'size' => '',
    'scrollable' => false,
    'centered' => true,
])

@php
    $dialogClasses = collect([
        'modal-dialog',
        $centered ? 'modal-dialog-centered' : '',
        $size,
        $scrollable ? 'modal-dialog-scrollable' : '',
    ])->filter()->implode(' ');
@endphp

<div {{ $attributes->merge(['class' => 'modal fade', 'id' => $id, 'tabindex' => '-1', 'aria-hidden' => 'true']) }}>
    <div class="{{ $dialogClasses }}">
        <div class="modal-content bg-dark border-secondary">
            <div class="modal-header border-secondary">
                @isset($header)
                    {{ $header }}
                @else
                    <h5 class="modal-title text-white mb-0">{{ $title }}</h5>
                @endisset
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>

            <div class="modal-body">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="modal-footer border-secondary">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>