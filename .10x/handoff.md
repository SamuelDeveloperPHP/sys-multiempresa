# Handoff

## Condutor atual único — 30/11/2026

Removidos campo e preview de condutor de destino dos formulários de movimentação. Backend deixa de aceitar esse campo nas novas gravações, preservando coluna e dados antigos. Listagens e romaneios priorizam `id_funcionario`, com fallback legado quando ausente. Testes de criação/edição e autorização/snapshot de romaneio aprovados: 26 / 252; build e ambos os formulários conferidos no navegador. Página do usuário não foi recarregada para preservar eventuais alterações não salvas.

## Entrega 2026-11-30 — Contexto operacional global

Empresa/filial agora controla dashboard, consultas e CRUD; movimentações pertencem ao destino. Ver `docs/contexto-operacional.md` e `decisions/sde/contexto-operacional.md`. Regressão PHP 187 / 1.743, MySQL 9 / 121, frontend 10 e build aprovados. Navegador confirmou filial versus consolidado e retornou à Filial 1. Migration de pneus aplicada; sem grants automáticos, commits ou reset. Falta homologação offline em dispositivo físico.

Verificação final de seletores legados e 2FA: 24 / 313 aprovados. Os campos de filial de veículos, funcionários e destino das movimentações iniciam com a filial ativa; build final atualizado. A sessão expirou na última revisão visual de formulário e exige novo 2FA para continuar navegando.

Revisão visual concluída após novo 2FA: funcionário, veículo e destino de movimentação preenchidos com a Filial 2 ativa; listagem de movimentações restrita aos dois veículos dessa filial. Sem salvar registros ou trocar o contexto escolhido pelo usuário. Cadastro de funcionário aberto pelo usuário preservado.


## Entrega 2026-11-30 — Administrar empresas e filiais de usuários

Atendido o pedido atual: UserForm de criar/editar inclui filiais por empresa. UserBranchAccess valida e sincroniza na transação da conta, preservando papéis/links externos e limitando administradores locais às próprias filiais. Super Admin usa o escopo global já existente, sem bypass operacional. Regressão 178 testes / 1.622 asserções; frontend 10; build e navegador aprovados. Página de edição do Master aberta com as três filiais desmarcadas, nenhuma alteração real salva. O antigo script privado repair-master-branches.php foi removido sem executar; a proposta de grant não foi aplicada. Configurar os vínculos pelo novo formulário conforme escolha explícita do responsável. Sem migration/commit/push/merge.

## Entrega 2026-11-30 — Seletor e filtros corrigidos

Concluído o pedido mais recente: `/companies/select` mostra catálogo de filiais já consultável conforme permissões, sinalizando vínculo para seleção; empresa sem filial é opção explícita. Validação de troca não herda CompanyScope da empresa anterior. Sem autoseleção de filial obrigatória; endpoints antigos permitem limpar contexto e a rota antiga redireciona ao seletor unificado. Filtros Todos/sem filial/filial específica em funcionários, veículos, movimentações e romaneios. 173 testes / 1.564 asserções, frontend 10, build e navegador aprovados. A referência do ambiente não é filtro global automático; texto da interface e guia esclarecem. O Master segue sem vínculos, nenhum grant feito. A aba do seletor ficou aberta como entrega. Ver `docs/empresas-filiais.md` e `decisions/sde/seletor-empresa-filiais.md`.

## Pendente — vínculo do Master às filiais em Movimentações

Diagnóstico confirmado: conta 1 sem obra_user; movimentações do veículo 2 nas filiais 1/1. Reparo local às filiais 1,2,3 da Empresa 1 preparado em storage/app/repair-master-branches.php, mas **rejeitado pela revisão automática por exigir autorização explícita para ampliar esses três vínculos**. Não executado. Aguardar resposta do usuário à pergunta de aprovação; não contornar com bypass. Testes funcionais (11 / 92) aprovados, incluindo CRUD com vínculo e isolamento entre empresas. Após aprovação, executar script guardado, verificar edição no navegador sem modificar movimentações e remover o script privado temporário.

