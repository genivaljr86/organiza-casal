# 🏠 OrganizaCasal

Plataforma web **multimodular** desenvolvida em **Laravel** e **PostgreSQL** para organização doméstica de um casal, começando pelo módulo de **Gestão Financeira e Previsão de Contas**.

O sistema foi desenhado para resolver problemas práticos que planilhas comuns não atendem bem no dia a dia:
- **Esquecimento de vencimentos:** Alertas visuais automáticos no painel para contas atrasadas e vencendo nos próximos 3 dias, além de rotina agendada diária com suporte a Webhook (ex: n8n / Telegram / WhatsApp).
- **Contas parceladas:** Cálculo e geração automática de todas as parcelas futuras com datas seguras (tratando viradas de mês como dia 31 em fevereiro).
- **Contas com valores variáveis (Luz, Água, Cartão):** Lançamentos recorrentes variáveis nascem todo mês com o status `Confirmar Valor` (`needs_review`), lembrando o casal de preencher o valor exato da fatura antes do pagamento.
- **Simulador de impacto futuro:** Tela interativa para testar compras parceladas ao vivo (sem poluir o orçamento real), visualizar o comprometimento nos próximos 12 meses e efetivar a simulação como conta real com um clique.
- **Experiência estilo Netflix:** Tela inicial de seleção de perfil para os dois usuários do casal, com edição interna de nome, avatar (foto) e cor de identificação, permitindo filtrar contas por `Todas da Casa`, `Minhas + Casa` ou `Só Minhas`.

---

## 🛠️ Stack Tecnológica & Arquitetura

- **Backend:** PHP 8.3+ / Laravel 11+
- **Banco de Dados:** PostgreSQL
- **Frontend:** Blade, Bootstrap 5, Bootstrap Icons e Alpine.js
- **Ambiente Containerizado:** Laravel Sail (Docker no Windows/WSL2 e Podman Compose no Linux/Bazzite)

### Estrutura Modular
O projeto separa o núcleo compartilhado dos módulos funcionais dentro de `app/` e `resources/views/`:

```text
app/
├── Console/Commands/       # Rotinas agendadas (ex: finance:check-bills)
├── Core/                   # Recursos compartilhados (Perfis do casal, sessão, layout base)
│   ├── Controllers/
│   └── Models/
└── Modules/
    └── Finance/            # Módulo 1: Gestão de Contas & Simulador
        ├── Controllers/
        ├── Models/
        └── Services/       # Regras de negócio (ExpenseService, ForecastService)
```

---

## 🚀 Instalação (Ambiente Padrão — Windows / WSL2 com Docker)

1. **Clone o repositório:**
   ```bash
   git clone [https://github.com/genivaljr86/organiza-casal.git](https://github.com/genivaljr86/organiza-casal.git)
   cd organiza-casal
   ```

2. **Configure o arquivo `.env`:**
   ```bash
   cp .env.example .env
   ```
   Garanta que as variáveis de porta, localização e banco estejam configuradas para evitar conflitos locais:
   ```env
   APP_NAME="OrganizaCasal"
   APP_PORT=8085
   APP_URL=http://localhost:8085

   APP_LOCALE=pt_BR
   APP_FALLBACK_LOCALE=pt_BR
   APP_FAKER_LOCALE=pt_BR
   APP_TIMEZONE=America/Sao_Paulo

   DB_CONNECTION=pgsql
   DB_HOST=pgsql
   DB_PORT=5432
   FORWARD_DB_PORT=5433
   DB_DATABASE=organiza_casal
   DB_USERNAME=sail
   DB_PASSWORD=password

   WWWUSER=1000
   WWWGROUP=1000
   ```

3. **Instale as dependências e suba os containers:**
   ```bash
   composer install
   ./vendor/bin/sail up -d
   ```

4. **Finalize a configuração da aplicação e banco de dados:**
   ```bash
   ./vendor/bin/sail artisan key:generate
   ./vendor/bin/sail artisan storage:link
   ./vendor/bin/sail artisan migrate --seed
   ```

5. Acesse **`http://localhost:8085`** no navegador.

---

## 🔧 Workarounds & Ajustes de Ambiente (WSL2 e Bazzite / Distrobox / Podman)

Durante o desenvolvimento híbrido entre **Windows (WSL2 + Docker Desktop)** e **Bazzite Linux (Distrobox Ubuntu + Podman rootless)**, aplicamos os seguintes ajustes para manter o mesmo repositório rodando sem atritos nos dois sistemas:

