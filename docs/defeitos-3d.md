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

## Fotos
- **No app:** até 3 por defeito, só pela câmera, como nas outras telas do app. Elas ficam no celular até o envio. O defeito vai primeiro e sozinho; cada foto segue em um envio próprio. Se a internet cair no meio, a oficina já tem o defeito, e as fotos vão na próxima sincronização.
- **No painel:** fotos do defeito e do conserto, até 12 por defeito no total. A imagem é reduzida no navegador antes do envio (1600 px no lado maior), o que também tira a localização gravada na foto.
- **Remover** exige a permissão de excluir no módulo. O arquivo é apagado de verdade, e o histórico guarda quem removeu.
- Os arquivos ficam em `storage/app/private/empresas/<empresa>/frota/defeitos/<defeito>`. Entram no backup diário e só abrem para quem tem acesso ao defeito.

## Defeitos do veículo
Em **Veículo > Manutenção > Defeitos 3D**, todos os defeitos aparecem marcados no modelo, com a cor da gravidade. A lista é por peça, começando pelas que têm mais defeitos em aberto. "Todos" inclui os resolvidos, em verde; os cancelados não aparecem. São mostrados os 300 mais recentes.

Um defeito apontado em outro modelo 3D não é marcado, porque o ponto cairia no lugar errado. Ele continua na lista.

No app, ao tocar em uma peça que já tem um defeito em aberto, o motorista é avisado antes de registrar outro.

## Avisos por e-mail
Configurados em **Frota > Defeitos 3D > Prazos e avisos**. Já vêm ligados.

| Aviso | Quando | Para quem |
|---|---|---|
| Não dá para rodar | defeito crítico novo, ainda sem tratamento, em até 5 minutos, a qualquer hora | lista da empresa |
| Vencem em até 24 horas | um dia antes do prazo, se o prazo era maior que um dia | lista da empresa e responsável |
| Fora do prazo | quando o prazo vence | lista da empresa e responsável |
| Sob sua responsabilidade | quando outra pessoa passa o defeito para o responsável | responsável |
| Resumo | segunda-feira, 7h, com tudo o que segue atrasado | lista da empresa |

- Fora os críticos, os avisos saem das 7h às 19h (São Paulo). O horário fica em `config/frota_defeitos.php`.
- Cada aviso sai uma vez por prazo e por destinatário. Se o prazo ou o responsável muda, volta a valer.
- Sem lista, vão para os administradores ativos e o e-mail da empresa; por último, para `FROTA_ALERTAS_EMAIL`. Quem está na lista e é responsável recebe um e-mail só.
- Se o envio falha, o sistema tenta de novo com espera crescente, até de hora em hora. Os últimos envios e o erro aparecem na mesma janela, que também tem **Enviar teste**.
- No painel, o sino mostra quantos defeitos sob a sua responsabilidade estão fora do prazo.

No servidor:

```
php artisan frota:alertar-defeitos --dry-run             # mostra o que seria avisado, sem enviar
php artisan frota:alertar-defeitos --teste --empresa=1   # envia um e-mail de teste
```
