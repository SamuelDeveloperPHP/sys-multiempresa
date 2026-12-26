# Backup e restauração

O sistema copia todo dia o banco e os arquivos enviados pelos usuários, confere a cópia uma vez por semana e avisa por e-mail quando algo falha ou atrasa.

## O que entra e o que não entra

| Entra | Não entra |
|---|---|
| Banco MySQL/MariaDB inteiro, com views e gatilhos | Procedures e functions (o comando avisa se existirem) |
| `storage/app/private`: comprovantes, documentos, modelos 3D | `storage/app/public/leroy_merlin`: fotos do catálogo, que podem ser baixadas de novo |
| `storage/app/public` e `public/assets/image` | O código, que está no GitHub |
| | **O arquivo `.env`** |

Guarde uma cópia do `.env` em um cofre de senhas, fora do servidor. Dois valores dele são indispensáveis:

- `BACKUP_CHAVE`: sem ela a cópia cifrada não abre.
- `APP_KEY`: sem ela não abrem os campos cifrados do banco (segundo fator de acesso, modelos 3D protegidos).

## Ligar no servidor

1. Gere a chave: `php artisan backup:gerar-chave`. Coloque a linha no `.env` e guarde uma cópia fora do servidor.
2. Escolha a pasta em `BACKUP_PASTA`, fora da pasta do sistema e do `public`. Exemplo: `/home/seuuser/backups-gestao`.
3. Configure a cópia externa (abaixo). Uma cópia só no mesmo servidor não protege contra a perda dele.
4. Rode `php artisan config:cache` e faça a primeira cópia: `php artisan backup:executar`.
5. Confira: `php artisan backup:verificar` e `php artisan backup:listar`.

As tarefas automáticas ligam sozinhas com `APP_ENV=production` e dependem do cron do [DEPLOY.md](DEPLOY.md), item 7.

| Tarefa | Quando (São Paulo) |
|---|---|
| `backup:executar` | todo dia, 02:30 |
| `backup:verificar` | domingo, 04:30 |
| `backup:vigiar` | todo dia, 09:00 |

Se o cron parar, nenhuma delas roda e nenhum e-mail sai. Um e-mail de falha também depende do SMTP configurado.

### Cópia externa

Aceita serviços compatíveis com S3 (Amazon S3, Backblaze B2, Cloudflare R2, Wasabi). Crie um espaço **privado** e uma credencial que só acesse esse espaço:

```bash
BACKUP_EXTERNO_DISCO=backup_externo
BACKUP_S3_KEY=...
BACKUP_S3_SECRET=...
BACKUP_S3_REGION=...
BACKUP_S3_BUCKET=...
BACKUP_S3_ENDPOINT=https://...   # vazio na Amazon
```

A cópia externa só funciona com `BACKUP_CHAVE`: nada sai do servidor sem cifra. Se o envio falhar, a cópia local continua valendo e o aviso sai por e-mail.

### Ensaio de restauração

Sem configuração extra, a conferência semanal abre todos os arquivos e compara os hashes. Para também **restaurar de verdade**, crie um banco vazio só para isso, dê acesso ao mesmo usuário do sistema e informe em `BACKUP_BANCO_ENSAIO`. A cada semana o banco é restaurado ali, comparado tabela por tabela e esvaziado.

## Espaço e prazo

- Ficam todas as cópias das últimas 48 horas e a última de cada um dos 7 dias, 4 semanas e 6 meses mais recentes (`BACKUP_MANTER_DIAS`, `_SEMANAS`, `_MESES`).
- O banco vai inteiro em cada cópia. Os arquivos são guardados uma vez só, então a segunda cópia ocupa apenas o que mudou.
- A cópia não começa com menos de 1 GB livre (`BACKUP_ESPACO_MINIMO_MB`).
- Com uma cópia por dia, a perda máxima é de um dia de lançamentos no servidor. O que ainda está na fila do celular do motorista não se perde.

## Restaurar

A restauração **nunca grava por cima** do banco ou das pastas em uso. Ela preenche destinos vazios, e a troca é feita por você depois de conferir.

```bash
# 1. Ver as cópias (use --externo se o servidor foi perdido)
# O nome da cópia usa o horário UTC; a lista mostra o de Brasília ao lado.
php artisan backup:listar

# 2. Parar o sistema, para ninguém lançar dados durante a troca
php artisan down

# 3. Criar no painel da hospedagem um banco NOVO e vazio, com acesso para o usuário do sistema.
#    Restaurar nele e em uma pasta nova:
php artisan backup:restaurar 2026-12-26_023000 --banco=usuario_app_novo --pasta=/home/seuuser/restaurado

# 4. Apontar o .env para o banco novo (DB_DATABASE) e recarregar
php artisan config:cache

# 5. Trocar as pastas, guardando as atuais com outro nome
mv storage/app/private storage/app/private.antes
mv /home/seuuser/restaurado/storage/app/private storage/app/private
# repetir para storage/app/public e public/assets/image, se precisar.
# storage/app/public restaurada não traz as fotos leroy_merlin: mova essa pasta da antiga.

# 6. Conferir login, um veículo, um comprovante e um saldo de estoque. Então liberar:
php artisan up
```

Só apague o banco e as pastas antigas depois de alguns dias de uso normal.

**Servidor perdido:** instale o sistema em outro servidor, recupere o `.env` do cofre e use os mesmos passos com `--externo`.

**Recuperar um arquivo só:** restaure com `--pasta=` e copie o arquivo de lá.

## Quando chegar um aviso

| Aviso | O que fazer |
|---|---|
| O backup FALHOU | Rode `php artisan backup:executar` e leia a mensagem. Causas comuns: disco cheio, pasta sem permissão, banco fora do ar. |
| Backup feito, mas com problema | A cópia local vale. Confira a credencial e o espaço do serviço externo. |
| A conferência FALHOU | Rode `php artisan backup:executar` e depois `backup:verificar`. Se repetir, confira o disco e use a cópia externa: `backup:verificar --externo`. |
| O backup está atrasado | Confira se o cron está rodando: `php artisan schedule:list` e os cron jobs do painel. |
| "outra BACKUP_CHAVE" | A chave do `.env` mudou. As cópias antigas só abrem com a chave antiga. |
