# Integridade do cenário de frota — 2026-11-29

Banco autorizado: MySQL local `sys_engeativos`, empresa 1. Preservados usuários, empresas, permissões, filiais e funcionários existentes.

Quantidades conferidas:

| Cadastro | Registros |
| --- | ---: |
| Veículos | 7 |
| Locações / corretivas / preventivas realizadas | 21 cada |
| Hodômetro / horímetro / diário / abastecimento | 21 cada |
| Planos / itens planejados / serviços executados | 7 / 21 / 42 |
| Templates / execuções de checklist / respostas | 7 / 21 / 105 |
| Depreciações calculadas | 21 |
| Documentos legais / técnicos / seguros / IPVA / tacógrafo / imagens | 7 cada |
| Pneus / montagens ativas / inspeções | 72 / 51 / 153 |
| Pneus em estoque | 21 |
| Produtos / movimentos / saldos de estoque | 7 / 14 / 7 |

Cada produto possui entrada igual aos pneus montados mais três reservas e saída igual aos pneus montados. Saldo final de três por produto, total 21, conciliado com cadastro de pneus em estoque.

Quilometragens ascendentes: 20.000, 30.000, 40.000 km. Locações encerradas sem sobreposição. Diários fechados com data e hora completas. Corretivas/revisões após devolução. Checklist contém ambas as datas canônicas, versão e snapshot do template, mais respostas normalizadas. Depreciação usa o calculador existente com aquisição/residual/vida útil fictícios: fechamento dos meses passados e data atual no mês corrente.

Diagnóstico `frota:diagnosticar-integridade --company=1 --json --fail-on-issues`: zero inconsistências. Reexecução do mock: zero novos veículos ou históricos. Nenhuma migration ou alteração de estrutura necessária.
