# Status

## 2026-12-07 — Consolidação e validação local CI/CD

- Entregas acumuladas separadas em aplicação integrada, documentação, protótipos/fontes e correção de empacotamento, na branch `codex/consolidar-entregas-frotas`.
- 190 testes PHP / 1.781 asserções; MySQL descartável 24 / 300; frontend 10; build, requisitos PHP e rotas aprovados.
- CD com allowlist de arquivos e modo ValidateOnly, sem dados privados de runtime. Sem push ou publicação. Não há workflow remoto; limitações em `docs/ci-cd-validacao.md`.

## 2026-11-30 — Condutor único nas movimentações

- Cadastro e edição exibem somente Condutor atual e um único preview. Campo de destino saiu do payload e da validação de novas gravações; histórico armazenado foi preservado.
- Listagem, histórico e romaneios priorizam o condutor atual. Registros legados sem condutor atual ainda usam o destino histórico como compatibilidade.
- 26 testes / 252 asserções, build e revisão de `/locacoes/4/edit` e `/locacoes/create` aprovados. Nenhum registro real salvo; formulário aberto pelo usuário preservado.

## 2026-11-30 — Seletor único na navbar e confirmação de troca

- Removida a faixa de contexto e filtros duplicados em funcionários, veículos, movimentações e romaneios. Seleção concentrada na navbar desktop/mobile, preservando isolamento e validações.
- SweetAlert após troca efetiva confirmada pelo servidor; flash único e deduplicação ao navegar.
- 16 testes / 281 asserções, build e navegador aprovados. Conferidos seletor único e aviso real nas duas trocas; Filial 1 e lista de funcionários restauradas. Sem alterações de dados ou permissões.

## 2026-11-30 — Contexto operacional global

- Empresa consolida suas filiais; filial restringe consultas e CRUD operacionais. Movimentações usam destino, conforme decisão do usuário.
- Troca pelo seletor pesquisável nos layouts recarrega e abre a dashboard; cabeçalhos impedem gravações de telas antigas. PWA particiona por usuário/empresa/filial sem apagar filas.
- Migration aditiva de filial nos pneus aplicada localmente. Nenhuma mudança de grants ou reset de dados.
- 187 testes / 1.743 asserções; MySQL isolado 9 / 121; frontend 10; build e navegador aprovados. Detalhes em `docs/contexto-operacional.md`.
- Verificação posterior dos endpoints legados e 2FA: 24 testes / 313 asserções aprovados. Navegador pediu novo 2FA na conferência final dos campos de formulário; troca de contexto e dashboard já validadas.


## 2026-11-30 — Empresas e filiais no cadastro de usuários

- Cadastro e edição permitem escolher filiais por empresa, com opção de empresa sem filial. Sem seleção automática.
- Validação do vínculo filial/empresa, preservação de papéis e acessos de outras empresas; administradores locais só alteram filiais dentro de seu escopo; auditoria transacional.
- 178 testes / 1.622 asserções, frontend 10, build e revisão visual aprovados. Nenhum usuário ou vínculo real alterado.
- Guia: `docs/usuarios-empresas-filiais.md`. A proposta anterior de script de grant foi descartada sem execução; usar o formulário normal para configurar acessos.

## 2026-11-30 — Seletor de empresas, filiais e filtros

- Seleção unificada, filial opcional, empresas ativas, catálogo consultável versus vínculo selecionável; corrigido contexto antigo na validação da troca entre empresas.
- Limpeza de referência/URL antiga, descarte de filial revogada e cabeçalho com referência explícita. Nenhuma permissão concedida.
- Filtros sem filial em funcionários, veículos, movimentações e romaneios; formulário de movimentação explicita filiais opcionais.
- 173 testes / 1.564 asserções e 10 testes frontend aprovados; build final e revisão no navegador aprovados.
- Filiais 1–3 do Master agora visíveis como Sem vínculo de acesso. Selecionar/editar registros dessas filiais ainda depende de configurar os vínculos; reparo de grants anteriormente bloqueado não foi executado.
- Guia: `docs/empresas-filiais.md`. Sem commit/push/merge.

## 2026-11-29 — Movimentações, mapas e backlog de romaneio

- Módulo renomeado; endereços fixos em snapshots e mapa Leaflet 1.9.4 com rota viária, cache e provedores configuráveis.
- Migration aditiva aplicada localmente, histórico/IDs/permissões preservados; histórico por veículo paginado em dez registros.
- Corrigido HTTPS local da integração com bundle CA oficial, mantendo validação TLS.
- Backlog de romaneio/aprovação/recebimento PWA-WebView em `docs/backlog-romaneio-carga-pwa.md`, sem implementação de romaneio.
- 151 testes / 1.235 asserções, seis testes frontend, build e conferência desktop/mobile aprovados. Nenhum endereço de teste gravado no histórico.
- Produção exige configurar geocodificador/roteador adequados; perfil atual geral não valida restrições de caminhões. Ver `docs/movimentacoes-mapas.md`.

