# Backlog — Romaneio de carga, aprovação e recebimento no PWA/WebView

Status: **implementado no código em 29/11/2026, com homologação operacional em dispositivos ainda pendente**. ROM-001 a ROM-011 têm implementação de base: gestão, versões, aprovação, disponibilização, recibo, fila offline, acompanhamento, conferência e PDF. ROM-012 acompanha a validação automatizada e os ensaios operacionais. Consulte `docs/romaneios-operacao.md` para configuração, limites e roteiro de homologação. A movimentação define veículo, condutor e os endereços fixos; o romaneio acompanha essa operação e exige aprovação e recebimento pelo motorista autenticado.

## Escopo recomendado

Começar com romaneio versionado, aprovação por um responsável e confirmação online pelo motorista; em seguida, entrega/recibo offline usando o mecanismo Dexie/sync existente. Alternativa mínima seria PDF com confirmação online, mas dificulta auditoria por versão. A opção completa acrescenta conferência de volumes, múltiplas aprovações, documentos fiscais, divergências e devoluções. Este backlog recomenda a versão intermediária, sem condicionar o primeiro fluxo a integrações fiscais.

**Receber o romaneio** significa o motorista declarar que recebeu e tomou ciência daquela versão. Isso é diferente de abrir a tela, receber uma notificação, conferir fisicamente a carga ou entregar a mercadoria ao destinatário. Nenhum desses eventos substitui o outro.

## Fluxo e invariantes

`Rascunho → Em aprovação → Aprovado → Disponibilizado ao motorista → Recebimento confirmado → Em execução → Concluído`

`Em aprovação → Devolvido para correção → Nova revisão → Em aprovação`. Cancelamento exige motivo; depois da aprovação, não apagar o histórico. A liberação para execução depende do recebimento confirmado, salvo override gerencial explícito, motivado e auditado, se a política da empresa vier a autorizá-lo.

Alterar carga, veículo, destinatário, origem/destino ou motorista após aprovação gera **nova versão** e nova aprovação; confirmação antiga não vale para a nova revisão. Manter as versões anteriormente recebidas consultáveis. Alteração de cadastro de cliente/produto não modifica snapshots aprovados. Mudança de motorista revoga a disponibilização pendente anterior e exige confirmação do novo destinatário.

## Backlog priorizado

| ID | Prioridade / tamanho | Entrega | Dependências | Critérios de aceite |
|---|---|---|---|---|
| ROM-001 | P0 · M | Política e matriz de acesso | — | Identificar solicitante, aprovador e motorista por empresa/filial; distinguir criar, editar rascunho, submeter, aprovar, cancelar e confirmar recebimento. Definir segregação de aprovação própria e política de override. Rotas/API negam acesso de outro usuário/empresa. |
| ROM-002 | P0 · L | Modelo versionado e histórico | 001 | Romaneio vinculado à movimentação, veículo e motorista; identificação única por empresa; versões imutáveis após submissão; itens/volumes/unidades/peso, endereços e destinatário em snapshot; estados, versão de concorrência, autoria e timestamps do servidor. Sem `float` para quantidades e pesos. |
| ROM-003 | P0 · L | Cadastro desktop e itens de carga | 002 | Salvar rascunho sem liberar despacho; validar itens, quantidades/unidades e responsáveis; totais calculados no servidor; vínculos restritos à empresa; lista paginada com filtros; apresentação/PDF marca rascunho ou número da versão aprovada. |
| ROM-004 | P0 · L | Submissão e aprovação | 001–003 | Aprovador vê exatamente a versão submetida; aprovar/devolver com justificativa; transição atômica com lock/controle de versão; dupla submissão não cria duas aprovações. Versão divergente retorna 409 e exige atualização. Alteração posterior cria nova revisão. |
| ROM-005 | P0 · M | Disponibilização confiável | 004 | Outbox criada na transação da aprovação, com retry e chave idempotente; destino é o usuário vinculado ao motorista e à versão; aviso in-app e badge de pendência. Falha de push não impede consulta. “Disponibilizado” só após persistência do vínculo, sem alegar que o motorista já leu. |
| ROM-006 | P0 · L | Caixa de romaneios no PWA/WebView | 005 | Lista apenas do motorista autenticado; detalhes legíveis com versão, veículo, origem/destino, itens e status; deep link interno validado; botão explícito “Confirmar recebimento do romaneio”. Abrir tela, baixar PDF ou receber push registra visualização separada, sem confirmar recebimento. |
| ROM-007 | P0 · L | Recibo autenticado e idempotente | 006 | API deriva ator da sessão, nunca de user_id enviado pelo cliente; verifica destinatário, empresa, versão/hash aprovado, cancelamento e vínculo; grava versão, usuário, data do servidor, UUID da operação e evidência técnica mínima. Repetir UUID retorna o mesmo recibo. Motorista não pode confirmar por outro. Sem biometria obrigatória. |
| ROM-008 | P1 · L | Confirmação offline e reconciliação | 006–007 | Nova versão Dexie, adaptação explícita de `sync_queue` e endpoints; offline mostra “Confirmação pendente de envio”, sem liberar despacho. Ao sincronizar, versão cancelada/substituída ou motorista alterado é rejeitada com motivo e nova consulta. Não descartar fila pendente no logout sem procedimento definido; particionar cache por usuário/empresa. |
| ROM-009 | P1 · M | Painel de acompanhamento e SLA | 005–008 | Indicadores de aguardando aprovação, aprovados sem recebimento e pendências offline; filtros por filial/veículo/motorista; alertas sem duplicação; escalonamento por prazo configurável. Contadores diferenciam disponibilização, visualização, recebimento e execução. |
| ROM-010 | P1 · M | Execução e conferência de carga | 007 | Iniciar após recibo válido; registrar conferência/ressalvas em eventos separados; divergências não sobrescrevem o romaneio aprovado; conclusão rastreável. Não confundir recebimento do documento com aceite físico ou entrega. |
| ROM-011 | P1 · M | Impressão, auditoria e evidências | 002, 004, 007 | PDF por versão com hash/QR protegido por autenticação ou token de escopo/validade; histórico de submissão, aprovação, disponibilização e recibo. Expiração/revogação; retenção e acesso a dados pessoais definidos. Sem geolocalização, assinatura ou foto obrigatórias sem decisão de negócio. |
| ROM-012 | P0 · L | Homologação e operação | Transversal | Testes automatizados de regras e transições, isolamento entre empresas, autorização de motorista, retries, concorrência MySQL real, indisponibilidade e offline/WebView. Monitorar outbox, rejeições, idade de pendências e falhas de recibo. Plano de rollback sem apagar versões/recibos emitidos. |

