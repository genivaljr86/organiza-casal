# 🏠 OrganizaCasal

Plataforma web **multimodular** desenvolvida em **Laravel 13** e **PostgreSQL** para organização doméstica e financeira de um casal, reunindo **Gestão Financeira e Previsão de Contas**, **Simulador de Impacto Futuro** e **Planejamento Kanban Compartilhado**.

O sistema foi desenhado para resolver problemas práticos que planilhas comuns não atendem bem no dia a dia:
- **Esquecimento de vencimentos:** Alertas visuais automáticos no painel para contas atrasadas e vencendo nos próximos 3 dias, além de rotina agendada diária com suporte a Webhook (ex: n8n / Telegram / WhatsApp).
- **Contas parceladas e categorias editáveis:** Cálculo e geração automática de todas as parcelas futuras com datas seguras (tratando viradas de mês como dia 31 em fevereiro) e categorias financeiras persistidas no banco (`finance_categories`).
- **Contas com valores variáveis (Luz, Água, Cartão):** Lançamentos recorrentes variáveis nascem todo mês com o status `Confirmar Valor` (`needs_review`), lembrando o casal de preencher o valor exato da fatura antes do pagamento.
- **Simulador de impacto futuro desacoplado:** Componente interativo reutilizável (`<x-installment-simulator>`) disponível tanto na tela dedicada de Finanças quanto em modal dentro do Planejamento, permitindo testar compras parceladas ao vivo (sem poluir o orçamento real), visualizar o comprometimento nos próximos 12 meses, escolher a categoria e efetivar o lançamento nas contas reais.
- **Planejamento Kanban & Checklist estilo Google Keep:** Quadros temáticos (ex: *Cozinha*, *Escritório*, *Viagem*) com movimentação entre colunas (*Não Iniciado*, *Em Andamento*, *Concluído*), checklist de subtarefas 100% reativo sem recarregar a página (Alpine.js + Fetch API), links clicáveis encurtados e conversão direta de tarefas concluídas em contas parceladas.
- **Experiência estilo Netflix:** Tela inicial de seleção de perfil para os dois usuários do casal, com edição interna de nome, avatar (foto) e cor de identificação, permitindo filtrar contas e tarefas por `Todas da Casa`, `Minhas + Casa` ou `Só Minhas`.

---

## 🛠️ Stack Tecnológica & Arquitetura

- **Backend:** PHP 8.5 / Laravel 13
- **Banco de Dados:** PostgreSQL
- **Frontend:** Blade Components, Bootstrap 5, Bootstrap Icons e Alpine.js
- **Testes Automatizados:** PHPUnit (`RefreshDatabase`) espelhando a arquitetura modular (`Feature` e `Unit` divididos por `Console`, `Core`, `Finance` e `Planning`)
- **Ambiente Containerizado:** Laravel Sail (Docker no Windows/WSL2 e Podman Compose no Linux/Bazzite)

### Estrutura Modular Completa

O projeto separa o núcleo compartilhado (`Core`), os componentes reutilizáveis de interface (`resources/views/components`), os módulos funcionais (`app/Modules/` e `resources/views/modules/`) e a suíte de testes espelhada (`tests/`):

```text
app/
├── Console/Commands/                   # Rotinas agendadas (ex: finance:check-bills)
├── Core/                               # Recursos compartilhados entre módulos
│   ├── Controllers/                    # Perfis do casal e troca de sessão
│   ├── Models/                         # Profile
│   └── Support/                        # TextFormatter (@linkify seguro contra XSS e com truncamento)
├── Modules/
│   ├── Finance/                        # Módulo 1: Gestão de Contas, Categorias & Simulador
│   │   ├── Controllers/                # BillController, IncomeController, SimulatorController
│   │   ├── Models/                     # Expense, Bill, Income, Category
│   │   └── Services/                   # ExpenseService, IncomeService, ForecastService
│   └── Planning/                       # Módulo 2: Quadros Kanban, Tarefas & Subtarefas Reativas
│       ├── Controllers/                # PlanningController (respostas híbridas Redirect + JSON)
│       ├── Models/                     # Board, Task, TaskSubtask
│       └── Services/                   # PlanningService
└── Providers/
    └── AppServiceProvider.php          # Registro da diretiva Blade @linkify e locale Carbon pt_BR

resources/views/
├── components/                         # Componentes Blade reutilizáveis
│   ├── modal.blade.php                 # Wrapper padronizado de modais Bootstrap 5
│   ├── page-header.blade.php           # Cabeçalho padrão das telas
│   └── installment-simulator.blade.php # Simulador desacoplado (página ou modal)
├── layouts/
│   └── app.blade.php                   # Layout base + helper JS global window.linkifyText()
└── modules/
    ├── finance/                        # Painel de contas, receitas e tela simulator.blade.php
    └── planning/                       # index.blade.php + partials/modals/ (board-create, board-edit, task-create, task-detail, simulator)

tests/
├── Feature/                            # Testes de integração HTTP, comandos e endpoints JSON
│   ├── Console/
│   │   └── CheckBillsCommandTest.php
│   ├── Core/
│   │   └── ProfileTest.php
│   ├── Finance/
│   │   ├── BillManagementTest.php
│   │   ├── IncomeTest.php
│   │   └── SimulatorTest.php
│   └── Planning/
│       └── PlanningBoardTest.php
└── Unit/                               # Testes unitários de modelos, serviços e utilitários
    ├── Core/
    │   └── TextFormatterTest.php
    ├── Finance/
    │   ├── BillTest.php
    │   ├── ExpenseServiceTest.php
    │   ├── ForecastServiceTest.php
    │   ├── IncomeServiceTest.php
    │   └── SimulatorDecoupledTest.php
    └── Planning/
        └── PlanningServiceTest.php
```

