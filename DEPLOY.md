# Guia de Deploy em Produção (Podman / Bazzite)

Este documento descreve a arquitetura e os procedimentos para executar o **OrganizaCasal** em ambiente de produção local usando **Podman** com imagem fechada (*Multi-Stage Build*), isolado do ambiente de desenvolvimento (Laravel Sail).

---

## 1. Arquitetura de Produção

| Componente | Especificação | Porta / Rede |
| :--- | :--- | :--- |
| **Aplicação (`organizacasal_app`)** | Imagem customizada (`serversideup/php:8.4-fpm-nginx`) com PHP 8.4, Nginx e assets Vite já compilados | `80` (Host) → `8080` (Container) |
| **Banco de Dados (`organizacasal_pgsql`)** | `postgres:18-alpine` com persistência em volume nomeado (`organizacasal_pgdata` em `/var/lib/postgresql`) | `5434` (Host) → `5432` (Container) |
| **Sessão e Cache** | Armazenamento em arquivo (`file`) para independência de tabelas auxiliares no banco | Interno ao container |
| **Isolamento Git** | Usa `compose.prod.yaml` dedicado, mantendo o `compose.yaml` do Laravel Sail intacto | Rede `organizacasal_net` |

---

## 2. Pré-requisitos no Host (Configuração Única)

No host Linux (Bazzite/Fedora Atomic), libere portas privilegiadas sem root (para a porta `80`), ative a resolução mDNS (`.local`) e libere o tráfego HTTP no firewall:

```bash
# Permitir bind na porta 80 sem privilégios de root
echo "net.ipv4.ip_unprivileged_port_start=80" | sudo tee /etc/sysctl.d/99-unprivileged-ports.conf
sudo sysctl --system

# Habilitar mDNS ([http://bazzite.local](http://bazzite.local)) e liberar HTTP no firewall
sudo systemctl enable --now avahi-daemon
sudo firewall-cmd --add-service=http --permanent
sudo firewall-cmd --reload
```

---

## 3. Arquivos de Infraestrutura

### `Dockerfile`
Realiza o build em três estágios: compila o frontend (Node 22), instala as dependências de produção do backend (Composer 2) e gera a imagem final enxuta sem ferramentas de desenvolvimento:

```dockerfile
# --- ESTÁGIO 1: Compila o Frontend (Vite/Tailwind/JS) ---
FROM node:22-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY resources ./resources
COPY public ./public
COPY vite.config.* ./
RUN npm run build

# --- ESTÁGIO 2: Instala dependências PHP de Produção ---
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

# --- ESTÁGIO 3: Imagem Final de Produção (Nginx + PHP-FPM 8.4) ---
FROM serversideup/php:8.4-fpm-nginx

USER root
RUN install-php-extensions pdo_pgsql pgsql gd intl bcmath zip opcache

WORKDIR /var/www/html

COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build

RUN mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER www-data
```

### `compose.prod.yaml`
Orquestra os containers de aplicação e banco de dados sem montar volumes de código-fonte do host:

```yaml
services:
  app:
    image: localhost/organizacasal:prod
    container_name: organizacasal_app
    restart: unless-stopped
    ports:
      - "80:8080"
    env_file:
      - .env.production
    depends_on:
      pgsql:
        condition: service_healthy
    networks:
      - organizacasal_net

  pgsql:
    image: docker.io/library/postgres:18-alpine
    container_name: organizacasal_pgsql
    restart: unless-stopped
    environment:
      POSTGRES_DB: organiza_casal_prod
      POSTGRES_USER: organizacasal
      POSTGRES_PASSWORD: senha_segura_casa
    ports:
      - "5434:5432"
    volumes:
      - organizacasal_pgdata:/var/lib/postgresql
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U organizacasal -d organiza_casal_prod"]
      interval: 5s
      timeout: 5s
      retries: 5
    networks:
      - organizacasal_net

volumes:
  organizacasal_pgdata:

networks:
  organizacasal_net:
```

### `.env.production` (Não versionar no Git)
Crie na raiz da pasta de produção (mantenha `.env.production` no `.gitignore` e versione apenas um `.env.production.example`):

```env
APP_NAME="OrganizaCasal"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_TIMEZONE=America/Sao_Paulo
APP_URL=[http://bazzite.local](http://bazzite.local)

APP_LOCALE=pt_BR
APP_FALLBACK_LOCALE=pt_BR
APP_FAKER_LOCALE=pt_BR
BCRYPT_ROUNDS=12

LOG_CHANNEL=stderr
LOG_LEVEL=error

DB_CONNECTION=pgsql
DB_HOST=pgsql
DB_PORT=5432
DB_DATABASE=organiza_casal_prod
DB_USERNAME=organizacasal
DB_PASSWORD=senha_segura_casa

SESSION_DRIVER=file
SESSION_LIFETIME=43200
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log
```

---

## 4. Instalação Inicial (Primeiro Deploy)

1. **Clonar o repositório em um diretório dedicado de produção:**
   ```bash
   mkdir -p ~/apps && cd ~/apps
   git clone <URL_DO_REPOSITORIO> organiza-casal-prod
   cd organiza-casal-prod
   ```

2. **Criar o `.env.production` e gerar a `APP_KEY`:**
   ```bash
   cp .env.production.example .env.production
   KEY=$(podman run --rm docker.io/library/php:8.4-cli-alpine php -r 'echo "base64:".base64_encode(random_bytes(32));')
   sed -i "s|^APP_KEY=.*|APP_KEY=${KEY}|" .env.production
   ```

3. **Construir a imagem e iniciar os containers:**
   ```bash
   podman build -t organizacasal:prod .
   podman compose -f compose.prod.yaml up -d
   ```

4. **Executar migrations, popular perfis iniciais e otimizar caches:**
   ```bash
   podman exec organizacasal_app php artisan migrate --force
   podman exec organizacasal_app php artisan db:seed --class=ProfileSeeder --force
   podman exec organizacasal_app php artisan route:cache
   podman exec organizacasal_app php artisan view:cache
   ```

A aplicação estará acessível na rede local em **`http://bazzite.local`**.

---

## 5. Rotina de Atualização (Deploy Contínuo)

Sempre que novas alterações forem enviadas ao repositório (`git push`), atualize o ambiente de produção com:

```bash
cd ~/apps/organiza-casal-prod

# 1. Backup preventivo do banco de dados
podman exec organizacasal_pgsql pg_dump -U organizacasal organiza_casal_prod > backup_organizacasal_$(date +%Y-%m-%d_%H%M).sql

# 2. Atualizar código, reconstruir imagem fechada e reiniciar container
git pull
podman build -t organizacasal:prod .
podman compose -f compose.prod.yaml up -d

# 3. Aplicar migrations pendentes e recriar caches
podman exec organizacasal_app php artisan migrate --force
podman exec organizacasal_app php artisan route:cache
podman exec organizacasal_app php artisan view:cache
```

---

## 6. Convivência com o Ambiente de Desenvolvimento (Laravel Sail)

Para executar o **Sail** simultaneamente sem conflito de portas com a produção:

* **Produção (`~/apps/organiza-casal-prod`):** Opera nas portas `80` (HTTP) e `5434` (PostgreSQL) via `compose.prod.yaml`.
* **Desenvolvimento (pasta de código + Sail):** Configure no `.env` local:
  ```env
  APP_PORT=8000
  FORWARD_DB_PORT=5433
  ```