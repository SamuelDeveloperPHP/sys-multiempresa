# Contexto operacional global — 30/11/2026

Solicitação: empresa como visão consolidada e filial como isolamento operacional, com recarga e dashboard na troca. O usuário definiu filial de destino como proprietária das movimentações.

Decisão: mapa central de propriedade, escopo Eloquent e guarda de gravação ativados no ciclo HTTP autenticado. Middleware antes dos bindings e após 2FA valida vínculos e rejeita telas com chave de contexto antiga. Remove atributos ao finalizar para não contaminar processos persistentes ou testes.

Dependentes usam a propriedade dos pais; SQL de estoque aplica filial explicitamente. Catálogos compartilhados e administração de acessos permanecem fora do isolamento por filial. Pneu recebeu FK opcional aditiva, preenchida para montagens existentes, sem reset.

Seletor React pesquisável compartilhado cobre cadastros e edições; troca usa recarga completa para dashboard. Partições e cabeçalhos PWA incluem a filial e preservam filas de outros contextos.

Evidência: 187 testes PHP / 1.743 asserções, 9 cenários MySQL / 121 asserções, 10 testes frontend, build e revisão autenticada. Ver `docs/contexto-operacional.md`. Sem alteração de grants, commit ou publicação. Homologação offline em dispositivo físico pendente.
