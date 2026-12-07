# CO₂ e abastecimentos — 2026-11-29

Implementado cálculo único em `CalculadorEmissoesCombustivel` para o painel geral e os detalhes do veículo. Usa combustível registrado no abastecimento e data da operação; o combustível padrão do veículo apenas sugere o preenchimento de um novo lançamento.

Base dos componentes: MMA, Inventário rodoviário 2013, tabela 9, disponibilizado pela Sudema. A referência é identificada na interface; não se afirma usar a ferramenta GHG Protocol mais recente. Diesel puro 2,603; biodiesel 2,431; gasolina A 2,212; etanol anidro 1,526; hidratado 1,457, todos kg CO₂/L.

Misturas por período em `config/frota_emissoes.php`, com links ANP: diesel B12/B14/B15; gasolina comum/aditivada E27/E30/E32; premium E25. E32 temporário por 180 dias a partir de 01/08/2026, sem presumir prorrogação após 27/01/2027. Datas anteriores aos períodos suportados e combustíveis sem fator ficam pendentes. Misturas manuais permanecem editáveis sem substituição pelo catálogo padrão.

Fóssil = L × (1 − fração bio) × fator fóssil. Biogênico = L × fração bio × fator bio, informado separadamente. Cálculo de combustão direta; não contém CH₄, N₂O, ciclo de vida ou total em CO₂e.

Removidos fatores genéricos divergentes por busca parcial de texto. Legado só resolve por nome exato; referências removidas logicamente ainda servem ao histórico. Totais parciais mostram quantidade de pendências e não significam emissão zero. Não há arredondamento intermediário nos fatores; totais globais usam valores brutos antes de arredondar.

Abastecimentos: seletor de combustível, sugestão pelo veículo, prévia de CO₂, total calculado novamente no servidor e validação de quantidade/leituras. Consumo usa soma dos intervalos declarados nos mesmos registros e só é exibido com leituras válidas em todos eles. Corrigido o componente de campo para não remontar a cada tecla; data inicial respeita horário local do navegador.

Migration exclusiva aplicada no banco local: `2026_11_29_120000_add_emission_reference_to_combustiveis`. Comando `frota:preparar-emissoes --execute` fez backup privado e incluiu referências sem sobrescrever personalizações. Corrigiu apenas os fatores zerados do combustível demonstrativo, mantendo o ID e os 21 abastecimentos vinculados. Backup: `storage/app/private/demo-backups/emissoes-20261129-110734-6864be.json.gz`.

Conferência autenticada: sete veículos, 2.718 L, R$ 16.715,70; caminhões 2,67 km/L e vans 10,48 km/L. Simulador exibiu para 100 L de B15 221,255 kg fóssil e 36,465 kg biogênico. Testes: 26 testes / 507 asserções, incluindo API móvel.
