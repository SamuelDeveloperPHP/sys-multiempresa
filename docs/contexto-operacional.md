# Contexto operacional de empresa e filial

Atualizado em 30/11/2026. Substitui o comportamento anterior de filial como mera referência visual.

## Comportamento

- Selecionar empresa abre sua dashboard consolidada, incluindo registros sem filial e de suas filiais.
- Selecionar filial abre a dashboard restrita à filial. Consultas, cadastros, edições e exclusões operacionais usam esse contexto.
- A troca provoca navegação completa e atualiza menus e permissões. O login limpa o contexto da conta anterior e mantém o fluxo de perfil/2FA existente.
- O seletor pesquisável Empresa / filial ativa fica somente na navbar dos layouts administrativo e mobile, inclusive nas páginas de formulário. A faixa adicional e os filtros duplicados das listagens de funcionários, veículos, movimentações e romaneios foram removidos. Exibe somente empresas e filiais autorizadas. Há confirmação antes da troca quando existem alterações não salvas.
- Uma troca efetiva confirmada pelo servidor abre SweetAlert de sucesso na dashboard, com empresa e filial selecionadas. A mensagem não se repete ao navegar nem ao selecionar o mesmo contexto.
- Movimentações e seus romaneios pertencem à **filial de destino**. É possível receber veículo de outra filial autorizada sem liberar seu cadastro para edição no contexto de destino.
- Empresas sem filiais operam normalmente. Não são criadas filiais fictícias nem concessões automáticas.

## Propriedade e implementação

`config/operational_context.php` descreve a propriedade operacional de frota, funcionários, fornecedores e estoque, incluindo registros dependentes. `OperationalScope` restringe consultas e vínculos de URL. `OperationalContext::guard` protege gravações Eloquent, inclusive quando uma rotina remove escopos da consulta. Consultas SQL de relatórios de estoque aplicam a mesma filial explicitamente.

Novos registros com propriedade direta recebem a filial ativa quando o campo não é informado. Alterar a propriedade para outra filial exige operar na visão da empresa, observadas as autorizações do módulo. Transferências de estoque entre filiais e sua reversão exigem a visão da empresa para manter o par consistente.

Catálogos compartilhados, como combustíveis, marcas, classificações e catálogo de produtos, não possuem propriedade por filial. Administração de empresas, filiais e permissões segue suas permissões próprias. Selecionar um contexto não concede ações de módulo.

Pneus passam a ter `obra_id` opcional. A migration aditiva preenche a filial dos pneus montados a partir do veículo; estoque sem vínculo continua na visão da empresa. Montagens e trocas mantêm esse vínculo. A migration foi aplicada no ambiente local.

## Sessões e PWA

O frontend envia `X-Operational-Context` com usuário, empresa e filial. Uma tela antiga não pode gravar silenciosamente depois da troca: o servidor exige recarregar. Outras abas recebem a mudança por evento de armazenamento ou ao recuperar foco.

O contexto mobile e as partições Dexie incluem a filial quando selecionada. Filas de outras partições são preservadas. O servidor rejeita sincronização com contexto diferente da sessão. A troca de contexto fica indisponível sem conexão ou em modo offline forçado.

## Evidências

Correção da navbar e SweetAlert: 16 testes / 281 asserções e build aprovados. Navegador confirmou um único seletor, ausência do filtro duplicado na lista de funcionários e SweetAlert após a troca para Filial 2 e retorno à Filial 1; a navegação seguinte não repetiu o aviso.

- Regressão PHP: 187 testes e 1.743 asserções aprovados.
- MySQL 8.4.7 descartável: 9 testes de contexto e 121 asserções aprovados.
- Frontend: 10 testes aprovados; build Vite/PWA validado.
- Verificação final dos seletores atuais/legados e 2FA: 24 testes e 313 asserções aprovados após o último ajuste de redirecionamento.
- Navegador: troca pelo seletor do cadastro abriu a dashboard da Filial 2 (2 veículos e 7 funcionários); visão geral exibiu 7 veículos e 21 funcionários. Contexto original Filial 1 restaurado ao final.
- Testes incluem URL direta, CRUD, documentos dependentes, destino de movimentação, SQL de estoque, revogação de vínculo, formulário antigo e identificação de contexto mobile.

Após o usuário concluir novamente o 2FA, a revisão autenticada confirmou os cadastros de funcionário e veículo com Filial 2 preenchida e protegida pelo contexto ativo, e o destino da nova movimentação também preenchido como Filial 2. A lista de movimentações exibiu somente os dois veículos dessa filial. Nenhum formulário foi salvo e o contexto escolhido pelo usuário foi preservado.

Sincronização offline em dispositivo físico permanece para homologação de campo. A revisão não alterou vínculos de acesso nem registros operacionais reais.
