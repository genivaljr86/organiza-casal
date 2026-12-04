{{--
    Modal do Simulador Financeiro dentro do módulo de Planejamento.
    Permite simular o impacto no orçamento e lançar uma tarefa concluída
    diretamente como conta parcelada real ou cenário rascunho.
--}}
<x-modal id="planningSimulatorModal" size="modal-xl" :scrollable="true">
    <x-slot:header>
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-calculator text-info fs-5"></i>
            <h5 class="modal-title text-white mb-0">Simular / Lançar Compra Parcelada</h5>
        </div>
    </x-slot:header>

    <x-installment-simulator
        :projections="$projections"
        :profiles="$profiles"
        :categories="$categories"
        :active-profile="$activeProfile"
        :in-modal="true" />

    <x-slot:footer>
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Fechar</button>
    </x-slot:footer>
</x-modal>