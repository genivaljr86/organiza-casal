<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quem está organizando? - OrganizaCasal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            background-color: #141414;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .profile-card {
            cursor: pointer;
            transition: transform 0.2s ease, color 0.2s ease;
            width: 160px;
            text-align: center;
        }
        .profile-card:hover {
            transform: scale(1.06);
        }
        .profile-card:hover .avatar-wrapper {
            border-color: #ffffff;
        }
        .profile-card:hover .profile-name {
            color: #ffffff;
        }
        .avatar-wrapper {
            width: 150px;
            height: 150px;
            border-radius: 12px;
            overflow: hidden;
            border: 3px solid transparent;
            position: relative;
            margin: 0 auto 12px;
            transition: border-color 0.2s ease;
            background-color: #262626;
        }
        .avatar-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .edit-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.65);
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #fff;
        }
        body.managing .edit-overlay {
            display: flex;
        }
        .profile-name {
            color: #808080;
            font-size: 1.2rem;
            font-weight: 500;
            transition: color 0.2s ease;
        }
    </style>
</head>
<body>

<div class="container text-center">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show mx-auto mb-4" style="max-width: 450px;" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <h1 class="display-5 fw-normal text-white mb-5" id="page-title">Quem está organizando hoje?</h1>

    <div class="d-flex justify-content-center gap-4 gap-md-5 flex-wrap mb-5">
        @foreach($profiles as $profile)
            <div>
                <form id="select-form-{{ $profile->id }}" action="{{ route('profiles.select', $profile) }}" method="POST" class="d-none">
                    @csrf
                </form>

                <div class="profile-card" onclick="handleProfileClick({{ $profile->id }})">
                    <div class="avatar-wrapper" style="box-shadow: 0 8px 24px rgba(0,0,0,0.5);">
                        <img src="{{ $profile->avatar_url }}" alt="{{ $profile->name }}">
                        <div class="edit-overlay">
                            <i class="bi bi-pencil-square"></i>
                        </div>
                    </div>
                    <div class="profile-name">{{ $profile->name }}</div>
                </div>
            </div>

            <!-- Modal de Edição de Perfil -->
            <div class="modal fade text-start" id="editModal-{{ $profile->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content bg-dark border-secondary">
                        <form action="{{ route('profiles.update', $profile) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PUT')
                            <div class="modal-header border-secondary">
                                <h5 class="modal-title">Editar Perfil: {{ $profile->name }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3 text-center">
                                    <img src="{{ $profile->avatar_url }}" class="rounded-3 mb-2" style="width: 100px; height: 100px; object-fit: cover;">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nome</label>
                                    <input type="text" name="name" class="form-control" value="{{ $profile->name }}" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Cor de Identificação (Etiqueta das Contas)</label>
                                    <input type="color" name="badge_color" class="form-control form-control-color w-100" value="{{ $profile->badge_color }}">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Nova Foto de Perfil (Opcional)</label>
                                    <input type="file" name="avatar" class="form-control" accept="image/*">
                                </div>
                            </div>
                            <div class="modal-footer border-secondary">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <button type="button" id="toggle-manage-btn" class="btn btn-outline-secondary px-4 py-2 text-uppercase" onclick="toggleManageMode()">
        Gerenciar Perfis
    </button>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    let isManaging = false;

    function toggleManageMode() {
        isManaging = !isManaging;
        document.body.classList.toggle('managing', isManaging);
        
        const btn = document.getElementById('toggle-manage-btn');
        const title = document.getElementById('page-title');

        if (isManaging) {
            btn.textContent = 'Concluído';
            btn.classList.replace('btn-outline-secondary', 'btn-light');
            title.textContent = 'Gerenciar Perfis';
        } else {
            btn.textContent = 'Gerenciar Perfis';
            btn.classList.replace('btn-light', 'btn-outline-secondary');
            title.textContent = 'Quem está organizando hoje?';
        }
    }

    function handleProfileClick(profileId) {
        if (isManaging) {
            const modal = new bootstrap.Modal(document.getElementById('editModal-' + profileId));
            modal.show();
        } else {
            document.getElementById('select-form-' + profileId).submit();
        }
    }
</script>

</body>
</html>