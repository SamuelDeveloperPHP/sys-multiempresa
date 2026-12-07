# Empresa, filiais opcionais e filtros

Atualização de 30/11/2026. A empresa é o contexto obrigatório; selecionar uma filial é opcional e restringe o contexto operacional. Não é necessário criar filial fictícia para operar a frota. Contrato atual: [Contexto operacional](contexto-operacional.md).

## Seleção de ambiente

`/companies/select` apresenta empresas ativas vinculadas ao usuário. A empresa atual abre selecionada; a opção **Continuar na empresa, sem selecionar filial** limpa a referência de filial e segue para a dashboard. Não depende de a empresa ter filiais. O login continua indo direto à dashboard após o fluxo 2FA, sem impor seleção inicial.

Cada empresa carrega suas próprias filiais, independentemente do contexto anterior. Usuários com permissão de listar o cadastro Filiais podem consultar também unidades sem vínculo, identificadas como **Sem vínculo de acesso**, com seleção desabilitada. Outros usuários veem apenas filiais vinculadas. Empresa sem filiais e usuário sem vínculos têm mensagens distintas.

Ver o cadastro de uma filial não concede operar seus registros. Selecionar empresa não cria vínculos. Cadastro/gestão de vínculos continua em Empresas → Filiais, conforme permissão. Nenhuma concessão automática, bypass de Master ou alteração dos vínculos existentes foi feita nesta correção.

Trocar a empresa limpa a filial anterior quando nenhuma é escolhida e descarta URL pretendida antiga. O servidor verifica empresa ativa, participação do usuário, filial pertencente à empresa escolhida, exclusão lógica e vínculo. Referência revogada ou de outra empresa é descartada. A rota antiga `/obras/select` encaminha ao seletor unificado; os endpoints antigos aceitam limpar a referência.

O cabeçalho informa empresa e filial ativas. Com filial selecionada, os filtros não podem ampliar a consulta para outra filial. A visão geral da empresa inclui suas filiais. A troca recarrega o sistema e abre a dashboard, sem ampliar permissões de módulos.

## Filtros de frota e funcionários

Veículos, funcionários, movimentações e romaneios distinguem três situações:

- Todas: consulta os registros permitidos da empresa atual, com ou sem filial.
- Somente empresa / sem filial: aplica `IS NULL` ao vínculo correspondente.
- Filial específica: aplica seu ID, validado na empresa atual e não excluído.

Movimentações considera a filial de destino da última movimentação exibida no índice por veículo; romaneios considera o destino da movimentação vinculada. Nenhum endereço de origem/destino depende de uma filial. Os campos de filial do formulário de movimentação estão identificados como opcionais.

O valor técnico `sem_filial` pertence apenas aos filtros de consulta; cadastros continuam gravando `NULL`, nunca esse texto em uma FK. IDs de filial de outra empresa são rejeitados. Regras específicas de isolamento e autorização continuam válidas; o filtro Todas não concede operar registros de unidades sem vínculo.

## Evidências

Testes automatizados incluem cenário sem filiais, empresa inativa, catálogo sem concessão, seleção de filial de outra empresa já vinculada, seleção indevida negada, limpeza de referência/URL antiga, referência revogada e consultas sem filial. Revisão no navegador confirmou as três filiais locais visíveis para consulta do Master e o filtro sem filial. Nenhuma movimentação real foi alterada para realizar a verificação.
