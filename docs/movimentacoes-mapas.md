# Movimentações e mapas

O nome visível mudou para **Movimentações**. Rotas, slugs, IDs e permissões `frota.locacoes` permanecem compatíveis com os registros e o PWA existentes. O módulo de movimentações de estoque é independente.

## Operação

1. Cadastre veículo, filiais/condutores e datas.
2. Informe rua/avenida, número (ou S/N), cidade e UF de origem e destino. Complemento identifica imóvel, residência ou entrada. Os endereços são snapshots da movimentação, sem depender de mudanças futuras nas filiais.
3. Localize cada endereço e escolha o resultado correto, ou informe latitude/longitude. Ajuste os marcadores A e B para as entradas dos imóveis. O geocodificador pode devolver apenas o centro da rua: sempre confira o ponto.
4. Acione **Calcular rota pelas ruas**. O backend consulta um serviço OSRM compatível; Leaflet 1.9.4 desenha a geometria viária retornada, distância e duração estimadas. Não é rastreamento, prova do caminho percorrido ou navegação homologada para caminhões.
5. Salve. A geometria aceita vem exclusivamente do cache do cálculo feito no servidor, nunca do payload do navegador. Mudança dos pontos invalida a rota anterior. Se o cálculo não estiver disponível, endereços podem ser salvos sem trajeto. Não é desenhada uma reta para simular uma rota.

Histórico paginado em dez registros por veículo. A consulta seleciona uma movimentação e exibe seus endereços e trajeto salvo, sem recalcular silenciosamente. Registros antigos ficam com endereço não informado, sem preenchimento fictício.

## Configuração de produção

Configuração em `config/frota_mapas.php`, por variáveis de ambiente:

```dotenv
FROTA_GEOCODER_URL=https://geocodificador.sua-empresa.example
FROTA_ROUTER_URL=https://roteador.sua-empresa.example
FROTA_MAPS_USER_AGENT="GestaoFrotas/1.0 (+https://sua-empresa.example; contato@sua-empresa.example)"
FROTA_TILE_URL=https://tiles.sua-empresa.example/{z}/{x}/{y}.png
FROTA_TILE_ATTRIBUTION="© OpenStreetMap contributors"
```

Os URLs acima são exemplos, não serviços disponíveis. Os provedores precisam implementar Nominatim `/search` e OSRM `/route/v1/driving/{coordenadas}`. O backend exige HTTPS e não segue redirecionamentos. Não exponha um endpoint que permita ao cliente escolher o servidor de destino. Após configurar, execute o fluxo normal de `config:cache` do deployment. Não é necessária chave no navegador para esses protocolos; autenticação adicional do provedor, se exigida, deve ser integrada no backend antes da implantação.

Em `APP_ENV=production`, geocodificação e roteamento **não** usam servidores públicos por padrão. Devem ser configurados serviços próprios ou contratados, com cobertura, capacidade e suporte adequados. Tiles OSM são o padrão de visualização; substitua por provedor contratado quando necessário. Cache compartilhado (Redis ou banco) é necessário em múltiplas instâncias; não use cache `array` em produção.

Em ambiente **local**, há fallback para Nominatim público e servidor demonstrativo OSRM. O Nominatim público só recebe buscas explicitamente marcadas como endereço público; residências/locais privados exigem provedor próprio ou coordenadas informadas manualmente. Complementos não são enviados ao geocodificador. Cálculo de rota envia coordenadas ao roteador e tiles comunicam a área visualizada ao provedor; o formulário informa a consulta externa.

Restrições públicas: consultas manuais, sem autocomplete/bulk, identificação do aplicativo, cache de sete dias e limitação global conservadora de uma consulta a cada dois segundos; até vinte consultas/minuto por usuário autenticado nos endpoints. Serviços públicos não fornecem SLA. Referências oficiais: [Nominatim](https://operations.osmfoundation.org/policies/nominatim/), [tiles OSM](https://operations.osmfoundation.org/policies/tiles/), [OSRM](https://project-osrm.org/docs/v5.24.0/api/), [Leaflet 1.9.4](https://leafletjs.com/reference-1.9.4.html).

## Implantação e compatibilidade

Em ambientes PHP com erro cURL 60, configure o repositório de certificados CA do sistema ou `FROTA_MAPS_CA_BUNDLE` com um arquivo PEM confiável e atualizado. O arquivo deve vir da autoridade/distribuição oficial, como o [bundle Mozilla distribuído pelo curl](https://curl.se/docs/caextract.html); mantenha a verificação TLS ativa. No WAMP local foi necessário configurar um bundle oficial apenas para esta integração; não houve alteração global no php.ini nem `verify=false`. Esse arquivo fica no storage local e não substitui o processo de atualização de certificados do servidor de produção.

- Migration aditiva `2026_11_29_150000_add_enderecos_rotas_movimentacoes`: três colunas JSON nulas no histórico e alteração do nome do módulo. Nenhum registro/permissão é recriado.
- Build inclui Leaflet pelo npm, sem CDN de scripts.
- Endereços obrigatórios em novos cadastros/edições. Histórico antigo continua consultável; ao editar, preencher os novos campos.
- Consultas de mapa usam POST autenticado/CSRF para evitar dados de endereço em URLs. Exigem `view` do módulo, limite de requisições e não alteram registros operacionais. Cadastro/edição continuam exigindo `create`/`edit`.
- Coordenadas e endereços/rota são ocultados nos snapshots de auditoria geral. O registro operacional continua visível somente sob o contexto de empresa e permissões.
- Geocodificação não recebe complemento/nome de imóvel. As consultas não guardam payload no logger; cache é escopado por empresa e chaves são hashes.
- Roteamento geral não valida gabarito, peso, eixos, pedágios ou restrições municipais. Para despacho de caminhões, integrar um motor/perfil que suporte as características do veículo antes de usar o trajeto como decisão operacional definitiva.

Rollback preferencial: voltar o código e manter as colunas, preservando endereços já preenchidos. `down()` remove as três colunas e seus conteúdos; só executar depois de backup e autorização operacional. Não foi testada implantação em produção real.
