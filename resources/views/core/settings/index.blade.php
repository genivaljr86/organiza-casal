@extends('layouts.app')

@section('title', 'Configurações Gerais - OrganizaCasal')

@section('content')

<!-- 1. Cabeçalho Padrão com Título, Descrição e Filtro do Casal à direita -->
<x-page-header
    title="Configurações Gerais"
    description="Gerencie integrações, credenciais de serviço e parâmetros globais do OrganizaCasal.">
</x-page-header>


<div class="row g-4">
    <div class="col-lg-8">
        <div class="card card-dark p-4">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"
                         style="width: 44px; height: 44px;">
                        <i class="bi bi-calendar-check-fill fs-4"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold text-white mb-0">Integração com Google Agenda</h2>
                        <small class="text-secondary">Service Account JSON e Agenda compartilhada do casal</small>
                    </div>
                </div>

                @if($serviceAccountMeta && $calendarId)
                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                        <i class="bi bi-check-circle-fill me-1"></i>Configurado
                    </span>
                @else
                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                        <i class="bi bi-exclamation-circle-fill me-1"></i>Pendente
                    </span>
                @endif
            </div>

            <!-- Status atual da Service Account -->
            <div class="rounded-3 bg-dark border border-secondary-subtle p-3 mb-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <div class="small text-secondary mb-1">Credencial JSON ativa</div>
                        @if($serviceAccountMeta)
                            <div class="fw-semibold text-white small">
                                <i class="bi bi-shield-lock-fill text-success me-1"></i>
                                {{ $serviceAccountMeta['client_email'] }}
                            </div>
                            <div class="text-secondary" style="font-size: 0.78rem;">
                                Projeto: <span class="text-light">{{ $serviceAccountMeta['project_id'] }}</span>
                            </div>
                        @else
                            <div class="text-warning small">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                Nenhum arquivo JSON de Service Account configurado.
                            </div>
                        @endif
                    </div>

                    @if($hasCredentials)
                        <<form action="{{ route('settings.google-calendar.remove-json') }}" method="POST"
                            data-confirm="Remover o arquivo JSON da Service Account? A sincronização com a agenda será pausada."
                            data-confirm-label="Remover JSON">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash me-1"></i>Remover JSON
                        </button>
                    </form>
                    @endif
                </div>
            </div>

            <!-- Formulário de Atualização -->
            <form action="{{ route('settings.google-calendar.update') }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="mb-3">
                    <label for="service_account_json" class="form-label fw-medium text-light">
                        Arquivo JSON da Service Account
                    </label>
                    <input type="file"
                           class="form-control bg-dark text-light border-secondary @error('service_account_json') is-invalid @enderror"
                           id="service_account_json"
                           name="service_account_json"
                           accept=".json,application/json">
                    <div class="form-text text-secondary">
                        Envie o arquivo <code>.json</code> gerado no Google Cloud Console (IAM &amp; Admin &rarr; Contas de Serviço). Deixe em branco para manter o atual.
                    </div>
                    @error('service_account_json')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="calendar_url_or_id" class="form-label fw-medium text-light">
                        URL ou ID da Google Agenda
                    </label>
                    <input type="text"
                           class="form-control bg-dark text-light border-secondary @error('calendar_url_or_id') is-invalid @enderror"
                           id="calendar_url_or_id"
                           name="calendar_url_or_id"
                           value="{{ old('calendar_url_or_id', $calendarId) }}"
                           placeholder="Ex: xxxxx@group.calendar.google.com ou cole a URL da agenda">
                    <div class="form-text text-secondary">
                        Você pode colar o <strong>ID da agenda</strong> ou a <strong>URL completa</strong> do Google Calendar (o sistema extrai o ID automaticamente).
                    </div>
                    @error('calendar_url_or_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top border-secondary-subtle">
                    <button type="submit" class="btn btn-primary fw-medium">
                        <i class="bi bi-save me-1"></i>Salvar Configurações
                    </button>
                </div>
            </form>

            <!-- Botão de Teste de Conexão -->
            <form action="{{ route('settings.google-calendar.test') }}" method="POST" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-info">
                    <i class="bi bi-plug-fill me-1"></i>Testar Conexão com Google Agenda
                </button>
            </form>
        </div>
    </div>

    <!-- Card de Ajuda Rápida -->
    <div class="col-lg-4">
        <div class="card card-dark p-4">
            <h3 class="h6 fw-bold text-white mb-3">
                <i class="bi bi-info-circle text-info me-1"></i>Como compartilhar a agenda
            </h3>
            <ol class="small text-secondary ps-3 mb-0 d-flex flex-column gap-2">
                <li>Abra o <strong>Google Agenda</strong> e acesse <em>Configurações e compartilhamento</em> da agenda do casal.</li>
                <li>Em <strong>Compartilhar com pessoas específicas</strong>, adicione o e-mail da Service Account (<code>client_email</code> exibido ao lado).</li>
                <li>Conceda a permissão <strong>Fazer alterações nos eventos</strong>.</li>
                <li>Copie o <strong>ID da agenda</strong> (ou a URL dela) e salve no formulário ao lado.</li>
            </ol>
        </div>
    </div>
</div>
@endsection