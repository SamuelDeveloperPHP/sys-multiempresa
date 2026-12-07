# Movimentações: endereços e trajeto — 2026-11-29

Entidade existente `veiculos_locacaos`, vinculada a veículo, empresa, filiais e funcionários. Fluxo: formulário grava um snapshot; lista consulta último registro por veículo; detalhe pagina dez históricos. Não há busca por campo de endereço nesta entrega.

Opções: normalizar endereços em cadastro compartilhado economizaria repetição, mas permitiria alterações indiretas do histórico; colunas individuais simplificariam SQL por rua/cidade, ao custo de ampliar a tabela com diversos campos; snapshots JSON nulos mantêm origem/destino/rota coesos sem dependência mutável externa. Escolhida terceira opção para esse padrão de leitura, com shape e limites validados no backend. Integrar cadastro de locais reutilizáveis no futuro copiando o snapshot, sem atualizar movimentos passados.

Migration aditiva `2026_11_29_150000_add_enderecos_rotas_movimentacoes`: `origem_endereco`, `destino_endereco`, `rota`, todos nullable; registros antigos sem dados continuam consultáveis. Nome do módulo atualizado por route_name, preservando IDs/slugs/permissões. Nenhum índice novo especulativo. Relação `ultimaMovimentacao` usa máximo data_inicio/ID do histórico existente para mostrar registros encerrados na lista.

Rota validada vem do cache de cálculo do backend, escopado por empresa/pontos/provedor, não de geometria arbitrária enviada pelo cliente. Coordenadas opcionais e pareadas; endereços obrigatórios no novo formulário. Alteração de pontos invalida trajeto; salvar não chama rede dentro da transação. Prévia expirada explicitamente solicitada causa erro de validação em vez de perda silenciosa.

Aplicada apenas no MySQL local autorizado, sem reset. Não foi medida janela de DDL em base de produção: verificar tamanho real da tabela, estratégia do engine, backup e janela antes do deploy. Rollback preferencial mantém colunas para não perder novos snapshots; down remove conteúdo e exige backup/autorização. Cache e logs não são substitutos do registro operacional persistido.
