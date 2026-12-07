# Reinicialização da demonstração

Banco autorizado: MySQL local `sys_engeativos`, exclusivamente neste projeto. Não acessar ou modificar os outros schemas do WAMP.

O usuário autorizou explicitamente remover funcionários, anexos/documentos, filiais e, posteriormente, todo o estoque e os veículos. Os vínculos obrigatórios do estoque impediam reiniciar as filiais isoladamente sem perdas adicionais; o escopo foi esclarecido antes da execução.

`demo:reiniciar-operacao` salva um backup integral por streaming, verifica contagens, mantém a limpeza e a carga em transação e reativa as FKs em `finally`. FKs sobreviventes anuláveis são tratadas; dependências obrigatórias fora do escopo abortam a operação. Novas referências são conferidas antes do commit. AUTO_INCREMENT é ajustado após o commit por causa do commit implícito de ALTER no MySQL.

Resultado esperado: filiais IDs 1–3; funcionários IDs 1–21 (7 por filial); cadastros de frota/estoque vazios; empresa e acessos preservados. Setor e funções mínimos são criados para os funcionários de demonstração.

Procedimento e localização do backup descritos em `../sde/cadastros-demonstracao.md`.

## Compatibilidade legada

A validação MySQL identificou `funcao_funcionarios.codigo` obrigatório e `funcionarios.genero` varchar(3); o mock usa códigos DEMO e gênero NI. O schema real foi validado em tabelas temporárias da conexão antes da execução final. Há tabelas legadas não transacionais: a recuperação integral depende do backup, mesmo com DB::transaction. O primeiro backup integral preserva o estado anterior à tentativa que falhou por código obrigatório; não descartar esse arquivo.