## 2026-11-29 — Feedback e auditoria

- Feedback central nos módulos desktop e páginas de erro; removidos 60 avisos locais duplicados.
- Gravador único protegido por try/catch; auditoria de mutações Eloquent e resultado das solicitações, com dados sensíveis ocultados.
- Corrigida exposição de exceções/formulários em falhas de funcionários e auditoria.
- Suíte completa: 141 testes / 1.165 asserções; build e conferência autenticada aprovados.
- Escopo e limites em `decisions/sde/feedback-erros-auditoria.md`.

## 2026-11-29 — Layout de detalhes do veículo

- Reorganizado em Operação, Manutenção, Custos e Documentação, com navegação secundária e links diretos.
- Resumo superior, nova visão geral e histórico de locações paginado; formulários existentes preservados.
- Custos separados por categoria e escopo explicitado.
- 24 testes de Frota / 514 asserções e três testes frontend aprovados; revisão desktop/mobile realizada.

## 2026-11-29 — Rótulos de filiais

- Padronizados rótulos visíveis em telas, mensagens, filtros, relatórios e comprovantes.
- Migration editorial aplicada ao menu; preservadas rotas, dados e permissões.
- TCPO permanece para o usuário configurar no nível de acesso.
- Suite completa: 132 testes / 1062 asserções; conferência autenticada aprovada.

## 2026-11-29 — CO₂ e abastecimentos

- Cálculo unificado por combustível e data, separando fóssil e biogênico; fontes e simulador na interface.
- Corrigidos fatores zerados do mock com backup e vínculos preservados.
- Consumo por intervalos compatíveis e total financeiro recalculado no servidor.
- 26 testes / 507 asserções aprovados. Detalhes em `.10x/decisions/sde/emissoes-abastecimentos.md`.

## 2026-11-29 — Frota demonstrativa completa

- Banco local populado com sete veículos, três registros por histórico e cadastros vinculados de documentos, custos, planos e pneus.
- 72 pneus: 51 montados, 21 reservas; estoque conciliado por movimentações.
- Telas de veículos adaptadas ao tema claro de cadastros e à nomenclatura Filiais.
- 20 testes / 447 asserções aprovados; diagnóstico de integridade sem inconsistências; cenário repetível sem duplicação.
- Detalhes em `.10x/decisions/sde/frota-demonstracao.md` e `.10x/decisions/dba/frota-demonstracao.md`.

## 2026-10-28 — Estoque P1

- Correção implementada para cadastro, entrada e transferência de EPI/EPC/uniformes.
- Acesso por Almoxarife validado com permissão de Movimentações.
- Regressão automatizada aprovada: 4 testes, 18 asserções.
- Build de produção aprovado.
- Registros de teste mantidos conforme solicitado.

## 2026-10-29 — Revisão de Frota

- Revisão Senior Engineer e especialista de operações concluída.
- Nenhum P0; nove grupos P1 e oito grupos P2 documentados.
- Diagnóstico local confirmou sobreposição de locações, ciclos abertos duplicados e checklist invisível ao Admin.
- 17 testes mobile / 67 asserções aprovados; cobertura Admin de Frota permanece pendente.
- Correções funcionais ainda não iniciadas.

## 2026-10-29 — Backlog de correções de Frota

- Backlog técnico priorizado em quatro ondas e 17 itens (`FRT-000` a `FRT-016`).
- Estratégia recomendada: risco primeiro, começando por testes, autorização e ownership mobile.
- Dependências, critérios de aceite, gates de dados e definição de pronto documentados.
- Estado: pronto para refinamento/execução; nenhuma correção funcional iniciada.

## 2026-10-29 — FRT-000 concluído

- Suíte-base Admin de Frota criada com helpers reutilizáveis de tenancy e permissões.
- Comando `frota:diagnosticar-integridade` entregue em modo somente leitura, com filtro por empresa, JSON e falha opcional para CI.
- Banco local diagnosticado: 3 veículos com locações ativas duplicadas, 1 checklist invisível e 0 motoristas com diários abertos duplicados.
- Validação completa: 61 testes e 203 asserções; nenhuma regressão.
- Próximo item: `FRT-001` — autorização explícita das rotas mutáveis.

## 2026-10-29 — FRT-001 concluído