Tamanhos S/M/L indicam complexidade relativa, não prazo comprometido. ROM-012 acompanha cada onda, não fica somente para o final.

## Ondas de entrega

1. **Contrato e gestão:** ROM-001–004 + testes, com fluxo desktop e política aprovada pelo responsável da operação.
2. **Recebimento online:** ROM-005–007 + testes ponta a ponta no PWA/WebView; já permite gestão saber qual motorista confirmou qual versão.
3. **Resiliência e rotina:** ROM-008–011, métricas e homologação offline de ROM-012.

## Desenho técnico proposto para refinamento

- Entidades: `romaneios` (identidade/contexto), `romaneio_versoes` (snapshot e hash), `romaneio_itens`, `romaneio_aprovacoes`, `romaneio_destinatarios`, `romaneio_recebimentos`, `romaneio_eventos` e `notification_outbox`. Avaliar snapshot JSON de versão para leitura e dados relacionais de itens para integridade/consulta.
- Unicidade do recibo por versão + destinatário e da operação por empresa + UUID; unicidade do número por empresa; FKs e tenant validation. Aprovação, transição e outbox na mesma transação. Não usar timestamp do celular como prova única.
- APIs conceituais: submeter/aprovar/devolver/cancelar versão; listar versões disponibilizadas ao motorista; consultar conteúdo autorizado; confirmar recebimento com `version_id`, hash e `client_uuid`. Respostas de erro documentadas, especialmente 403/404/409/422, sem reutilizar endpoints administrativos para o motorista.
- Integrar o contexto e autenticação do mobile existentes; revisar `resources/js/offline/db.js`, `syncQueue.js`, bootstrap/sync incremental, telas `Mobile/` e policies de ownership. Não reutilizar genericamente a fila sem mapear novos tipos, reconciliação e conflitos.
- WebView: mesma origem e cookies seguros, sem token em URL; não usar bridge JavaScript irrestrita; deep links e navegação externos controlados. Funciona com recibo explícito mesmo sem push. Validar dispositivo físico Android/iOS e modo standalone; WebView e PWA têm diferenças de notificações e armazenamento.
- Outbox com tentativas, backoff, dead-letter/reprocessamento e deduplicação. Confirmação é efetiva após resposta persistida do servidor; estado local pendente permanece distinto de confirmado.

## Cenários obrigatórios de aceite

- Duas pessoas aprovam a mesma versão simultaneamente: uma transição, sem duas liberações.
- Motorista envia confirmação duas vezes por instabilidade: um recibo, resposta consistente.
- Motorista confirma offline versão 2, gestão publica versão 3: versão 2 não libera versão 3; PWA orienta consultar a revisão vigente.
- Romaneio cancelado durante a confirmação: servidor decide em transação, sem aceite de cancelado.
- Motorista substituído ou transferido de empresa: cache anterior e sessão não concedem acesso à nova operação.
- Aprovação concluída, push falha: romaneio aparece na caixa do motorista e a entrega da notificação é reprocessada.
- Visualizar PDF ou navegar pela WebView não confirma recebimento automaticamente.
- Alteração de carga após recebimento preserva o recibo histórico e exige novo ciclo de aprovação/ciência para a nova versão.

## Indicadores e decisões pendentes

Medir tempo submissão→aprovação e disponibilização→recibo, percentual de aprovados sem recibo, idade de pendências offline e taxa de reconciliação/rejeição. Definir metas após medir a operação piloto.

Antes de implementar: confirmar quem aprova e se pode aprovar o próprio romaneio, se há múltiplas alçadas, vínculo de cliente/destinatário, unidade de volume/peso, obrigatoriedade fiscal, uso de assinatura e prazo de retenção. Recomendações acima são hipóteses de produto para refinamento, não políticas já implantadas. Não inclui emissão de CT-e/MDF-e/NF-e; avaliar integração fiscal separadamente.
