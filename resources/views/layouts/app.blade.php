<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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

        <!-- Perfil Ativo & Troca Rápida -->
        @if(isset($activeProfile))
            <div class="d-flex align-items-center gap-3">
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
</body>
</html>