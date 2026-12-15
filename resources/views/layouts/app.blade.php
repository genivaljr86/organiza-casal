<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'OrganizaCasal')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        body {
            background-color: #121212;
            color: #e5e5e5;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .navbar-custom {
            background-color: #1a1a1a;
            border-bottom: 1px solid #2c2c2c;
        }
        .card-dark {
            background-color: #1c1c1c;
            border: 1px solid #2c2c2c;
            border-radius: 12px;
        }
        .nav-module-link {
            color: #9ca3af;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.2s;
        }
        .nav-module-link:hover, .nav-module-link.active {
            color: #fff;
            background-color: #2a2a2a;
        }
        .avatar-mini {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            object-fit: cover;
        }
        /* Estilo Notion para modais e formulários */
        .notion-title-input {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            font-size: 1.45rem;
            font-weight: 700;
            color: #fff !important;
            padding: 0.25rem 0.4rem;
            border-radius: 0.4rem;
            transition: background-color 0.15s ease;
        }
        .notion-title-input:hover,
        .notion-title-input:focus {
            background-color: rgba(255, 255, 255, 0.05) !important;
        }
        .notion-title-input::placeholder {
            color: rgba(255, 255, 255, 0.28);
        }

        .notion-prop-row {
            display: flex;
            align-items: center;
            min-height: 36px;
            padding: 2px 0;
        }
        .notion-prop-label {
            width: 155px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #9ca3af;
            font-size: 0.85rem;
        }
        .notion-prop-value {
            flex: 1;
            min-width: 0;
        }
        .notion-control {
            background-color: transparent !important;
            border: 1px solid transparent !important;
            color: #f3f4f6 !important;
            font-size: 0.875rem;
            padding: 0.3rem 0.55rem;
            border-radius: 0.375rem;
            box-shadow: none !important;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .notion-control:hover {
            background-color: rgba(255, 255, 255, 0.05) !important;
        }
        .notion-control:focus {
            background-color: rgba(255, 255, 255, 0.07) !important;
            border-color: rgba(255, 255, 255, 0.18) !important;
        }
        .notion-control option {
            background-color: #1f2328;
            color: #f3f4f6;
        }
        .notion-notes-area {
            background-color: rgba(255, 255, 255, 0.025) !important;
            border: 1px solid rgba(255, 255, 255, 0.07) !important;
            color: #e5e7eb !important;
            font-size: 0.875rem;
            border-radius: 0.5rem;
            resize: none;
        }
        .notion-notes-area:focus {
            background-color: rgba(255, 255, 255, 0.04) !important;
            border-color: rgba(255, 255, 255, 0.2) !important;
            box-shadow: none !important;
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-custom sticky-top py-2">
    <div class="container">
        <a class="navbar-brand fw-bold text-white d-flex align-items-center gap-2" href="{{ route('finance.bills.index') }}">
            <i class="bi bi-house-heart-fill text-primary"></i>
            <span>OrganizaCasal</span>
        </a>

       <!-- Menu de Módulos (Escalável para futuros módulos!) -->
        <div class="d-flex align-items-center gap-2 me-auto ms-lg-4">
            <a href="{{ route('finance.bills.index') }}" class="nav-module-link {{ request()->routeIs('finance.bills.index') ? 'active' : '' }}">
                <i class="bi bi-wallet2 me-1"></i> Contas
            </a>
            <a href="{{ route('finance.simulator.index') }}" class="nav-module-link {{ request()->routeIs('finance.simulator.*') ? 'active' : '' }}">
                <i class="bi bi-calculator me-1"></i> Simulador
            </a>
            <a href="{{ route('planning.index') }}" class="nav-module-link {{ request()->routeIs('planning.*') ? 'active' : '' }}">
                <i class="bi bi-kanban me-1"></i> Planejamento
            </a>
        </div>
        
        <!-- Centro de Notificações + Perfil Ativo -->
        @if(isset($activeProfile))
            @php
                $notifUnseen = $notificationFeed['unseen_count'] ?? 0;
                $notifItems = $notificationFeed['items'] ?? collect();
            @endphp

            <div class="d-flex align-items-center gap-3">
                <!-- Sino de Notificações -->
                <div class="position-relative"
                     x-data="{
                        open: false,
                        tab: 'all',
                        unseen: {{ $notifUnseen }},
                        toggleMenu() {
                            this.open = !this.open;
                            if (this.open && this.unseen > 0) {
                                this.unseen = 0;
                                fetch('{{ route('notifications.mark-seen') }}', {
                                    method: 'POST',
                                    headers: {
                                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                        'Accept': 'application/json'
                                    }
                                });
                            }
                        }
                     }"
                     @click.outside="open = false">

                    <button type="button"
                            @click="toggleMenu()"
                            class="btn btn-dark border border-secondary-subtle rounded-circle position-relative d-flex align-items-center justify-content-center"
                            style="width: 38px; height: 38px;"
                            title="Notificações">
                        <i class="bi bi-bell-fill fs-6" :class="open ? 'text-primary' : 'text-light'"></i>

                        <!-- Bolinha vermelha de novidade (some ao abrir o menu) -->
                        <span x-show="unseen > 0"
                              x-transition.scale
                              class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-2 border-dark rounded-circle">
                            <span class="visually-hidden">Novas notificações</span>
                        </span>
                    </button>

                    <!-- Dropdown Painel Estilo Facebook -->
                    <div x-show="open"
                         x-transition.opacity.duration.150ms
                         x-cloak
                         class="position-absolute end-0 mt-2 rounded-4 bg-dark border border-secondary shadow-lg overflow-hidden"
                         style="width: 350px; max-width: 92vw; z-index: 1060;">

                        <div class="p-3 pb-2 border-bottom border-secondary-subtle">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="fw-bold text-white mb-0 fs-5">Notificações</h6>
                                <span class="small text-secondary">{{ $notifItems->count() }}</span>
                            </div>

                            <!-- Abas Tudo / Não lidas -->
                            <div class="d-flex gap-2">
                                <button type="button"
                                        @click="tab = 'all'"
                                        class="btn btn-sm rounded-pill px-3 py-1 fw-semibold"
                                        :class="tab === 'all' ? 'btn-primary' : 'btn-outline-secondary border-0 text-light'">
                                    Tudo
                                </button>
                                <button type="button"
                                        @click="tab = 'unread'"
                                        class="btn btn-sm rounded-pill px-3 py-1 fw-semibold"
                                        :class="tab === 'unread' ? 'btn-primary' : 'btn-outline-secondary border-0 text-light'">
                                    Não lidas
                                </button>
                            </div>
                        </div>

                        <div class="overflow-auto" style="max-height: 380px;">
                            @if($notifItems->isEmpty())
                                <div class="p-4 text-center text-secondary small">
                                    <i class="bi bi-bell-slash fs-3 d-block mb-2"></i>
                                    Nenhuma notificação por enquanto.
                                </div>
                            @else
                                <div class="list-group list-group-flush">
                                    @foreach($notifItems as $notif)
                                        @php
                                            $isUnread = is_null($notif->read_at);
                                            [$iconName, $badgeClasses] = match ($notif->type) {
                                                'overdue' => ['bi-exclamation-octagon-fill', 'text-danger bg-danger-subtle'],
                                                'due_soon' => ['bi-clock-history', 'text-warning bg-warning-subtle'],
                                                'needs_review' => ['bi-pencil-square', 'text-info bg-info-subtle'],
                                                default => ['bi-bell-fill', 'text-primary bg-primary-subtle'],
                                            };
                                        @endphp

                                        <div x-show="tab === 'all' || {{ $isUnread ? 'true' : 'false' }}">
                                            <a href="{{ route('notifications.open', $notif) }}"
                                               class="list-group-item list-group-item-action bg-transparent text-light border-secondary-subtle px-3 py-2 d-flex align-items-start gap-3">

                                                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 mt-1 {{ $badgeClasses }}"
                                                     style="width: 38px; height: 38px;">
                                                    <i class="bi {{ $iconName }}"></i>
                                                </div>

                                                <div class="flex-grow-1 min-w-0">
                                                    <div class="small {{ $isUnread ? 'fw-semibold text-white' : 'text-light' }}">
                                                        {{ $notif->title }}
                                                    </div>
                                                    @if($notif->body)
                                                        <div class="text-secondary" style="font-size: 0.78rem;">
                                                            {{ $notif->body }}
                                                        </div>
                                                    @endif
                                                    <div class="text-primary mt-1" style="font-size: 0.72rem;">
                                                        {{ $notif->created_at->diffForHumans() }}
                                                    </div>
                                                </div>

                                                @if($isUnread)
                                                    <span class="bg-primary rounded-circle flex-shrink-0 align-self-center"
                                                          style="width: 9px; height: 9px;"
                                                          title="Não lida"></span>
                                                @endif
                                            </a>
                                        </div>
                                    @endforeach

                                    @if($notifItems->whereNull('read_at')->isEmpty())
                                        <div x-show="tab === 'unread'" x-cloak class="p-4 text-center text-secondary small">
                                            <i class="bi bi-check2-all fs-3 d-block mb-1 text-success"></i>
                                            Tudo lido por aqui!
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Configurações Gerais -->
                <a href="{{ route('settings.index') }}"
                   class="btn btn-dark border {{ request()->routeIs('settings.*') ? 'border-primary text-primary' : 'border-secondary-subtle text-light' }} rounded-circle d-flex align-items-center justify-content-center"
                   style="width: 38px; height: 38px;"
                   title="Configurações Gerais">
                    <i class="bi bi-gear-fill fs-6"></i>
                </a>

                <!-- Perfil Ativo & Troca Rápida -->
                <div class="d-flex align-items-center gap-2">
                    <img src="{{ $activeProfile->avatar_url }}" alt="{{ $activeProfile->name }}" class="avatar-mini">
                    <span class="d-none d-sm-inline fw-medium">{{ $activeProfile->name }}</span>
                </div>
                <a href="{{ route('profiles.index') }}" class="btn btn-sm btn-outline-secondary" title="Trocar Perfil">
                    <i class="bi bi-arrow-left-right"></i> <span class="d-none d-md-inline">Trocar</span>
                </a>
            </div>
        @endif
    </div>
</nav>

<main class="container py-4">
    {{-- @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif --}}

    @yield('content')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- Container de Toasts Flutuantes (canto inferior direito, não desloca o layout) -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    @if(session('success'))
        <div class="toast align-items-center text-bg-dark border border-success shadow-lg js-auto-toast"
             role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="4000">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2 text-success">
                    <i class="bi bi-check-circle-fill fs-5"></i>
                    <span class="text-white fw-medium">{{ session('success') }}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="toast align-items-center text-bg-dark border border-danger shadow-lg js-auto-toast"
             role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="5000">
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2 text-danger">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                    <span class="text-white fw-medium">{{ session('error') }}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>
            </div>
        </div>
    @endif
</div>

<script>
    // Inicializa automaticamente qualquer toast flutuante renderizado na sessão
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-auto-toast').forEach(toastEl => {
            new bootstrap.Toast(toastEl).show();
        });
    });
