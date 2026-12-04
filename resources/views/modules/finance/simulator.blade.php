@extends('layouts.app')

@section('title', 'Simulador de Impacto Futuro - OrganizaCasal')

@section('content')
    <x-page-header
        title="Simulador de Compras & Comprometimento"
        description="Teste o impacto de novas parcelas nas receitas e no saldo livre dos próximos 12 meses." />

    {{-- Componente Reutilizável do Simulador (Projeção + Formulário com Categorias) --}}
    <div class="card-dark p-4 mb-4">
        <x-installment-simulator
            :projections="$projections"
            :profiles="$profiles"
            :categories="$categories"
            :active-profile="$activeProfile"
            :in-modal="true" />
    </div>

    {{-- Lista de Cenários Salvos (Rascunhos) --}}
    <div class="card-dark p-4">
        <h6 class="fw-semibold text-white mb-3">
            <i class="bi bi-layers-half text-info me-2"></i>Cenários Salvos ({{ $savedSimulations->count() }})
        </h6>

        @if($savedSimulations->isEmpty())
            <p class="text-secondary small mb-0">
                Nenhum cenário salvo ainda. Use o simulador acima para guardar uma simulação e comparar ou efetivar depois.
            </p>
        @else
            <div class="row g-2">
                @foreach($savedSimulations as $sim)
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 d-flex justify-content-between align-items-center gap-2 h-100"
                             style="background-color: #252525;">
                            <div>
                                <div class="fw-medium text-white">
                                    {{ $sim->title }}
                                    <span class="badge rounded-pill ms-1" style="background-color: {{ $sim->owner_color }};">
                                        {{ $sim->owner_name }}
                                    </span>
                                    <span class="badge bg-dark border border-secondary text-secondary ms-1">
                                        {{ $sim->category }}
                                    </span>
                                </div>
                                <div class="small text-secondary mt-1">
                                    {{ $sim->total_installments }}x de R$ {{ number_format($sim->base_amount, 2, ',', '.') }}
                                    (início {{ $sim->start_date->translatedFormat('M/Y') }})
                                </div>
                            </div>

                            <div class="d-flex gap-1 flex-shrink-0">
                                <form action="{{ route('finance.simulator.promote', $sim) }}" method="POST"
                                      onsubmit="return confirm('Efetivar esta compra e lançá-la nas contas reais da casa?')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success" title="Efetivar compra (transformar em conta real)">
                                        <i class="bi bi-check-circle me-1"></i>Efetivar
                                    </button>
                                </form>

                                <form action="{{ route('finance.simulator.destroy', $sim) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Descartar cenário">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection