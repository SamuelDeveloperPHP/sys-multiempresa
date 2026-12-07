# Detalhes do veículo por áreas — 2026-11-29

Refeito o layout de `Veiculos/Show`: cabeçalho de identificação, resumo compacto e quatro áreas principais, sem faixa extensa de abas com rolagem horizontal.

- Operação: visão geral, locações/condutores e medições.
- Manutenção: preventivas, corretivas e pneus.
- Custos: resumo dos valores registrados, abastecimentos e depreciação.
- Documentação: documentos legais/técnicos, seguros, IPVA, tacógrafo e biblioteca.

Navegação secundária vertical no desktop e em grade no celular. A área lembra a seção consultada; hash permite links diretos, recarga e navegação Voltar/Avançar. Links antigos com hash da seção continuam aceitos. Navegação principal aceita setas, Home e End, com foco e atributos ARIA.

Visão geral separada em componente próprio: identificação, imagem/fallback, vínculo operacional, atalhos e observações. Histórico de locações paginado em dez registros. Os componentes existentes de consulta, paginação, arquivos e formulários foram preservados.

Resumo superior usa filial, leitura registrada, condutor da locação atual e limites do planejamento preventivo. Ausência de leitura é nula no backend e não vira zero fictício. Tipo do veículo e combustível padrão carregados como relacionamentos, evitando mostrar o ID técnico.

Custos consolida separadamente valores cadastrados de corretivas, preventivas e abastecimentos, incluindo ordens não concluídas. Texto deixa explícito que não representa TCO. Gráfico de corretivas saiu da visão geral para Custos e identifica seu escopo. Valores patrimoniais preservados.

Validação: 24 testes de Frota, 514 asserções; três testes de navegação frontend. Build Vite aprovado. Conferência autenticada desktop e viewport móvel 390 px: sem rolagem horizontal da página; tabelas largas mantêm rolagem local. Validada área Custos e carregamento dos três abastecimentos com CO₂, mais Documentação e teclado. Override de viewport restaurado após inspeção.

Sem alteração dos dados operacionais, permissões, rotas técnicas ou estado do TCPO.

Correção visual: tabelas existentes tinham fundo transparente e exibiam o fundo azul acinzentado da página. Estilos locais da área de detalhes agora definem branco para tabela/corpo, cabeçalho azul muito claro e hover suave, sem alterar indicadores de status.
