# Desempenho da gestão de pneus

Medido em 26/12/2026 com `tests/Homologacao/PneuDesempenhoMySqlTest.php`: MySQL 8.3 descartável, PHP 8.2 sem Xdebug, no computador de desenvolvimento. No servidor os números serão outros; use-os para comparar antes e depois.

**Volume:** duas empresas, cada uma com 5 mil pneus, cerca de 40 mil movimentações, 20 mil inspeções, 200 veículos e 50 mil medições de km.

| p95 | Sem os índices novos | Com os índices novos | Meta proposta |
|---|---:|---:|---:|
| Contagem por situação | 6 ms | 4 ms | |
| Saldo por medida | 7 ms | 4 ms | |
| Maior km por veículo | 179 ms | 4 ms | |
| Tela: catálogo | 47 ms | 38 ms | 1,5 s |
| Tela: painel | 268 ms | 121 ms | 1,5 s |
| Tela: alertas | 67 ms | 66 ms | 1,5 s |
| Tela: indicadores, por veículo¹ | 1.497 ms | 1.109 ms | 1,5 s |
| Tela: diagnóstico¹ | 308 ms | 367 ms | 1,5 s |
| CPK de 500 pneus | 192 ms | 115 ms | |
| Avaliação de 5 mil pneus | não medida | 2,8 s (uma execução) | 60 s |

¹ Medida em outra execução, no mesmo dia. A de indicadores é a mais pesada: calcula todos os pneus da empresa a cada abertura. O diagnóstico lê o histórico uma vez e só calcula os pneus com sequência de eventos incompleta.

### Com uma filial ativa
Medido em 27/12/2026, no mesmo volume, mais 40 mil operações no registro por empresa. A filial tem metade dos pneus e dos veículos.

| Tela, p95 | Empresa inteira | Filial ativa |
|---|---:|---:|
| Catálogo | 38 ms | 114 ms |
| Painel | 206 ms | 116 ms |
| Alertas | 40 ms | 59 ms |
| Indicadores, por veículo | 1.367 ms | 803 ms |
| Diagnóstico | 520 ms | 440 ms |
| Registro | 88 ms | 207 ms |

### Em MariaDB
Medido em 28/12/2026 no MariaDB 11.4, com o mesmo volume e os índices novos.

| Tela, p95 | Empresa inteira | Filial ativa |
|---|---:|---:|
| Catálogo | 55 ms | 104 ms |
| Painel | 98 ms | 188 ms |
| Alertas | 43 ms | 71 ms |
| Indicadores, por veículo | 1.339 ms | 1.403 ms |
| Diagnóstico | 1.142 ms | 223 ms |
| Registro | 192 ms | 576 ms |

A avaliação dos 5 mil pneus levou 2,3 s. Indicadores passa perto da meta: em um servidor mais lento, com milhares de pneus, é a primeira tela a conferir.

As metas são uma proposta e o teste falha se forem ultrapassadas. Falta a equipe confirmá-las no servidor final.

## Índices
- `pneus (company_id, deleted_at, situacao, medida)`: contagens respondidas só pelo índice.
- `veiculo_quilometragems (veiculo_id, quilometragem_nova)` e `veiculo_horimetro (veiculo_id, horimetro_novo)`: a maior medição de cada veículo sem ler todas as linhas.
- Inspeções e movimentações por pneu, montagem ativa, posição e alertas abertos já tinham índice.

## Consultas por página
Catálogo, painel, alertas e mapa de pneus do veículo fazem o mesmo número de consultas com 1 ou com 20 pneus. Quem garante é `PneuPainelTest::test_numero_de_consultas_nao_cresce_com_os_pneus`.

## Medir de novo
```powershell
$env:XDEBUG_MODE='off'; $env:PNEU_MEDIR='1'
powershell -File scripts/test-mysql.ps1 -MysqlBin 'C:\wamp64\bin\mysql\mysql8.3.0\bin' -Filtro 'PneuDesempenho'
```
Para medir em MariaDB, aponte `-MysqlBin` para a pasta `bin` dele.
