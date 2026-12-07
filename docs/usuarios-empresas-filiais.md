# Acessos de usuários por empresa e filial

Atualização de 30/11/2026. O cadastro e a edição de usuários incluem empresas e filiais, mantendo a configuração de habilidades dos módulos separada.

1. Em Config. de Usuários → Lista, cadastre ou edite uma conta.
2. Marque as empresas permitidas. O Super Admin gerencia empresas globalmente; administradores locais permanecem restritos à empresa atual, sem conceder acesso a outra empresa.
3. Em **Filiais por empresa**, marque as unidades nas quais o usuário poderá operar. Nenhuma filial é marcada automaticamente. Empresa sem filiais pode ser utilizada normalmente. Desmarcar todas significa manter apenas o vínculo à empresa; registros restritos a filiais continuam exigindo vínculo.
4. Revise as habilidades dos módulos e salve. Marcar filial não concede cadastrar/editar/excluir módulos, e marcar um módulo não concede acesso a todas as filiais.

Administradores locais só podem adicionar/remover vínculos das unidades às quais têm acesso. Vínculos existentes fora do escopo aparecem desabilitados e permanecem preservados. A edição local não altera vínculos de outras empresas da conta compartilhada. O Super Admin pode escolher unidades de qualquer empresa selecionada no cadastro, sujeito à permissão de criar/editar usuários já exigida na rota.

Ao desmarcar uma empresa, as filiais dela saem da seleção e são revogadas no salvamento. O servidor rejeita IDs repetidos, filiais excluídas ou pertencentes a empresas que não foram selecionadas. Falhas de validação revertem a transação inteira. Papéis existentes de empresa/filial são preservados para os vínculos mantidos; novos vínculos de filial recebem papel member. Mudanças são registradas na auditoria com ação `user_branch_access_updated`.

Clientes antigos que não enviam o campo branches preservam os vínculos das empresas mantidas; ao remover empresa, seus vínculos de filial são retirados mesmo nesses clientes. O formulário novo envia a seleção explicitamente, inclusive quando vazia.

O recurso apenas oferece os controles ao administrador. Nenhuma empresa, filial, permissão de módulo ou conta existente é alterada pela publicação do código. Os vínculos do Master antes ausentes precisam ser selecionados e salvos pelo responsável.