- As 92 rotas mutáveis de Frota agora exigem habilidade de escrita.
- Ações customizadas declaram `moduleAbility()` na própria rota.
- O fallback global de mutações deixou de retornar `view`.
- Perfil somente leitura validado com 403 e ausência de mutação; perfil editor validado com sucesso.
- Suíte completa: 64 testes e 349 asserções; cache de rotas aprovado.
- Próximo item: `FRT-002` — ownership nas mutações mobile.

## 2026-10-30 — FRT-002 concluído

- Abastecimentos, diários de bordo e checklists mobile agora exigem autoria para update/delete.
- Administrador ou gestor sem permissão explícita recebe 403; exceção exige `can_edit`/`can_delete` do módulo.
- Toda exceção gerencial autorizada registra ator e snapshots anterior/posterior em `audit_logs`.
- Recursos de outra empresa permanecem invisíveis e tentativas negadas não alteram nem auditam registros.
- Suíte completa: 70 testes e 388 asserções; nenhuma migration ou mudança de dados necessária.
- Próximo item: `FRT-003` — contrato canônico de checklist Admin/PWA.

## 2026-10-30 — FRT-003 concluído

- Admin e PWA agora compartilham data, status e representação canônicos para as execuções de checklist.
- Leitura e gravação compatíveis preservam clientes e dados legados durante a transição.
- A ficha Admin exibe respostas, evidências e conformidade; o binding vazio da rota foi corrigido.
- Backfill local idempotente normalizou 3.912 execuções e reduziu checklists invisíveis de 1 para zero, sem excluir respostas.
- Suíte completa: 73 testes e 448 asserções; build e teste visual no navegador aprovados.
- Próximo item: `FRT-004` — completude e versionamento do checklist.

## 2026-10-30 — FRT-004 concluído

- API rejeita itens alheios, repetidos e obrigatórios ausentes no cadastro e na edição.
- Versão e snapshot preservam o modelo, o texto e as regras históricas de cada execução.
- Obrigatoriedade e criticidade são configuráveis no Admin; reprovação crítica gera encaminhamento sem bloqueio automático do veículo.
- As 3.912 execuções foram versionadas de forma idempotente, preservando 85.212 respostas legadas e o JSON existente.
- Suíte completa com 81 testes e 480 asserções, build e teste visual no navegador aprovados.
- Próximo item: `FRT-005` — máquina de estados do diário de bordo.


## 2026-11-27 — Cadastros de demonstração

- Ficha única da empresa atual, edição exclusiva por super_admin e upload privado de logo.
- Páginas de funcionários alinhadas ao tema claro da landing e filtro por filial.
- Reset operacional completo autorizado pelo usuário, com backup privado e mock de 21 funcionários / 3 filiais.
- Regressão: 16 testes / 145 asserções aprovados; verificação final do backup por lotes: 1 teste / 14 asserções.
- Aplicação no MySQL local concluída e conferida: filiais IDs 1–3, funcionários 1–21 (7/7/7), estoque/frota/documentos vazios; próximos IDs 4, 22 e 1. Usuários e permissões preservados.
- Mock validado também no schema real do MySQL em tabelas temporárias; teste de filtro por filial aprovado. Build de produção aprovado. A sessão do navegador exige novo 2FA para a revisão visual final.

## 2026-11-28 — Revisão visual concluída

- Revisão autenticada das páginas de funcionários e empresa concluída, inclusive filtro por filial e campo de logo.
- Corrigidas datas civis de nascimento/admissão exibidas um dia antes por conversão UTC; resultado conferido no navegador.
- Build aprovado; dados de demonstração preservados, sem executar novamente a limpeza.
## 2026-11-29 — Romaneios de carga

- Backlog autorizado implementado: gestão, aprovação segregada, versões, outbox, caixa PWA, recibo explícito, fila offline, SLA, execução e PDF.
- Migration aditiva aplicada localmente, sem grants automáticos. Configurar perfis e scheduler conforme `docs/romaneios-operacao.md`.
- Regressão: 163 testes / 1.381 asserções; módulo adicional: 13 / 149; MySQL isolado com concorrência: 13 / 161; frontend: 10; build aprovado.
- Pendente homologação em dispositivos e revisão visual autenticada com permissões. Nenhum commit/push/merge ou limpeza operacional.

## 2026-11-30 — Acesso do Administrador Master

- Corrigido bloqueio da gestão de usuários por cadastros legados inativos de ações individuais sobrepondo o módulo funcional autorizado.
- Habilidades e isolamento continuam exigidos; sem concessões globais ou alteração de módulos desmarcados.
- Testes específicos: 11 / 217 asserções; edição do próprio Master validada no navegador, sem salvar mudanças reais.
- Regressão final: 166 testes / 1.409 asserções aprovados.
- Romaneios ainda exige suas permissões explícitas, e a conta não tem vínculos de filial. Detalhes em `decisions/sde/master-acesso-usuarios.md`.

