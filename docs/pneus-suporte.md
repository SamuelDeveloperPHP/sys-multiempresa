# Suporte: problemas com pneus

Para quem atende o usuário. Todos os passos usam a tela; os comandos do servidor são só para quem tem acesso a ele.

## Por onde começar
1. **Pneus > Registro.** Filtre pelo número de fogo. Mostra quem alterou o pneu, quando, por onde (painel, aplicativo ou rotina do servidor), o que mudou e o motivo.
2. **Pneus > Diagnóstico.** Lista os dados que se contradizem. Quando o histórico mostra a resposta, há um botão **Corrigir**, que pede o motivo e fica registrado.
3. **Ficha do pneu.** Histórico completo e medições com problema.

O Registro começa na versão que criou essa tela. Alterações mais antigas aparecem só no histórico da ficha.

## Filial ativa
Com uma filial selecionada no topo da tela, o catálogo, o painel, os alertas, os indicadores, o Registro e o Diagnóstico mostram só os pneus dela. Na **Visão geral da empresa**, mostram todos.

| Caso | O que acontece |
|---|---|
| Qual é a filial do pneu | A do cadastro dele hoje. Montar o pneu em um veículo passa o pneu para a filial do veículo |
| Pneu que mudou de filial | O histórico, os alertas e os custos vão com ele. A filial antiga deixa de ver, inclusive o que foi registrado antes |
| Veículo que mudou de filial com pneus montados | Os pneus montados **vão junto**, na mesma gravação, e a mudança fica no Registro. Pneu em estoque, conserto ou recapadora não muda |
| Veículo que ficou sem filial | Os pneus montados também ficam sem filial. Quando o veículo ganhar uma filial, eles vão junto |
| Locação ou movimentação do veículo | Não muda a filial do veículo nem a dos pneus. Só muda quem altera a filial no cadastro do veículo |
| Pneu que ficou na filial antiga antes desta regra | Aparece no Diagnóstico como "Pneu em filial diferente do veículo" |
| Pneu sem filial | Só aparece na visão da empresa |
| Troca com pneus que hoje são de filiais diferentes | Cada filial vê a operação só com o pneu dela; a visão da empresa mostra os dois |
| Veículo de outra filial no histórico do pneu | Aparece como "Veículo fora desta filial". Nos indicadores por veículo, todos eles ficam em uma linha só |
| Estoque mínimo | É da empresa: o mínimo e o alerta dele só aparecem na visão da empresa. Na filial, o painel mostra só o saldo dela |
| Números de fogo parecidos | Na filial, só compara os pneus dela. Para achar repetição entre filiais, use a visão da empresa |

**Corrigir** no Diagnóstico só aceita pneu da filial selecionada. Se a correção depende de um veículo de fora dela, o caso aparece sem o botão: use a visão da empresa.

Continuam valendo para a empresa inteira, com ou sem filial: as regras, **Avaliar agora**, os e-mails de alerta com o histórico de envios, e os comandos do servidor.

## Situações comuns

### Pneu duplicado
O sistema não aceita dois pneus com o mesmo número de fogo na mesma empresa, nem se um deles foi removido. Números que só diferem nos espaços ("N 7" e "N7") aparecem no Diagnóstico.
1. Confira no pneu a marca, a medida e o DOT.
2. São dois pneus: corrija o número do que foi digitado errado em **Editar**.
3. É o mesmo pneu: mantenha o cadastro com mais histórico. O outro pode ser removido se não tiver histórico; se tiver, sucateie-o explicando na observação. O sistema não junta dois históricos.

### "A posição já está ocupada" ou "Outro usuário alterou este pneu ou posição"
Alguém mexeu no mesmo pneu ou veículo antes. Nada foi salvo na segunda tentativa.
1. Atualize a tela do veículo e veja o pneu que está na posição.
2. Se o pneu da tela não é o que está no veículo, use **Trocar**, que registra a saída e a entrada juntas.
3. Se a posição parece vazia, abra o Diagnóstico **na visão geral da empresa**: o caso é "Posição ocupada por pneu não montado" ou "Pneu em filial diferente do veículo".

### "Este pneu mudou depois que você abriu a tela"
Outra pessoa alterou o cadastro enquanto a edição estava aberta. Volte ao catálogo, abra a edição de novo e refaça a mudança.

### Internet caiu ou o botão foi clicado duas vezes
Pode enviar de novo pelo mesmo formulário. O sistema reconhece a solicitação e registra uma vez só. Se o formulário foi fechado, confira antes no Registro se a operação entrou: um formulário novo é uma solicitação nova.