### 1. Conflito de Portas Privilegiadas e Steam (`APP_PORT=8085` e `FORWARD_DB_PORT=5433`)
- **Problema:** O Podman *rootless* bloqueia exposição de portas abaixo de `1024` (como a porta padrão `80`), e a porta `8080` colide com serviços do Steam no Bazzite. Além disso, a porta `5432` pode colidir com instâncias locais do PostgreSQL.
- **Solução:** Fixar `APP_PORT=8085` e `FORWARD_DB_PORT=5433` no `.env`. O Laravel Sail utiliza o arquivo `compose.yaml` na raiz, que lê essas variáveis automaticamente tanto no Docker Compose quanto no `podman compose`.

### 2. Permissões de Volume, SELinux e Erro `tempnam()` no Podman Rootless
- **Problema:** No Bazzite (Fedora Atomic com SELinux ativo) rodando Podman *rootless*, o usuário padrão UID `1000` dentro do container não consegue gravar views compiladas em `storage/framework/views`, gerando o erro `tempnam(): file created in the system's temporary directory`.
- **Solução:**
  1. No `.env` do Bazzite, mapear o usuário do container para `root` (que no Podman *rootless* corresponde ao UID real do usuário no host):
     ```env
     WWWUSER=0
     WWWGROUP=0
     ```
  2. Adicionar a flag `:Z` nos volumes locais do `compose.yaml` (`'.:/var/www/html:Z'`) para rotulagem automática do SELinux (ignorada sem impacto no Docker/WSL2).
  3. Ajustar permissões e contexto na pasta de cache/views:
     ```bash
     chmod -R 777 storage bootstrap/cache
     chcon -Rt container_file_t storage bootstrap/cache
     ```

### 3. Instalação do `vendor/` via Container no Bazzite (`--userns=keep-id`)
- **Problema:** Ao rodar `composer install` via container temporário com `-u "$(id -u):$(id -g)"` no Podman *rootless*, o mapeamento de *subuid* impede a criação de diretórios dentro de `vendor/`.
- **Solução:** Utilizar `--userns=keep-id` para preservar o UID do usuário do host:
  ```bash
  podman run --rm --userns=keep-id -v "$(pwd):/var/www/html:Z" -w /var/www/html laravelsail/php83-composer:latest composer install --ignore-platform-reqs
  ```

### 4. Execução do `php artisan` fora do Container (`could not translate host name "pgsql"`)
- **Problema:** Ao rodar comandos Artisan diretamente pelo PHP instalado no Distrobox Ubuntu (fora do container `laravel.test`), o hostname interno `pgsql` não resolve e a porta interna `5432` não está exposta no host.
- **Solução:** Sobrescrever `DB_HOST` e `DB_PORT` na chamada CLI (ou via função `art` no `~/.bashrc`) apontando para o IP local e a porta encaminhada do PostgreSQL:
  ```bash
  art() {
    DB_HOST=127.0.0.1 DB_PORT=5433 php artisan "$@"
  }
  ```

### 5. GitHub Desktop no Windows com Repositório dentro do WSL2
- **Problema:** Ao abrir pastas situadas em `\\wsl.localhost\Ubuntu\...` pelo GitHub Desktop no Windows, o Git bloqueia operações por divergência de proprietário (*dubious ownership*).
- **Solução:** Registrar o caminho como diretório seguro no Git global do Windows:
  ```bash
  git config --global --add safe.directory '%(prefix)///wsl.localhost/Ubuntu/home/genival/projetos/organiza-casal'
  ```

### 6. Localização de Datas, Inputs Brasileiros e UX de Modais
- **Datas em Português:** Além de definir `APP_LOCALE=pt_BR` no `.env`, o `AppServiceProvider::boot()` força `Carbon::setLocale(config('app.locale'))` para garantir a tradução dos meses no Dashboard e no Simulador.
- **Valores com Vírgula e Dias com Zero à Esquerda:** Os Controllers normalizam vírgulas decimais (`2000,62` -> `2000.62`) e removem zeros à esquerda no dia de vencimento (`07` -> `7`) antes da validação, evitando falsos erros de tipo `numeric` e `integer`.
- **Preservação de Formulários:** Os modais utilizam *Named Error Bags* (`validateWithBag`) com `old()` para reabrir automaticamente o modal exato em caso de erro sem perder os dados já digitados.

---

## ⚙️ Automação e Alertas Diários

O sistema conta com um comando Artisan que gera faturas recorrentes do mês atual e seguinte e verifica atrasos, vencimentos próximos (3 dias) e contas variáveis aguardando confirmação de valor:

```bash
php artisan finance:check-bills
```

Para disparar um JSON com o resumo dos alertas para um Webhook externo (como um fluxo do **n8n** integrado ao Telegram/WhatsApp), configure `FINANCE_WEBHOOK_URL` no `.env` e execute com a flag `--notify` (agendado diariamente às `08:00` em `routes/console.php`):

```bash
php artisan finance:check-bills --notify
```