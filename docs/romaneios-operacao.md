# Romaneios de carga — operação e homologação

Implementação de 29/11/2026. Este documento descreve o comportamento entregue e as verificações operacionais restantes. Não representa integração fiscal com CT-e/MDF-e nem comprovação de entrega física ao destinatário.

## Acesso e preparação

- Gestão: `/admin/frota/romaneios`, módulo `frota.romaneios`. Listar/visualizar, criar, editar/submeter/revisar e cancelar correspondem às permissões list/view/create/edit/delete.
- Aprovação: `/admin/frota/romaneios-aprovacoes`, módulo `frota.romaneios-aprovacoes`. List/view para consulta e edit para aprovar/devolver.
- Motorista: `/mobile/romaneios`, módulo `frota.romaneios-recebimentos`. List/view para caixa e leitura, create para recibo explícito e edit para execução/conferência/conclusão.

A migration cadastra os módulos, sem conceder acesso automaticamente. Configure os responsáveis nos níveis de acesso e seus vínculos à empresa/filiais. Criador e autor da submissão não aprovam nem devolvem a própria versão; não há override. O motorista deve ter usuário ativo, participação na empresa e vínculo ao funcionário indicado na movimentação. Preencha os dois endereços fixos antes de submeter. Uma movimentação arquivada não aceita nova confirmação.

## Fluxo

1. Crie o rascunho vinculado à movimentação e selecione o usuário do motorista. Informe destinatário, referência e itens. Quantidades e pesos aceitam ponto decimal e até três casas. **Peso é o peso total daquela linha**, não peso unitário. Volumes são inteiros. Totais calculados no servidor, sem aritmética em float.
2. Submeta. Uma versão imutável preserva carga, veículo, motorista, endereços e SHA-256. O aprovador decide sobre o ID/hash exibidos. Devolução e cancelamento exigem motivo.
3. Aprovação grava decisão e outbox na mesma transação. O processador disponibiliza somente a versão ainda válida. Falha não simula entrega. Mudança de motorista, veículo ou endereço exige revisão e nova aprovação; entrega obsoleta aparece nos detalhes.
4. No PWA, Atualizar romaneios baixa a caixa autorizada para o IndexedDB particionado por usuário/empresa. Abrir a tela/PDF é visualização. O motorista deve confirmar explicitamente o recebimento.
5. Ações são salvas localmente e entram na fila existente. Sem rede, exibem pendência. **Enviar dados** solicita sincronização; apenas resposta do servidor produz recebimento confirmado. UUIDs e unicidades impedem repetição de efeito. Conflitos 409 exigem atualização/triagem, sem sobrescrever versões.
6. Execução depende do recibo confirmado. Conferência registra ressalvas separadas, sem alterar carga aprovada. Conclusão é evento operacional; não certifica entrega física ao destinatário.

Rascunho, aprovação, disponibilização, visualização, recibo e execução têm estados/eventos distintos. Revisar cria novo ciclo e preserva versões/recibos anteriores. Repetir uma operação já confirmada retorna a evidência original, mesmo se o documento posteriormente mudou; isso não revalida nem libera execução da versão cancelada.

## Scheduler, reprocessamento e SLA

Execute o scheduler Laravel a cada minuto (`php artisan schedule:run`) no servidor. Há processamento de outbox a cada minuto e apuração de SLA a cada 30 minutos, com proteção contra sobreposição. Em desenvolvimento, `php artisan schedule:work` mantém o scheduler ativo enquanto o processo estiver aberto.

Comandos manuais:

```text
php artisan romaneios:processar-outbox
php artisan romaneios:processar-outbox --retry-failed
php artisan romaneios:alertar-pendencias
```

A entrega tenta novamente com atraso progressivo e termina em falha após oito tentativas. Investigue a causa antes de reprocessar. Entregas obsoletas requerem revisão, não retry. O histórico registra somente tipo de erro técnico; não copie dados de carga para logs externos.

`ROMANEIO_APPROVAL_SLA_HOURS` e `ROMANEIO_RECEIPT_SLA_HOURS` têm padrão de quatro horas. O painel exibe atrasos e filtros por situação, número, filial de destino, veículo e motorista. Alertas persistidos não se repetem para a mesma versão/fase. Não há envio de e-mail, WhatsApp ou push nesta entrega. Uma pendência retida em aparelho offline não é visível ao servidor até sincronização; o painel não afirma monitorar dados que ainda não recebeu.

## Publicação e preservação

Faça backup conforme a rotina do ambiente e aplique `2026_11_29_170000_create_romaneios.php`, publique o build e habilite scheduler e permissões. A migration é aditiva; não limpa dados operacionais. Distribua o novo service worker e permita a atualização do cache do PWA. Produção precisa HTTPS para service worker/UUID seguro. PDF exige sessão e permissão, usa cache privado/no-store e identifica versão e hash; versões históricas não substituem a atual.

Em rollback, reverta código/rotas e mantenha as tabelas e evidências. **Não execute o down destrutivo depois de emitir romaneios sem um plano de preservação/restauração.** Usuários/funcionários vinculados a evidências têm exclusão restrita por FK. Defina retenção e acesso aos dados de acordo com a política da empresa; não foi criado descarte automático.

## Homologação operacional restante

Validar Android, iOS standalone e WebView usado pela empresa: instalação e atualização do service worker; primeiro download autenticado; reabertura sem rede; confirmação pendente; retorno de conexão e envio manual; erro transitório; revisão/cancelamento enquanto aparelho está offline; fila rejeitada e triagem; troca de usuário/empresa e logout com fila; PDF online; acessibilidade e responsividade. O comportamento específico do WebView depende de cookies, armazenamento e configuração do contêiner. Não há alegação de homologação em aparelhos físicos nesta entrega.

Testes automatizados cobrem transições, segregação, versão/hash, isolamento, recibo idempotente, PDF, SLA e obsolescência. O ensaio de concorrência usa exclusivamente a instância descartável `frota_qa`, via `scripts/test-mysql.ps1 -MysqlBin <pasta-do-mysql> -Filtro Romaneio`; nunca o banco operacional. Registros locais de execução em `storage/app/romaneio-*.log` não são artefatos versionados.
