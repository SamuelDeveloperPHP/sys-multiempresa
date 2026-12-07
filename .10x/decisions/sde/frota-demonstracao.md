# Frota demonstrativa — 2026-11-29

Solicitação: sete caminhões/vans com três registros por histórico operacional e módulos vinculados completos para apresentação.

- Implementado `demo:popular-frota --company=1`; simulação por padrão, gravação com `--execute`.
- Cenário aditivo e restrito a local/teste. MySQL exige localhost e banco sys_engeativos. Não chama o reset da operação.
- Backup privado verificado antes da execução. Repetição de cenário existente preserva os registros; histórico parcial é recusado.
- Quatro caminhões e três vans, distribuídos 3/2/2 entre as três filiais fictícias existentes. Condutores pertencem à filial do veículo.
- Três locações encerradas, corretivas concluídas, revisões preventivas, leituras de km/horas, diários encerrados, abastecimentos, checklists e snapshots de depreciação por veículo.
- Sete planos com três ciclos cada; itens de revisão executados e checklists com cinco respostas normalizadas.
- Pneus montados por `PneuOperationService`; saldos de estoque calculados pelo observer de movimentações. Reserva de três pneus por veículo.
- Arquivos PDF e PNG locais válidos, explicitamente demonstrativos, servidos pelas rotas privadas existentes. Nomes comerciais não representam especificações ou preços reais.
- Telas de lista, formulário, detalhes e histórico de veículos usam o mesmo layout claro de funcionários e landing page; rótulos visíveis adaptados para filiais.

Validação: 20 testes da frota, 447 asserções; build Vite aprovado; navegação autenticada confirmou corretivas, preventivas, depreciação e posições de pneus. Diagnóstico real: zero grupos de inconsistência.

Banco local populado. Backup anterior à inclusão: `storage/app/private/demo-backups/frota-20261129-104829-2572ff.json.gz`. Backup após inclusão e antes do alinhamento das referências mensais: `frota-20261129-105102-f09470.json.gz`. A primeira tentativa foi integralmente revertida pelo banco por exigir data/hora completa no diário; o formato foi corrigido. Não se reiniciaram chaves ou dados existentes.