## Correção 2026-11-30 — Master na gestão de usuários

QA confirmou uso de Administrador Master. Auditoria demonstrou admin.users.edit negado por módulos legados inativos; ModuleAccess passa a priorizar o módulo funcional mapeado e mantém a habilidade específica. Testes CRUD e negativas passaram, editor do Master abriu no navegador. Sem mudança de permissões/cadastros. Romaneios tem falta de grants separada e a conta não possui filiais vinculadas; não conceder acesso global por inferência. Registro em `decisions/sde/master-acesso-usuarios.md`.

## Entrega 2026-11-29 — Implementação de romaneios

Usuário aprovou seguir backlog; código implementado e migration aplicada localmente. Ver `decisions/sde/romaneio-carga-pwa.md`, `decisions/dba/romaneio-carga-pwa.md` e `docs/romaneios-operacao.md`. Gestão `/admin/frota/romaneios`, aprovação em rota separada e PWA `/mobile/romaneios`. Sem concessões automáticas; master atualmente recebe 403 até configurar perfis. Scheduler precisa estar ativo para disponibilização e SLA. Evidências automatizadas no status; PWA/WebView em aparelhos e revisão visual autenticada permanecem pendentes. Não há implantação em produção, push/fiscal/assinatura nem commit. Alterações anteriores do workspace preservadas.

## Entrega 2026-11-29 — Movimentações e romaneio

Movimentações com origem/destino estruturados, snapshots históricos e Leaflet/OSRM; migration aditiva aplicada ao banco local, sem reset. Consulta de mapas autenticada e protegida; erro do provedor permite salvar endereços sem rota. Geometria só do backend e preview expirada gera validação. Validação: 151 testes / 1.235 asserções e seis testes frontend, build e navegador com rota pública real aprovados. Documentação de produção: `docs/movimentacoes-mapas.md`. Planejamento solicitado: `docs/backlog-romaneio-carga-pwa.md`; próxima etapa do romaneio é refinar política/ROM-001, não há código de romaneio nesta entrega. Configuração TLS local por `.env` e CA em storage privado não deve ser copiada como configuração universal. Não houve commit/push/merge.

## Entrega 2026-11-29 — Feedback e auditoria

Concluída revisão e correção das mensagens desktop, páginas de erro e auditoria de mutações autenticadas. Ver `decisions/sde/feedback-erros-auditoria.md` para diagnóstico, implementação, limites e evidências. Validado com 141 testes / 1.165 asserções, build e navegador (validação, sucesso, histórico e 404). Sem commit solicitado; preservadas alterações anteriores. Pontos para continuidade: snapshots de alterações via SQL/Query Builder e rotinas em background exigem instrumentação explícita se desejada; indisponibilidade de auditoria é registrada no logger e não possui reenvio automático.

## Estado atual

`FRT-000` a `FRT-004` estão concluídos. Checklists agora possuem contrato canônico, validação de completude, versão e snapshot histórico, com obrigatoriedade/criticidade explícitas e saneamento local idempotente. O plano atualizado está em `.10x/decisions/senior-engineer/frota-correcoes-backlog.md`.

## Próxima implementação recomendada

1. `FRT-005`: consolidar a máquina de estados e a concorrência do diário de bordo.
2. Em seguida, corrigir locações sobrepostas (`FRT-006`) e o estado transacional de pneus (`FRT-007`).

## Arquivos críticos

