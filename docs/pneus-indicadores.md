# Indicadores de pneus

Tela **Pneus > Indicadores** e planilha exportada. As duas usam o mesmo cálculo (`App\Services\Frota\Pneus\IndicadoresPneus`) e os mesmos filtros.

## Custo e rodagem desde a compra
Não dependem do período: consideram toda a vida registrada do pneu.

| Indicador | Fórmula |
|---|---|
| Custo do pneu | valor de compra + recapagens + consertos |
| Rodado do pneu | soma de (medição na saída − medição na entrada) de cada montagem; se ainda está montado, vai até a medição atual do veículo |
| CPK ou CPH do grupo | **soma dos custos ÷ soma do rodado**; nunca a média dos CPKs |
| Rendimento por vida | rodado médio das vidas **encerradas** (recapadas ou sucateadas); a vida em curso não entra na média |

Km e horas nunca se somam: cada unidade tem suas linhas e seu total.

Com uma filial ativa, só entram os pneus que são dela hoje, com o custo e a rodagem da vida toda, inclusive o que rodaram em outras filiais. Por veículo, os de fora ficam somados em "Veículos fora desta filial".

### Como o custo é dividido
- **Marca, medida e pneu:** custo inteiro do pneu.
- **Veículo:** o custo do pneu é repartido na proporção do que ele rodou em cada veículo.
- **Vida:** a compra fica na primeira vida conhecida; cada recapagem, na vida que ela abre; cada conserto, na vida em que ocorreu. Vida que ainda não rodou não aparece, nem o custo dela. Por isso o total por vida pode ser menor que os outros.

O mesmo pneu pode aparecer em mais de um veículo ou vida. No total ele conta uma vez só.

### O que fica fora da conta
A tela e a planilha mostram quantos pneus ficaram fora e por quê. Cada pneu conta em um motivo, nesta ordem:
1. **Medição incompleta:** algum trecho sem medição, com medição que volta para trás ou com unidade trocada. A ficha do pneu explica e permite corrigir.
2. **Usado em km e em horas:** o custo é um só e não dá para dividir.
3. **Sem rodagem.**
4. **Sem valor de compra ou de alguma recapagem:** o custo pareceria menor do que é.

Conserto sem valor não tira o pneu da conta.

## Serviços e sucateamento no período
As duas datas estão incluídas.

| Indicador | Fórmula |
|---|---|
| Total de recapagens ou consertos | soma dos valores com data no período |
| Média | total ÷ quantidade **com valor informado**; os sem valor são contados à parte |
| Taxa de sucateamento | sucateados no período ÷ pneus em serviço no período |

Está **em serviço no período** o pneu que entrou até a data final e não foi sucateado antes da data inicial. A entrada é a primeira destas datas: compra, primeiro serviço registrado ou cadastro. Pneu em sucata sem a data do sucateamento não entra na taxa.

Os filtros de marca, medida e situação valem para tudo, inclusive a taxa: com "Sucateados", ela só considera pneus já sucateados.