</script>
<script>
    /**
     * Escapa HTML para evitar XSS, transforma URLs (http/https) em links clicáveis
     * encurtados com (...) quando ultrapassam maxUrlLength e preserva quebras de linha.
     * Uso em Alpine: x-html="linkifyText(texto)"
     */
    window.linkifyText = function (text, maxUrlLength = 45) {
        if (!text) return '';

        const escapeHtml = (str) => String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

        // Extrai URLs no texto bruto antes de escapar para medir o tamanho real da URL
        const urlRegex = /(https?:\/\/[^\s<>"']+?)([.,;:!?)]*)(?=\s|$)/gi;
        let result = '';
        let lastIndex = 0;
        let match;

        while ((match = urlRegex.exec(text)) !== null) {
            result += escapeHtml(text.slice(lastIndex, match.index));

            const rawUrl = match[1];
            const trailing = match[2] || '';
            const safeUrl = escapeHtml(rawUrl);
            const displayUrl = rawUrl.length > maxUrlLength
                ? escapeHtml(rawUrl.slice(0, maxUrlLength)) + '...'
                : safeUrl;

            result += `<a href="${safeUrl}" title="${safeUrl}" target="_blank" rel="noopener noreferrer" class="text-info text-decoration-underline" onclick="event.stopPropagation()">${displayUrl}</a>${escapeHtml(trailing)}`;

            lastIndex = match.index + match[0].length;
        }

        result += escapeHtml(text.slice(lastIndex));

        return result.replace(/\r?\n/g, '<br>');
    };
</script>
    <x-confirm-modal />
    @stack('scripts')
</body>
</html>