# Feedback, exceções e auditoria — 2026-11-29

## Diagnóstico

- Layout autenticado não exibia feedback global; havia 60 avisos locais espalhados, e telas como funcionários não mostravam o sucesso retornado pelo backend.
- O middleware `RequestActivityLogger` tinha alias mas não era aplicado. A trait `Auditable` não era utilizada por modelos.
- Dois helpers concorrentes `log_activity` apontavam para tabelas diferentes; o helper carregado pelo Composer ignorava o terceiro argumento (model).
- O controller de auditoria devolvia texto de exceção/linha ao usuário e podia redirecionar repetidamente ao falhar.
- Cadastro/foto de funcionários expunham mensagens internas. Logs de falha recebiam o formulário inteiro, incluindo possíveis senhas.

## Implementação

- `ActionFeedback` no layout autenticado: sucesso, erro, aviso, informação e resumo de validação; mantém erros nos campos. Avisos dispensáveis, acessíveis e visíveis com rolagem. Avisos locais simples substituídos para evitar duplicidade.
- Interceptor do Axios do desktop mostra falhas de rede/HTTP e sucesso de mutações JSON. Não modifica/reenvia solicitações, não converte falha em sucesso e libera o interceptor ao desmontar.
- `RenderApplicationError`: páginas Inertia para 403/404/405/429/500/502/503; 419 com aviso no web e JSON 419 na API; erros internos JSON mantêm status com texto genérico. Falha inesperada em mutação Inertia volta ao formulário com aviso para conferir o registro antes de repetir. A página de erro não consulta menu/banco.
- Exceções continuam reportadas pelo Laravel. Não foram adicionados catches genéricos em cada controller: validação, autorização e transações mantêm seus contratos.
- `AuditRecorder`: um gravador em `audit_logs`, com try/catch e registro de falha no logger. O helper aceita model e todos os pontos legados usam o mesmo gravador.
- Eventos Eloquent created/updated/deleted de modelos da aplicação registram usuário, empresa, rota, modelo/ID, IP e antes/depois em requisições mutáveis autenticadas. Logs não se auditam recursivamente. Heartbeat last_seen não gera alteração de cadastro.
- Middleware web registra resultado das solicitações mutáveis, distinguindo tentativas inválidas de solicitações concluídas. Não armazena corpo nem query string. Auditoria de exceção gerencial mobile preservada.
- Senhas, tokens, códigos de recuperação, biometria e campos pessoais identificáveis ocultados recursivamente, inclusive em JSON serializado; senhas auxiliares não voltam no old_input. Falhas de funcionários não expõem exceção ao usuário.

## Limites explícitos

- Eventos Eloquent não capturam snapshots de mudanças feitas com SQL/Query Builder, `withoutEvents`, jobs ou comandos sem usuário/requisição. Chamadas web em lote recebem registro da solicitação; chamadas explícitas de auditoria existentes foram preservadas. Não representa cobertura detalhada de todas as rotinas de integração.
- Falhas de auditoria não bloqueiam a operação; registradas no logger para diagnóstico. Não há fila/outbox de reenvio nesta alteração.
- Dentro de transação, alteração e evento de modelo são revertidos juntos; a tentativa continua no registro da solicitação. Operações legadas sem transação não receberam atomicidade artificial.
- Portal do cliente/PWA mantêm os feedbacks próprios. Componente central cobre os módulos desktop que utilizam `AuthenticatedLayout` e seus wrappers.
- Não houve migração, reset, commit ou alteração das permissões. Conferência no banco local usou edição sem mudança de valor no tipo Van e tentativa inválida, sem criar dados extras.

## Validação

- Testes funcionais adicionados para cadastro/edição/exclusão, before/after, ator/empresa/rota, validação sem gravação, falha do gravador, redaction, rollback, páginas de erro/JSON, sessão expirada e flash.
- Testes antigos mobile passaram a distinguir a ausência de override dos novos registros comuns de mutações/tentativas negadas.
- Vite isolado nos testes Admin de regras, pois testes de galeria trocam o public_path e não devem depender de manifest de produção para renderizar erros.
- Navegador autenticado: erro de validação, sucesso único, registro das duas solicitações na auditoria e página 404 conferidos.
- Resultado final: 141 testes / 1.165 asserções aprovados; build Vite e diff check aprovados.
