# Checklist de Deploy — sys-multiempresa

Este documento lista o que **VOCÊ** (devops/infra) precisa fazer no servidor de produção. Os itens de **código** já foram resolvidos no repositório.

> Revisado em 09/12/2026 para a `main` em `603f700` (PRs #3 a #15). Em hospedagem sem `composer`/`npm` no servidor (cPanel), siga também o [DEPLOY-CPANEL.md](DEPLOY-CPANEL.md).

## ✅ Bloqueadores resolvidos no código

- [x] **DOMPurify** instalado e aplicado em todos `dangerouslySetInnerHTML` (17 arquivos)
- [x] **FormRequests** com validação rigorosa em todos endpoints `/api/mobile/*`
- [x] **Filtro `company_id` defensivo** em todos os endpoints mobile + verificação de ownership do veículo
- [x] **Rate limiting**: `/api/mobile/*` (120 req/min) + `/login` (5 tentativas/min/IP)
- [x] **Sanitização de label** na paginação (`safeLabel`)
- [x] **Service Worker** funcionando com path rewrite (HTTPS necessário)

## 🔴 Bloqueadores que dependem de infra

### 1. HTTPS obrigatório

> O Service Worker e o PWA **não funcionam** em HTTP. Sem isso o motorista não tem offline.

Opções:
- **Let's Encrypt** + Certbot (gratuito) no nginx/Apache
- **Cloudflare** SSL flexible/full
- **AWS ACM** se estiver na AWS
- Hospedagem que já entregue HTTPS (Forge, Vapor, Cloudways…)

Teste: `curl -I https://seu-host.com.br` → deve responder `HTTP/2 200`.

### 2. `.env` de produção

```bash
# === Obrigatório em prod ===
APP_NAME="Gestão de Ativos"
APP_ENV=production
APP_KEY=base64:...           # se vazio, rode `php artisan key:generate`
                             # NÃO troque depois: ela abre os modelos 3D protegidos. Se precisar trocar,
                             # ponha a antiga em APP_PREVIOUS_KEYS
APP_DEBUG=false              # ⚠️ NUNCA true em prod
APP_URL=https://seu-host.com.br

LOG_CHANNEL=daily
LOG_LEVEL=warning            # info gera log demais; debug expõe queries

# === Sessão (PWA + HTTPS) ===
SESSION_DRIVER=database
SESSION_LIFETIME=43200       # 30 dias (igual ao .env.production.example). Com sessão
                             # curta, a sincronização do app para (erro 419) quando
                             # ela expira, e os registros ficam na fila até um novo login
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true   # ⚠️ HTTPS only
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax        # 'strict' quebra OAuth/redirects; lax é seguro
SESSION_DOMAIN=.seu-host.com.br  # se usar subdomínios

# === DB ===
DB_CONNECTION=mysql
DB_HOST=...
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

# === Cache/Queue ===
CACHE_STORE=database         # ou redis em alto volume
QUEUE_CONNECTION=database    # ou redis
BROADCAST_CONNECTION=null

# === Email (alertas de frota) ===
MAIL_MAILER=smtp
MAIL_HOST=smtp.office365.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=naoresponda@empresa.com.br
MAIL_FROM_NAME="${APP_NAME}"
FROTA_ALERTAS_EMAIL=frota@empresa.com.br,manutencao@empresa.com.br  # quem recebe os alertas (separar por vírgula)

# === Mapas de movimentação (Frota) ===
# ⚠️ Fora do ambiente local, se ficarem vazias, a busca de endereço e o
# cálculo de rota ficam DESLIGADOS na tela de movimentações (o mapa abre,
# mas sem esses dois recursos). Use serviços compatíveis com Nominatim e OSRM:
# próprios ou contratados. Os públicos do OpenStreetMap têm limite de uso.
FROTA_GEOCODER_URL=https://...   # compatível com Nominatim
FROTA_ROUTER_URL=https://...     # compatível com OSRM
# Opcionais (já têm padrão):
# FROTA_TILE_URL=https://tile.openstreetmap.org/{z}/{x}/{y}.png
# FROTA_TILE_ATTRIBUTION="© OpenStreetMap contributors"
# FROTA_MAPS_USER_AGENT="GestaoFrotas/1.0 (+https://seu-host.com.br)"

# === Romaneios (opcional) ===
# Horas até o romaneio parado gerar alerta no painel (padrão 4).
# ROMANEIO_APPROVAL_SLA_HOURS=4   # parado "em aprovação"
# ROMANEIO_RECEIPT_SLA_HOURS=4    # aprovado/disponibilizado e o motorista não recebeu

# === Backup (docs/backup-restauracao.md) ===
BACKUP_CHAVE=...                 # `php artisan backup:gerar-chave`. ⚠️ Guarde uma cópia fora do servidor
BACKUP_PASTA=/home/seuuser/backups-gestao   # fora da pasta do sistema
BACKUP_AVISOS_EMAIL=ti@empresa.com.br
BACKUP_EXTERNO_DISCO=backup_externo         # + BACKUP_S3_*; sem isto a cópia fica só no servidor

```

### 3. Permissões de arquivo

```bash
sudo chown -R www-data:www-data /var/www/sys-multiempresa
sudo chmod -R 755 /var/www/sys-multiempresa
sudo chmod -R 775 /var/www/sys-multiempresa/storage
sudo chmod -R 775 /var/www/sys-multiempresa/bootstrap/cache
```

Anexos privados de funcionários e veículos são gravados em
`storage/app/private/public/uploads`; mantenha essa pasta fora do document root.

### 4. Migrations + backup

```bash
# 1. Backup ANTES de tudo
mysqldump -u USER -p NOME_BANCO > backup_$(date +%Y%m%d_%H%M%S).sql

# 2. Ver o que vai rodar
php artisan migrate:status --pending

# 3. Migrations
php artisan migrate --force

# 4. Seeds de módulos/permissões (só na primeira instalação)
php artisan db:seed --class=ModulesPermissionsSeeder --force
```

**Ensaie antes, na sua máquina, com a cópia do passo 1.** O comando restaura a cópia em um banco descartável, atualiza, volta atrás, atualiza de novo, confere se alguma tabela perdeu linhas, mostra os problemas nos dados de pneus e apaga o banco descartável. Use a pasta `bin` do mesmo tipo de banco do servidor (MySQL ou MariaDB):

```powershell
powershell -ExecutionPolicy Bypass -File scripts/test-mysql.ps1 -MysqlBin 'C:\wamp64\bin\mariadb\mariadb11.4.9\bin' -Copia 'C:\copias\backup.sql'
```

O arquivo da cópia tem dados pessoais: guarde fora do projeto e apague quando terminar.

Da versão de 24/11/2026 (`d65e85e`) até 28/12/2026 entraram 18 migrations. Quantas rodam depende da versão que está no servidor; o passo 2 mostra a lista. Atenção a estas:

- `2026_11_29_130000_renomear_rotulos_de_obras_para_filiais`: troca "Obra/Obras" por "Filial/Filiais" nos nomes do menu. O `migrate:rollback` **não desfaz** essa troca; só o backup volta o texto antigo.
- `2026_11_29_150000_add_enderecos_rotas_movimentacoes`: o menu "Locações" passa a se chamar "Movimentações".
- `2026_11_29_170000_create_romaneios` e `2026_12_07_100001_create_frota_defeitos_3d_modules`: criam módulos novos **sem permissão para ninguém**. Veja o item 5.

### 5. Liberar os módulos novos (permissões)

O acesso é sempre por permissão explícita: usuário + empresa + módulo + ação (listar, ver, criar, editar, excluir). Não há exceção nem para o Master. Quando as migrations abaixo rodarem pela primeira vez, libere o acesso em **Usuários → Permissões**, empresa por empresa:

| Módulo | Quem precisa | Criado por |
|---|---|---|
| Romaneios de carga | quem monta os romaneios | `2026_11_29_170000_create_romaneios` |
| Aprovação de romaneios | quem aprova | `2026_11_29_170000_create_romaneios` |
| Romaneios do motorista (PWA) | **cada motorista**: listar, ver, criar e editar | `2026_11_29_170000_create_romaneios` |
| Defeitos 3D | equipe de frota/manutenção | `2026_12_07_100001_create_frota_defeitos_3d_modules` |
| Modelos 3D | quem cadastra os modelos 3D | `2026_12_07_100001_create_frota_defeitos_3d_modules` |

Para o romaneio aparecer no celular, o usuário do motorista também precisa:

- estar ativo e ser do tipo motorista, administrador, gerente ou Master;
- estar ligado à empresa da movimentação;
- estar ligado ao cadastro de funcionário que consta na movimentação.

### 6. Build de produção

> Sem `composer`/`npm` no servidor, gere o pacote na sua máquina com `scripts/deploy-build.ps1` ([DEPLOY-CPANEL.md](DEPLOY-CPANEL.md)). O script roda `composer install --no-dev` na pasta onde é executado e tira o PHPUnit dela; depois do build, rode `composer install` de novo para voltar a rodar os testes.

Antes de cada deploy, rode `composer audit`. O alerta do `tecnickcom/tcpdf` é conhecido: ele vem do `hadder/nfse-nacional`, que nenhuma tela usa. Se aparecer qualquer outro, atualize o pacote e rode os testes antes de subir.

```bash
# Frontend
npm ci                  # sem --omit=dev: o build usa pacotes de desenvolvimento
npm run build           # gera public/build/ com SW

# Backend (caches)
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

⚠️ **Toda vez que você der pull de código novo, refaça:**
```bash
php artisan config:clear && php artisan route:clear && php artisan view:clear
npm ci && npm run build
php artisan config:cache && php artisan route:cache
```

### 7. Cron (obrigatório)

> ⚠️ Sem este cron, **o romaneio aprovado nunca chega ao celular do motorista**: ele fica parado em "aprovado". Só a tarefa `romaneios:processar-outbox` faz essa entrega, e ela só roda pelo cron.

Adicionar no crontab do `www-data`:

```cron
* * * * * cd /var/www/sys-multiempresa && php artisan schedule:run >> /dev/null 2>&1
```

O que esse cron executa (`routes/console.php`):

| Tarefa | Quando | Para que serve |
|---|---|---|
| `romaneios:processar-outbox` | a cada minuto | entrega o romaneio aprovado ao motorista |
| `romaneios:alertar-pendencias` | a cada 30 min | alerta no painel romaneio parado além do prazo (`ROMANEIO_*_SLA_HOURS`) |
| `frota:alertar-preventivas` | todo dia, 08:00 (SP) | e-mail de preventivas vencidas para `FROTA_ALERTAS_EMAIL` |
| `frota:calcular-depreciacao` | dia 1, 03:00 (SP) | registro mensal da depreciação |
| `frota:alertar-pneus` | todo dia, 07:00 (SP) | avalia os pneus de cada empresa e avisa por e-mail o que é novo; às segundas, manda o resumo do que segue aberto |
| `frota:alertar-pneus --reprocessar` | de hora em hora | tenta de novo os e-mails de pneus que falharam nas últimas 48 h, até 5 vezes |
| `frota:alertar-defeitos` | a cada 5 min | e-mail de defeito 3D crítico, perto do prazo e fora do prazo ([guia](defeitos-3d.md)) |
| `frota:alertar-defeitos --resumo` | segunda, 07:00 (SP) | lembra os defeitos que seguem fora do prazo |
| `backup:executar` | todo dia, 02:30 (SP) | cópia do banco e dos arquivos ([guia](backup-restauracao.md)) |
| `backup:verificar` | domingo, 04:30 (SP) | confere se a cópia abre e restaura |
| `backup:vigiar` | todo dia, 09:00 (SP) | e-mail se a cópia estiver atrasada |
| `erros:limpar` | todo dia, 03:40 (SP) | apaga do registro de erros o que passou de 90 dias |
| `saude:vigiar` | a cada 5 min | e-mail de problema crítico que persiste por 10 min, e quando ele se resolve |

Confira com `php artisan schedule:list`.

**Alertas de pneus.** Ficam em Pneus > Alertas. As regras (sulco, prazo de inspeção, idade pelo DOT, limite de recapagens, pressão e estoque mínimo por medida) são de cada empresa, em Pneus > Regras. Sem regra salva, valem os padrões de `config/frota_pneus.php`. Os e-mails vão para os endereços das regras; sem eles, para os administradores ativos e o e-mail da empresa; por último, para `FROTA_ALERTAS_EMAIL`. Antes de liberar, confira:

```bash
php artisan frota:alertar-pneus --dry-run --empresa=1   # mostra os alertas sem gravar nem enviar
php artisan frota:alertar-pneus --teste --empresa=1     # envia um e-mail de teste
```

**Dados de pneus.** Depois da primeira migração em um banco com histórico, rode `php artisan frota:reconciliar-pneus`. Ele só mostra os dados que se contradizem, os mesmos de Pneus > Diagnóstico. Para corrigir pelo servidor, faça uma cópia do banco e use `--empresa=1 --aplicar`. O passo a passo de atendimento está em `docs/pneus-suporte.md`.

**Painel de saúde.** Fica em Configurações do Sistema > Saúde do sistema: banco, agendador, backup, disco, romaneios, fila, pastas e configuração. Só o Administrador Master entra, e ele precisa da permissão "listar" do módulo "Saúde do sistema" (tela de permissões de usuários). Os limites estão em `config/saude.php`. Os e-mails vão para os mesmos destinatários do backup.

**Registro de erros.** Fica em Configurações do Sistema > Erros do sistema, também só para o Administrador Master com a permissão do módulo. Junta os erros do servidor, das tarefas agendadas, do painel e do app do motorista, inclusive os que aconteceram sem rede. O mesmo problema aparece uma vez, com a contagem, a tela, a empresa e o usuário. O texto passa por uma limpeza que tira CPF, telefone, e-mail, placa, senhas e valores gravados no banco. Os registros são apagados depois de 90 dias (`ERROS_MANTER_DIAS`). `ERROS_ATIVO=false` desliga.

**Monitor externo (recomendado).** Com o cron parado, nenhum e-mail sai. Para ser avisado mesmo assim, defina um segredo de pelo menos 32 caracteres e cadastre o endereço em um monitor de fora do servidor (UptimeRobot, por exemplo):

```bash
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'   # coloque em SAUDE_TOKEN
```

O endereço é `https://seu-host.com.br/saude/<SAUDE_TOKEN>`. Ele responde 200 quando está tudo bem e 503 quando há problema crítico, dizendo só o nome da verificação. Consulte a cada 5 minutos.

### 8. Supervisor (queue worker) — opcional mas recomendado

`/etc/supervisor/conf.d/app-queue.conf`:
```ini
[program:app-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/sys-multiempresa/artisan queue:work database --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/app-queue.log
```

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start app-queue:*
```

## 🟡 Recomendações importantes (pós-deploy inicial)

### Conflitos de sincronização

Quando o motorista edita sem rede um registro que o painel (ou outro aparelho dele) também mudou, o servidor compara os dois campo a campo:

- campos diferentes: as duas mudanças ficam;
- o mesmo campo com valores diferentes: o servidor recusa com 409 e o app pede ao motorista que escolha qual vale. Quantidade, preço e total são decididos juntos;
- exclusão de um registro que mudou: o app mostra o que mudou e pergunta se exclui mesmo.

Vale para abastecimentos, diário de bordo e checklists. Não há migração. Aparelhos com a versão antiga do app continuam gravando por cima até receberem a nova. O valor substituído fica na auditoria (`conflito_sincronizacao_resolvido` marca a decisão).

### Monitoramento

- **Sentry** (`composer require sentry/sentry-laravel`) para erros do backend
- **Sentry Browser SDK** para erros do PWA no celular dos motoristas
- **UptimeRobot** ou similar para health-check `/up`

### Logs do PWA no celular

Como inspecionar logs do motorista em campo:
1. Habilitar **chrome://inspect** via USB
2. Ou implementar endpoint `/api/mobile/client-error` que recebe POST do front em erros

## 🚀 Roteiro de subida (primeira vez)

```bash
# 1. Clone/pull
git clone REPO /var/www/sys-multiempresa
cd /var/www/sys-multiempresa
git checkout main

# 2. PHP deps
composer install --optimize-autoloader --no-dev

# 3. .env (copiar do exemplo + editar conforme item 2 acima)
cp .env.example .env
nano .env
php artisan key:generate

# 4. Permissões
sudo chown -R www-data:www-data .
sudo chmod -R 775 storage bootstrap/cache

# 5. Migrations + seeds
php artisan migrate --force
php artisan db:seed --class=ModulesPermissionsSeeder --force

# 6. Cria super_admin inicial (via tinker)
php artisan tinker
> User::create([
>   'name' => 'Samuel Melo',
>   'email' => 'usuario@empresa.com.br',
>   'password' => Hash::make('senha_forte_aqui'),
>   'type' => 'super_admin',
>   'is_active' => 1,
>   'email_verified_at' => now(),
> ]);

# 7. Liberar os módulos para os usuários (item 5 acima)

# 8. Build front + cache backend
npm ci
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 9. Cron (obrigatório) + queue worker (itens 7 e 8 acima)

# 10. Configurar nginx/Apache com HTTPS apontando para public/
```

## 📋 Smoke tests pós-deploy

```bash
# Health-check
curl -I https://seu-host.com.br/up
# → HTTP/2 200

# Login funciona
curl -X POST https://seu-host.com.br/login \
  -d "email=samuel.melo@..&password=..&_token=..."

# Mobile API responde (depois de logado, com cookie de sessão)
curl https://seu-host.com.br/api/mobile/ping -b "laravel_session=..."
# → {"ok":true,...}

# SW carrega corretamente
curl -I https://seu-host.com.br/sw.js
# → Content-Type: application/javascript
# → Service-Worker-Allowed: /

# Manifest
curl https://seu-host.com.br/manifest.webmanifest
# → JSON do manifest

# Animação do Pátio na página inicial
curl -I https://seu-host.com.br/godot/patio/index.wasm
# → Content-Type: application/wasm
# (No Apache, se vier outro tipo: AddType application/wasm .wasm no public/.htaccess)

# Agendador (no servidor)
php artisan schedule:list
# → as tarefas do item 7
php artisan saude:vigiar --sem-aviso
# → situação de cada verificação

# Backup (no servidor)
php artisan backup:executar && php artisan backup:verificar

# Lighthouse PWA audit
# Chrome DevTools → Lighthouse → PWA category
# → score > 90
```

## 🆘 Rollback

Se algo der errado após deploy:

```bash
# 1. Reverter as migrations (se for o caso). Precisa ser antes do código: sem os arquivos delas, o Laravel não as desfaz
php artisan migrate:rollback --force
# (desfaz a última atualização inteira e apaga o que já foi registrado nas tabelas e colunas novas)
# (não desfaz a troca de "Obras" por "Filiais" no menu — só o backup volta)

# 2. Voltar o código para a versão que estava no ar
git reset --hard VERSAO_ANTERIOR
composer install --no-dev
npm ci && npm run build

# 3. Caches
php artisan config:cache && php artisan route:cache

# 4. Se DB corrompeu, restaurar backup
mysql -u USER -p NOME_BANCO < backup_YYYYMMDD_HHMMSS.sql
```

## 📱 Roteiro para motoristas (entregar junto)

1. Abra `https://seu-host.com.br/m` no navegador do celular
2. Logue com seu e-mail e senha
3. Aceite o banner **"Instalar aplicativo no celular"** (Android Chrome) ou:
   - **iOS Safari**: Compartilhar → Adicionar à Tela de Início
4. O ícone do aplicativo aparece na tela inicial — abra por aí
5. Funciona offline após o primeiro carregamento
6. Use o botão ☁️ Sincronizar no menu (☰) quando voltar a ter internet
7. Depois de cada atualização do sistema, a tela recarrega sozinha uma vez quando o app estiver com internet. É normal: é o app pegando a versão nova