- `app/Http/Middleware/ModuleAccess.php`
- `app/Providers/AppServiceProvider.php`
- `routes/web.php`
- `app/Http/Controllers/Mobile/Api/MobileApiController.php`
- `app/Policies/Frota/Concerns/AuthorizesMobileOwnership.php`
- `app/Policies/Frota/VeiculoAbastecimentoPolicy.php`
- `app/Policies/Frota/VeiculoDiarioBordoPolicy.php`
- `app/Policies/Frota/VeiculoChecklistServicoPolicy.php`
- `app/Http/Controllers/Admin/Frota/VeiculoController.php`
- `app/Http/Controllers/Admin/Frota/VeiculoLocacaoController.php`
- `app/Http/Controllers/Admin/Frota/VeiculoChecklistServicoController.php`
- `app/Services/Frota/ChecklistExecutionContract.php`
- `app/Services/Frota/NormalizarContratoChecklist.php`
- `app/Services/Frota/ChecklistSubmission.php`
- `app/Services/Frota/VersionarChecklistsLegados.php`
- `app/Console/Commands/NormalizarContratoChecklistFrota.php`
- `app/Console/Commands/VersionarChecklistsFrota.php`
- `resources/js/Pages/Admin/Frota/ChecklistExecucoes/Show.jsx`
- `app/Services/Frota/CicloAbertoService.php`
- `app/Services/Frota/DiagnosticoIntegridadeFrota.php`
- `app/Console/Commands/DiagnosticarIntegridadeFrota.php`
- `app/Http/Requests/Mobile/*Checklist*`
- `app/Http/Requests/Mobile/*Diario*`
- `tests/Feature/Frota/AdminFrotaTestCase.php`
- `tests/Feature/Frota/ModuleAccessAuthorizationTest.php`
- `tests/Feature/Frota/ChecklistExecutionContractTest.php`
- `tests/Feature/Mobile/MobileOwnershipAuthorizationTest.php`

## Verificação obrigatória

Manter os testes mobile e a suíte Admin. Ao alterar policies, preservar a diferença entre autoria e permissão explícita e a auditoria de overrides. Executar `php artisan frota:diagnosticar-integridade --json` antes/depois de qualquer saneamento. Para checklists, usar `frota:normalizar-checklists` e `frota:versionar-checklists` como dry-run antes de `--execute`. Não inferir criticidade de `tipo_itens`: esse campo representa `km/hr`. Em CI, usar `--fail-on-issues` quando a invariante correspondente já estiver corrigida.

## Histórico

- 2026-10-28: correção P1 do estoque concluída e validada.
- 2026-10-29: revisão sênior de Frota concluída, com 9 grupos P1 e 8 P2.
- 2026-10-29: `FRT-000` concluído; 61 testes e 203 asserções aprovados.
- 2026-10-29: `FRT-001` concluído; 92 rotas mutáveis protegidas e 64 testes aprovados.
- 2026-10-30: `FRT-002` concluído; ownership mobile e exceção gerencial auditada, com 70 testes aprovados.
- 2026-10-30: `FRT-003` concluído; contrato canônico de checklist, backfill idempotente e ficha Admin, com 73 testes aprovados.
- 2026-10-30: `FRT-004` concluído; completude, snapshot, criticidade e versionamento histórico dos checklists.


## 2026-11-27 — Cadastros para demonstração

Ver `decisions/sde/cadastros-demonstracao.md` e `decisions/dba/cadastros-demonstracao.md`. Reset completo do banco local autorizado, preservando empresas, usuários e permissões. Validar IDs 1–3 e 1–21, distribuição 7/7/7, estoque e frota vazios. Backup privado integral fora do Git. Nenhum commit solicitado nesta etapa.
# Frota demonstrativa — 2026-11-29

Concluída no banco local empresa 1: sete veículos, três históricos por módulo operacional, pneus e estoque conciliados, documentação e depreciação. Comando aditivo `php artisan demo:popular-frota --company=1 --execute`, sem apagar dados e com backup privado; repetir preserva cenário existente. Veículos seguem o tema claro de cadastros. Validação: 20 testes / 447 asserções, diagnóstico sem inconsistências, conferência no navegador. Ver `.10x/decisions/sde/frota-demonstracao.md`.