"Esta solicitação já foi registrada com outros dados" significa que a primeira tentativa entrou e o formulário foi alterado depois. Atualize a tela e confira no Registro.

### Medição inválida
A ficha mostra o aviso e o evento. Use **Corrigir**, ao lado do evento no histórico: informe o valor e a unidade certos e o motivo. O valor antigo fica guardado. Se o erro está na quilometragem do veículo, corrija primeiro lá.

### CPK diferente do esperado
1. Abra a ficha e veja se há aviso de medição. Trecho com problema não entra na conta.
2. Confira o valor de compra, das recapagens e dos consertos.
3. Compare com a mesma conta: custo total ÷ total rodado. O CPK de um grupo não é a média dos CPKs (`docs/pneus-indicadores.md`).
4. "Histórico incompleto" no Diagnóstico significa que falta uma montagem ou desmontagem. Não há correção automática, porque o sistema não sabe a data nem a medição que faltam.

### Alerta não chegou por e-mail
1. **Pneus > Alertas:** veja se o alerta existe e o histórico de envios. O e-mail diário leva só o que é novo; o resumo sai às segundas.
2. Sem alerta: confira os limites em **Regras** e clique em **Avaliar agora**.
3. Com falha de envio: use **Reenviar**. O sistema também tenta sozinho de hora em hora, por 48 horas, até 5 vezes.
4. Confira os endereços em Regras. Sem endereço, o e-mail vai para os administradores.
5. Nada foi enviado a ninguém: peça a quem cuida do servidor para conferir as tarefas agendadas e o envio (`docs/DEPLOY.md`).

### Pneu preso em veículo removido
Hoje o sistema não deixa remover veículo com pneu montado. Para casos antigos, o Diagnóstico mostra "Preso em veículo removido". A correção registra a desmontagem com a última medição do veículo e a data de hoje, e devolve o pneu ao estoque. Se a data ou a medição real for outra, corrija a medição depois, na ficha.

### Layout de pneus não pode ser trocado
O novo layout não tem uma posição que está ocupada. Faça o rodízio para uma posição que exista nos dois, ou desmonte.

## O que cada problema do Diagnóstico pede

| Problema | O que fazer |
|---|---|
| Montado sem posição | **Corrigir**: monta de novo se a última posição ainda está livre; se não, volta ao estoque |
| Posição ocupada por pneu não montado | **Corrigir**: segue o último evento do histórico |
| Preso em veículo removido | **Corrigir**: registra a desmontagem |
| Removido com posição ocupada | **Corrigir**: restaura o pneu; depois desmonte, se for o caso |
| Pneu em filial diferente do veículo | **Corrigir**, na visão da empresa: o pneu passa para a filial do veículo. Se o errado é o veículo, corrija a filial no cadastro dele. Sem o botão na visão da empresa, a filial do veículo foi removida: escolha outra no cadastro dele |
| Vida menor que a recapagem registrada | **Corrigir**: usa a vida da última recapagem |
| Posição fora do layout | Conferir: rodízio ou desmontagem |
| Pneu e veículo de empresas diferentes | Conferir com o administrador e chamar o desenvolvimento |
| Histórico incompleto | Conferir; o trecho fica fora do CPK |
| Sucata sem registro do sucateamento | Conferir; o pneu fica fora da taxa de sucateamento |
| Números de fogo parecidos | Conferir os pneus no pátio |

Antes de clicar em Corrigir, olhe o pneu ou pergunte a quem está no pátio: a correção segue o histórico, e o histórico pode estar errado.

## No servidor

```
php artisan frota:reconciliar-pneus                        # todas as empresas, só mostra
php artisan frota:reconciliar-pneus --empresa=1            # uma empresa, só mostra
php artisan frota:reconciliar-pneus --empresa=1 --aplicar  # pergunta antes de corrigir
```

Sem `--aplicar`, nada é alterado. Faça uma cópia do banco antes de aplicar. Repetir o comando é seguro: o que já foi corrigido não aparece de novo, e o que não tem resposta no histórico continua na lista.

## Quando chamar o desenvolvimento
- Empresas diferentes no mesmo pneu.
- Um problema que volta ao Diagnóstico depois de corrigido.
- Uma mudança que aparece na ficha e não aparece no Registro.

Envie o número de fogo, o veículo, o horário e a mensagem da tela.
