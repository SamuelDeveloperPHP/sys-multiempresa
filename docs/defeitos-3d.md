# Defeitos 3D

O motorista toca a peça com defeito no modelo 3D do veículo, pelo app ou pelo painel. A equipe trata o defeito em **Frota > Defeitos 3D** até ele ser resolvido.

## Gravidade e prazo
A gravidade responde a uma pergunta: dá para rodar?

| Gravidade | Significa | Prazo padrão |
|---|---|---:|
| Crítica | Não dá para rodar | 24 horas |
| Alta | Roda com risco | 3 dias |
| Média | Roda, mas precisa de reparo | 7 dias |
| Baixa | Só aparência | 30 dias |

- Cada empresa muda os prazos no botão **Prazos**. A mudança vale para os próximos defeitos.
- O prazo conta em horas corridas, a partir de quando o defeito **chega ao sistema**. Um defeito registrado sem internet começa a contar no envio, porque antes disso ninguém podia vê-lo.
- Mudar a gravidade refaz o prazo. Se alguém escolheu o prazo à mão, ele fica.
- Mudar o prazo à mão exige o motivo e uma data futura.
- Defeito sem gravidade informada (app desatualizado) entra como média.
- Defeitos registrados antes desta versão ficam sem prazo até alguém mudar a gravidade ou o prazo.

## Situações

| De | Para | O que é pedido |
|---|---|---|
| Aberto | Em andamento | nada |
| Aberto ou em andamento | Resolvido | o que foi feito |
| Aberto ou em andamento | Cancelado | o motivo |
| Em andamento | Aberto | nada; não vale se há manutenção em aberto |
| Resolvido ou cancelado | Aberto | por que foi reaberto; o prazo recomeça |

O responsável é um usuário ativo com permissão de editar no módulo Defeitos 3D. Toda mudança fica no histórico do defeito, com quem e quando. O motorista vê no app a situação e o que foi feito.

## Ligação com a manutenção
Um defeito pode abrir uma manutenção corretiva ou entrar em uma que já está aberta no mesmo veículo. Uma manutenção pode cuidar de vários defeitos.

| Na manutenção | No defeito |
|---|---|
| Concluída | Resolvido, com a data de conclusão informada |
| Cancelada ou removida | Volta para aberto e pode ter outra manutenção |
| Reaberta depois de concluída | Volta para em andamento |
| Retomada depois de cancelada | Volta para em andamento, se o defeito ainda está aberto e sem outra manutenção |

Isso vale em qualquer tela que altere a manutenção. Se alguém resolveu o defeito à mão, mexer na manutenção não muda o defeito.
