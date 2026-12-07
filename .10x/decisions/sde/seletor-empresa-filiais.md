# Seleção de empresa e filiais — 30/11/2026

Pedido: corrigir seletor e filtros; QA trocou empresa tentando acessar filiais que não apareciam. Não houve autorização explícita aos três vínculos cujo reparo foi bloqueado anteriormente; esse reparo não foi executado nem substituído por bypass.

CompanyController separa visibilidade de cadastro (permissão list em admin.obras.index) da seleção (obra_user existente). Mostra catálogo sem vínculo desabilitado somente para quem já pode listar esse cadastro. Empresas/filiais fora do contexto atual são consultadas com remoção explícita de CompanyScope e filtro obrigatório da empresa destino. Descoberto e corrigido o mesmo problema no POST set: vínculo válido da empresa destino antes era negado pelo CompanyScope da empresa origem.

UI unificada clara, filial opcional, códigos corretos, seleção de empresa sem filial, estados sem cadastro/sem vínculo distintos, empresas inativas excluídas. Troca limpa referência e intended antigo. ObraContext remove cache estático que podia devolver filial revogada/incompatível e garante coleção Eloquent vazia. Login permanece direto para dashboard; rota antiga de seleção de filial redireciona à tela unificada.

BranchFilter compartilha contrato Todas / sem_filial / ID validado da empresa. Aplicado a funcionários, veículos, movimentações e romaneios. Formulário de movimentação explicita campos opcionais. Cabeçalho apresenta referência e explica filtros independentes.

Build e 10 testes frontend aprovados. Browser autenticado no Master confirmou Filiais 1–3, sem vínculos e desabilitadas, opção continuar só na empresa, filtro de movimentações sem filial e cabeçalho. A primeira rodada funcional encontrou POST de outra empresa bloqueado por CompanyScope; correção adicionada e regressão completa executada após build final. Ver resultado final no status. Nenhum dado operacional, módulo ou vínculo modificado; sem commit/push/merge.

Regressão final: 173 testes / 1.564 asserções aprovados. O schema mínimo de MobileTestCase foi alinhado ao campo is_active de companies, já presente nas migrations reais, após a verificação de empresa ativa apontar a discrepância do fixture. Testes mobile continuaram verificando autorização/ownership, sem remoção de middleware ou relaxamento das verificações.
