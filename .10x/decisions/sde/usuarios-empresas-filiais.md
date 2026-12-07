# Empresas e filiais no gerenciamento de usuários — 30/11/2026

Pedido explícito: atualizar permissões para administrador escolher empresas e filiais no cadastro/edição, com exemplo do usuário 1. Implementada seleção em UserForm compartilhado entre Create/Edit. Filiais agrupadas por empresas marcadas, nenhuma selecionada automaticamente; empresa sem filiais e acesso somente à empresa são explícitos. Remover empresa limpa sua seleção de filiais no cliente.

UserBranchAccess fornece opções e seleção atual sem herdar CompanyScope da empresa corrente em consultas multiempresa. Super Admin mantém gestão global existente; administradores locais continuam limitados à empresa atual, podem mudar apenas vínculos dentro das próprias filiais e preservam vínculos fora de seu escopo/empresa. Backend valida array distinto e relação filial/empresa selecionada, rejeita filiais excluídas, grava tudo dentro da transação já existente da conta e audita user_branch_access_updated. ID de usuário/ator sempre vem de rota/sessão.

Vínculos de filial/empresa mantidos preservam papel anterior; novos de filial são member. Clientes antigos sem campo branches preservam links válidos; remover uma empresa revoga links dela mesmo nesses clientes. Campo enviado vazio representa revogação explícita. Validação inválida reverte alterações da conta. Empresas excluídas não são aceitas na validação. Senhas do formulário usam autocomplete new-password para evitar preenchimento indevido em edição de acessos.

Validação: regressão completa em SQLite em memória, 178 testes / 1.622 asserções; frontend 10 testes; build aprovado; navegador conferiu seção Filiais por empresa com Filiais 1/2/3 na edição do Master, todas inicialmente desmarcadas. Nenhuma conta/vínculo/permissão real foi salva ou alterada. Guia em docs/usuarios-empresas-filiais.md.

O script privado anterior de reparo do Master, cuja execução foi rejeitada por falta de autorização específica, foi descartado sem executar. A administração agora possui o fluxo normal para selecionar e salvar os vínculos explicitamente. Isso não substituiu a rejeição por grant automático ou bypass. Sem migration, reset, commit/push/merge.
