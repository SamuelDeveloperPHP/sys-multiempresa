# Movimentações e mapas — 2026-11-29

Renomeados nomes visíveis do módulo de Frota para Movimentações, inclusive menu/seeds, mensagens e navegação do veículo. Rotas/slugs/classes/banco técnico continuam compatíveis; estoque é independente.

Formulário no tema claro: endereços estruturados com número/imóvel, busca explícita, seleção do ponto, coordenadas manuais e ajuste de marcadores; painel Leaflet 1.9.4 com polilinha GeoJSON OSRM, distância e duração. Origem/destino persistidos como snapshots. Histórico redesenhado por veículo e paginado em dez, selecionando trajeto salvo. Sem backfill fictício do histórico antigo; lista mostra a última movimentação, mesmo encerrada.

Serviço backend para geocodificação e roteamento, endpoints autenticados/CSRF/view + throttle, provedor configurável, cache por empresa e limite global geocoder. POST de consulta evita expor endereço em URL; testes da matriz de mutações excepcionam somente os dois endpoints de consulta, preservando as 92 rotas operacionais com habilidades de escrita. Teste confirma que consultar mapa não concede salvar.

Geometria somente do servidor; nenhuma reta fingindo rota. Preview assíncrono cancelável; respostas antigas descartadas, falhas explícitas; salvar endereços independe do serviço externo. Preview expirada com rota solicitada falha com validação. Perfis de caminhão e trânsito não foram implementados e a interface identifica o limite do perfil geral.

Em produção, geocoder/router públicos não são default; configurar provedores adequados. Local usa serviços públicos somente para demonstração; busca pública exige declaração de local público. Complemento não sai para geocodificação e auditoria oculta endereços/coordenadas/rota. HTTP mantém TLS e timeouts, sem redirects ou escolha de host pelo usuário. WAMP tinha cURL 60: bundle CA oficial curl baixado para storage privado e configurado apenas em variável local, sem desativar verificação ou alterar PHP global.

Documentação operacional: `docs/movimentacoes-mapas.md`. Backlog solicitado para romaneio com aprovação/recebimento PWA/WebView: `docs/backlog-romaneio-carga-pwa.md`, apenas planejamento, sem código de romaneio.

Validação visual: menu, lista com históricos encerrados, formulário, busca pública, rota real entre Praça da Sé e Praça da Luz (3,8 km / 7 min na consulta), histórico e viewport 390 px sem overflow. Não foram gravados endereços de teste no histórico do usuário. Viewport restaurado. Build e testes funcionais finais registrados no status.

Resultado final: 151 testes / 1.235 asserções aprovados; seis testes frontend aprovados; build e diff check aprovados. Não foi executada implantação em produção real.
