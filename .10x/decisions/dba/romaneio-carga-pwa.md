# Dados de romaneios — 29/11/2026

Migration aditiva `2026_11_29_170000_create_romaneios`: identidade por empresa, versões JSON imutáveis, decisões únicas por versão, destinatários, recibos únicos versão/usuário e empresa/UUID, eventos e outbox única por versão. FKs com exclusão restrita preservam referências. Módulos cadastrados sem concessões. Aplicada localmente sem alterar cadastros existentes.

Locks pessimistas por romaneio, optimistic lock no desktop e unicidades protegem transições; aprovação+outbox e entrega+destinatário são transacionais. Recebimento verifica movimentação bloqueada e versão vigente. Histórico de recibo continua válido como evidência mesmo após cancelamento, mas não autoriza nova execução. Retries retornam evidência sem duplicação. JSON canônico independente da ordenação interna MySQL mantém SHA-256 reprodutível.

MySQL real testado somente por executor com instância descartável `frota_qa`: 13 testes, 161 asserções, incluindo processos independentes disputando aprovação/recibo/cancelamento. Nenhum teste de truncamento operou no banco local. Rollback operacional deve manter tabelas/evidências; não executar down destrutivo após emissão. Consultar runbook para retenção, backups e comandos.
