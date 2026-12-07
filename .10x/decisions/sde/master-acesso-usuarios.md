# Bloqueio do Master na gestão de usuários — 30/11/2026

Relato: QA na conta Administrador Master (usuário confirmou a identidade) não consegue cadastrar/editar. Diagnóstico somente leitura no banco local: conta ativa super_admin, empresa 1 ativa, permissões list/view/create/edit/delete existentes em 86 módulos; nenhuma filial vinculada; módulos novos de romaneios e canal mobile ainda sem grants. Auditoria recente mostrou access_denied_no_module em admin.users.edit.

Causa do bloqueio em Usuários: módulos legados inativos específicos de store/edit/update/show/destroy tinham precedência sobre o módulo funcional admin.users.index, ativo e autorizado. A navegação mostrava os botões pelo módulo funcional, mas o middleware bloqueava a ação pelo cadastro legado.

Correção em ModuleAccess: aliases funcionais explícitos têm precedência sobre registros de ações individuais; admin.users.* resolve admin.users.index, preservando o domínio separado admin.users.permissions.*. A habilidade create/edit/delete continua exigida. Não há bypass super_admin, ativação global de módulos, concessão automática, alteração de senha/2FA ou mudança de dados do usuário.

Testes específicos: 11 testes / 217 asserções aprovados (gestão de usuários e matriz de autorização Frota). Novos cenários exercitam criação/edição/exclusão com ações legadas inativas, bloqueio de usuário somente leitura e bloqueio do módulo funcional inativo mesmo com grants legados. Navegador autenticado no Master abriu a própria edição sem 403; não foi submetida alteração real de cadastro. Rotas corretas usam /admin/configuracao/users/edit/{id}.

Romaneios permanece sujeito à configuração explícita discutida com o usuário. A ausência de filiais também restringe movimentações/romaneios; vincular filiais pelo cadastro autorizado conforme o escopo desejado, sem supor acesso global. Sem commit/push/merge.

Regressão final: 166 testes / 1.409 asserções aprovados em SQLite em memória (`storage/app/qa-access-regression.log`). Não houve alteração frontend, portanto não foi necessário novo build.

## Follow-up — movimentações do veículo 2

Usuário relatou bloqueio na rota admin/frota/locacoes/veiculo/2. Consulta confirmou módulo frota.locacoes ativo, auditoria permitindo habilidade edit, mas Master sem qualquer obra_user; registros 2/3/4 do veículo 2 têm origem/destino na filial 1. AutorizarObras corretamente nega editar/excluir sem vínculo. Cadastro também fica sem opções de filiais.

Preparado reparo local pontual em storage/app/repair-master-branches.php: conta 1 precisa ser Master ativo, empresa 1 vinculada e filiais exatamente 1/2/3; adiciona apenas vínculos ausentes com role admin, em transação e auditoria própria. **Não executado**: revisão automática rejeitou ampliação persistente às três filiais sem autorização explícita desses vínculos. Necessário receber aprovação do usuário antes de executar; não substituir por bypass no código ou outro mecanismo indireto.

Teste de regressão acrescentado a MovimentacoesMapTest cobre Master sem vínculo bloqueado, edição/cadastro/exclusão após vínculo e negação de filial de outra empresa. Suíte específica: 11 testes / 92 asserções aprovados em SQLite em memória. Nenhum registro operacional alterado neste follow-up.