---

## ✨ Detalhamento dos Módulos & Decisões de Arquitetura

### 1. Módulo Financeiro (`App\Modules\Finance`)
- **Models & Tabelas:**
  - `Expense` (`finance_expenses`): Contrato base da despesa (`fixed`, `variable` ou `installment`), com `profile_id` (`null` = Compartilhada/Casa, cor `#10b981`), `category`, `base_amount`, `total_installments`, `due_day`, `start_date`, `is_active` e `is_simulation`.
  - `Bill` (`finance_bills`): Ocorrências mensais/parcelas geradas com `installment_number`, `due_date`, `amount`, `status` (`pending`, `needs_review`, `paid`), `paid_at`, `paid_by_profile_id` e accessors `is_overdue`, `is_due_soon`, `installment_label` e `getAmountForScope()`.
  - `Category` (`finance_categories`): Tabela editável criada via migration e populada com 9 categorias padrão (*Moradia*, *Alimentação*, *Cartão de Crédito*, *Transporte*, *Saúde*, *Lazer*, *Eletrônicos*, *Serviços*, *Geral*), mantendo compatibilidade com a coluna `category` em `finance_expenses`.
- **Projeção e Simulador (`ForecastService` & `SimulatorController`):**
  - `ForecastService::getMonthlyProjection(12, $profileId)` calcula mês a mês receitas vigentes, faturas reais, cenários simulados e saldo livre, aplicando divisão 50/50 para itens compartilhados (`profile_id = null`) no escopo `mine_and_house`.
  - `SimulatorController::store()` aceita requisições form tradicionais e JSON (`expectsJson()`), suportando tanto o salvamento como rascunho (`is_simulation = true`) quanto o lançamento direto como conta real (`launch_as_real = true`).
  - `SimulatorController::promote()` efetiva cenários salvos (`is_simulation = false`) e redireciona para `finance.bills.index`.
- **Componente Desacoplado `<x-installment-simulator>`:**
  - Encapsula o seletor de escopo (*Orçamento Total da Casa* vs *Minhas + Casa*), o formulário com escolha de categoria e a tabela de projeção ao vivo em Alpine.js (`installmentSimulator()`).
  - Utiliza `<template x-if="feedbackMessage">` para evitar conflito entre `x-show` e `display: flex !important` do Bootstrap `.alert.d-flex`.
  - Escuta o evento global `open-simulator-with` para pré-preencher descrição, responsável e observações quando aberto a partir de uma tarefa concluída.

### 2. Módulo de Planejamento (`App\Modules\Planning`)
- **Models & Tabelas:**
  - `Board` (`planning_boards`): Quadros temáticos com `title`, `description`, `icon`, `color`, `position`, `is_archived` e accessors de progresso (`total_tasks_count`, `completed_tasks_count`, `progress_percentage`).
  - `Task` (`planning_tasks`): Cartões nas colunas `not_started`, `in_progress` ou `completed`, com `profile_id` (`null` = Casa), `due_date`, `position` e accessors `owner_name`, `owner_color`, `is_overdue` e `status_label`.
  - `TaskSubtask` (`planning_subtasks`): Itens de checklist com `title`, `description`, `is_completed` e `position` 1-based gerenciada pelo `PlanningService`.
