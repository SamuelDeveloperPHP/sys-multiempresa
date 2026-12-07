# Rótulos de filiais — 2026-11-29

Solicitação: substituir os rótulos de Obra/Obras por Filial/Filiais em todo o sistema. O usuário fará a desativação do TCPO nas permissões.

- Atualizados títulos, cabeçalhos, filtros, opções, descrições, mensagens e botões em Frota, Dashboard, Estoque, relatórios, funcionários, seleção de ambiente, cadastros de filiais e telas mobile.
- Atualizados comprovantes Blade, ficha EPI e página pública do funcionário.
- Mantidos termos de custo de mão de obra e o conteúdo do TCPO.
- Preservados identificadores de banco, classes, rotas, propriedades e contratos da API. As URLs técnicas continuam usando `obras`.
- Migration `2026_11_29_130000_renomear_rotulos_de_obras_para_filiais` aplicada localmente para nomes de exibição de módulos. Alterou `Saldos por Obra` para `Saldos por Filial`, sem alterar IDs, estado ativo ou permissões. Migração editorial não reverte nomes administráveis no rollback.
- Validação: suite existente completa com 132 testes / 1062 asserções; build Vite aprovado. Conferência autenticada da lista confirmou título Filiais, botão Nova Filial e menu Saldos por Filial.

Não foi desativado o módulo TCPO; essa configuração permanece sob controle do usuário.
