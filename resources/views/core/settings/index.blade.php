@extends('layouts.app')

@section('title', 'Configurações Gerais - OrganizaCasal')

@section('content')

<!-- 1. Cabeçalho Padrão com Título, Descrição e Filtro do Casal à direita -->
<x-page-header
    title="Configurações Gerais"
    description="Gerencie integrações, credenciais de serviço e parâmetros globais do OrganizaCasal.">
</x-page-header>

<!-- 2. Integração com Google Agenda -->
<div class="row g-4 mb-4">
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
                        <form action="{{ route('settings.google-calendar.remove-json') }}" method="POST"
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

    <!-- Card de Ajuda Rápida: Google Agenda -->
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

<!-- 3. Notificações neste Dispositivo (Web Push) -->
<div class="row g-4" x-data="pushSettings({
    vapidPublicKey: '{{ config('services.webpush.public_key') }}',
    subscribeUrl: '{{ route('notifications.push.subscribe') }}',
    unsubscribeUrl: '{{ route('notifications.push.unsubscribe') }}',
    testUrl: '{{ route('notifications.push.test') }}',
    csrf: '{{ csrf_token() }}',
    statusUrl: '{{ route('notifications.push.show') }}',
    defaultProfileId: '{{ session('active_profile_id') }}',
})">
    <div class="col-lg-8">
        <div class="card card-dark p-4">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"
                         style="width: 44px; height: 44px;">
                        <i class="bi bi-bell-fill fs-4"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold text-white mb-0">Notificações neste Dispositivo</h2>
                        <small class="text-secondary">Alertas no navegador (Web Push) mesmo com a aba fechada</small>
                    </div>
                </div>

                <span class="badge"
                      :class="isSubscribed
                          ? 'bg-success-subtle text-success border border-success-subtle'
                          : 'bg-warning-subtle text-warning border border-warning-subtle'">
                    <i class="bi me-1" :class="isSubscribed ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill'"></i>
                    <span x-text="isSubscribed ? 'Ativo' : 'Desativado'"></span>
                </span>
            </div>

            <!-- Campos -->
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label for="pushProfileId" class="form-label fw-medium text-light">Receber notificações de</label>
                    <select id="pushProfileId" class="form-select bg-dark text-light border-secondary" x-model="profileId">
                        @foreach($profiles as $profile)
                            <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="pushDeviceLabel" class="form-label fw-medium text-light">Nome deste dispositivo (opcional)</label>
                    <input id="pushDeviceLabel"
                           type="text"
                           class="form-control bg-dark text-light border-secondary"
                           x-model="deviceLabel"
                           placeholder="Ex: Chrome - Notebook Bazzite">
                </div>
            </div>

            <div class="rounded-3 bg-dark border border-secondary-subtle p-3 mb-4">
                <div class="small text-secondary mb-2">Tipos de alerta neste navegador</div>
                <div class="d-flex flex-wrap gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="pushDailySummary" x-model="receiveDailySummary">
                        <label class="form-check-label small text-light" for="pushDailySummary">Resumo diário (09:00)</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="pushPartnerActions" x-model="receivePartnerActions">
                        <label class="form-check-label small text-light" for="pushPartnerActions">Ações do parceiro</label>
                    </div>
                </div>
            </div>

            <!-- Ação principal -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top border-secondary-subtle">
                <button type="button" class="btn btn-primary fw-medium" :disabled="loading" @click="saveOrSubscribe()">
                    <i class="bi bi-bell me-1"></i>
                    <span x-text="isSubscribed ? 'Atualizar Preferências' : 'Ativar neste Navegador'"></span>
                </button>

                <button type="button" class="btn btn-sm btn-outline-danger" x-show="isSubscribed" :disabled="loading" @click="unsubscribe()">
                    <i class="bi bi-bell-slash me-1"></i>Desativar neste Dispositivo
                </button>
            </div>

            <!-- Botões de Teste (alinhados com o padrão do card de cima) -->
            <div class="d-flex flex-wrap gap-2 mt-3" x-show="isSubscribed">
                <button type="button" class="btn btn-sm btn-outline-info" :disabled="loading" @click="sendTest('single')">
                    <i class="bi bi-send me-1"></i>Testar Notificação
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning" :disabled="loading" @click="sendTest('daily_summary')">
                    <i class="bi bi-calendar-day me-1"></i>Testar Resumo Diário
                </button>
            </div>

            <div class="small mt-3" x-show="feedback" :class="feedbackError ? 'text-danger' : 'text-success'" x-text="feedback"></div>
        </div>
    </div>

    <!-- Card de Ajuda Rápida: Notificações -->
    <div class="col-lg-4">
        <div class="card card-dark p-4">
            <h3 class="h6 fw-bold text-white mb-3">
                <i class="bi bi-info-circle text-info me-1"></i>Como funcionam as notificações
            </h3>
            <ul class="small text-secondary ps-3 mb-0 d-flex flex-column gap-2">
                <li><strong>Por navegador:</strong> cada aparelho (PC ou celular) é vinculado ao perfil escolhido aqui, independente da sessão aberta.</li>
                <li><strong>Resumo diário:</strong> enviado às <strong>09:00</strong> com contas vencendo hoje, atrasadas e tarefas do Kanban pendentes.</li>
                <li><strong>Ações do parceiro:</strong> avisa em tempo real quando o outro perfil alterar algo compartilhado.</li>
                <li><strong>HTTPS / Localhost:</strong> funciona em <code>localhost</code> e, no celular, via <strong>Tailscale</strong> com HTTPS.</li>
            </ul>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        return Uint8Array.from([...rawData].map(char => char.charCodeAt(0)));
    }

    function pushSettings(config) {
        return {
            profileId: config.defaultProfileId,
            deviceLabel: '',
            receiveDailySummary: true,
            receivePartnerActions: true,
            isSubscribed: false,
            loading: false,
            feedback: '',
            feedbackError: false,

            async init() {
                if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                    this.setFeedback('Seu navegador não suporta Web Push neste endereço.', true);
                    return;
                }
                const reg = await navigator.serviceWorker.register('/sw.js');
                const sub = await reg.pushManager.getSubscription();
                this.isSubscribed = Boolean(sub);

                if (sub) {
                    try {
                        const url = `${config.statusUrl}?endpoint=${encodeURIComponent(sub.endpoint)}`;
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        if (res.ok) {
                            const data = await res.json();
                            if (data.subscription) {
                                this.profileId = String(data.subscription.profile_id);
                                this.deviceLabel = data.subscription.device_label || '';
                                this.receiveDailySummary = Boolean(data.subscription.receive_daily_summary);
                                this.receivePartnerActions = Boolean(data.subscription.receive_partner_actions);
                            }
                        }
                    } catch (e) {
                        console.error('Erro ao carregar preferências do dispositivo:', e);
                    }
                }
            },

            async saveOrSubscribe() {
                this.loading = true;
                this.feedback = '';
                try {
                    if (!config.vapidPublicKey) {
                        throw new Error('VAPID_PUBLIC_KEY não configurada no .env.');
                    }

                    const permission = await Notification.requestPermission();
                    if (permission !== 'granted') {
                        throw new Error('Permissão de notificação negada no navegador.');
                    }

                    const reg = await navigator.serviceWorker.register('/sw.js');
                    let sub = await reg.pushManager.getSubscription();

                    if (!sub) {
                        sub = await reg.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: urlBase64ToUint8Array(config.vapidPublicKey),
                        });
                    }

                    const json = sub.toJSON();
                    const res = await fetch(config.subscribeUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': config.csrf,
                        },
                        body: JSON.stringify({
                            profile_id: Number(this.profileId),
                            endpoint: json.endpoint,
                            keys: json.keys,
                            content_encoding: 'aes128gcm',
                            device_label: this.deviceLabel,
                            receive_daily_summary: this.receiveDailySummary,
                            receive_partner_actions: this.receivePartnerActions,
                        }),
                    });

                    if (!res.ok) throw new Error('Erro ao salvar inscrição no servidor.');

                    this.isSubscribed = true;
                    this.setFeedback('Notificações ativadas/atualizadas neste dispositivo!', false);
                } catch (e) {
                    this.setFeedback(e.message, true);
                } finally {
                    this.loading = false;
                }
            },

            async unsubscribe() {
                this.loading = true;
                try {
                    const reg = await navigator.serviceWorker.ready;
                    const sub = await reg.pushManager.getSubscription();
                    if (sub) {
                        await fetch(config.unsubscribeUrl, {
                            method: 'DELETE',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({ endpoint: sub.endpoint }),
                        });
                        await sub.unsubscribe();
                    }
                    this.isSubscribed = false;
                    this.setFeedback('Notificações desativadas neste navegador.', false);
                } catch (e) {
                    this.setFeedback(e.message, true);
                } finally {
                    this.loading = false;
                }
            },

            async sendTest(type) {
                this.loading = true;
                try {
                    const res = await fetch(config.testUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': config.csrf,
                        },
                        body: JSON.stringify({
                            type: type,
                            profile_id: Number(this.profileId),
                        }),
                    });
                    const data = await res.json();
                    this.setFeedback(data.message || 'Teste disparado!', !data.ok);
                } catch (e) {
                    this.setFeedback('Erro ao enviar teste.', true);
                } finally {
                    this.loading = false;
                }
            },

            setFeedback(msg, isError) {
                this.feedback = msg;
                this.feedbackError = isError;
            },
        };
    }
</script>
@endpush
@endsection