- **Arquitetura de Views & Componentização:**
  - A view monolítica `index.blade.php` foi refatorada utilizando `<x-modal>` e partials isolados em `resources/views/modules/planning/partials/modals/` (`board-create`, `board-edit`, `task-create`, `task-detail` e `simulator`).
- **Checklist Reativo Estilo Google Keep (Sem Reload):**
  - Centralizado em `PlanningController` (`storeSubtask`, `updateSubtask`, `toggleSubtask`, `destroySubtask`), retornando JSON (`subtask` serializada com URLs RESTful + `counts` de `total` e `completed`) quando `expectsJson()` é verdadeiro, ou redirecionando com `open_task_id` em fallback HTML.
  - No frontend (`taskSubtaskChecklist()` em `task-detail.blade.php`), a marcação utiliza *Optimistic UI* (atualiza na tela imediatamente e reverte em caso de falha na rede) e sincroniza em tempo real o badge `#task-subtask-badge-{id}` no cartão do quadro Kanban.
- **Conversão de Tarefa Concluída em Conta Parcelada:**
  - No rodapé do modal de detalhes (`task-detail.blade.php`), tarefas com `status === 'completed'` exibem o botão **Simular / Lançar Conta**, que aciona `openTaskSimulator()` para fechar o modal da tarefa, disparar `open-simulator-with` e abrir `#planningSimulatorModal`.

### 3. Utilitários Compartilhados (`App\Core\Support\TextFormatter`)
- **Links Clicáveis Encurtados e Seguros contra XSS:**
  - Backend: `TextFormatter::linkify(?string $text, int $maxUrlLength = 45)` escapa todo HTML com `e()`, converte URLs `http://` e `https://` em `<a target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation()">` (sem capturar pontuação final como vírgula ou ponto), trunca visualmente endereços acima de 45 caracteres com `...` mantendo o `href` e o `title` completos e converte quebras de linha com `nl2br()`. Registrado globalmente via diretiva Blade `@linkify($texto)` no `AppServiceProvider::boot()`.
  - Frontend: `window.linkifyText(text, maxUrlLength = 45)` em `resources/views/layouts/app.blade.php` replica exatamente a mesma regra de sanitização e truncamento para conteúdos dinâmicos renderizados via `x-html` no Alpine.js.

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

## 🧪 Testes Automatizados

A suíte de testes espelha a estrutura modular da aplicação em `tests/Feature/` e `tests/Unit/`:

- **Feature (`tests/Feature/`):**
  - `Console/CheckBillsCommandTest.php`: Rotina agendada `finance:check-bills` e disparo de alertas/webhook.
  - `Core/ProfileTest.php`: Seleção, sessão e edição de perfis do casal.
  - `Finance/BillManagementTest.php`, `IncomeTest.php` e `SimulatorTest.php`: Fluxos completos de despesas, receitas, simulação e efetivação de parcelas.
  - `Planning/PlanningBoardTest.php`: Criação de quadros, movimentação de tarefas e operações JSON sem reload do checklist de subtarefas (`store`, `toggle`, `update`, `destroy`).
- **Unit (`tests/Unit/`):**
  - `Core/TextFormatterTest.php`: Sanitização contra XSS, conversão de URLs em links clicáveis, preservação de quebras de linha e truncamento com reticências (`...`).
  - `Finance/BillTest.php`, `ExpenseServiceTest.php`, `ForecastServiceTest.php`, `IncomeServiceTest.php` e `SimulatorDecoupledTest.php`: Regras de cálculo, geração de parcelas, categorias financeiras (`finance_categories`) e lançamento direto como conta parcelada real.
  - `Planning/PlanningServiceTest.php`: Regras de negócio de quadros, ordenação 1-based de subtarefas e filtros de escopo.

Para executar toda a suíte:
```bash
./vendor/bin/sail artisan test
# Ou no Linux/Bazzite usando a função local:
art test
```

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
  podman run --rm --userns=keep-id -v "$(pwd):/var/www/html:Z" -w /var/www/html laravelsail/php84-composer:latest composer install --ignore-platform-reqs
  ```

### 4. Execução do `php artisan` fora do Container (`could not translate host name "pgsql"`)
- **Problema:** Ao rodar comandos Artisan diretamente pelo PHP instalado no Distrobox Ubuntu (fora do container `laravel.test`), o hostname interno `pgsql` não resolve e a porta interna `5432` não está exposta no host.
- **Solução:** Sobrescrever `DB_HOST` e `DB_PORT` na chamada CLI via função `art` no `~/.bashrc` apontando para o IP local e a porta encaminhada do PostgreSQL:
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