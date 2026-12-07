# Romaneio — backlog proposto

Atualização 29/11/2026: o usuário aprovou seguir o backlog e foi implementada a base ROM-001–011. Política aplicada: aprovação própria proibida sem override, recibo explícito de ciência separado da carga física, identificação pela sessão, permissões configuradas por administrador. ROM-012 tem testes SQLite/MySQL/frontend e requer homologação em dispositivos antes de liberação operacional; detalhes em `docs/romaneios-operacao.md`. O texto abaixo preserva o histórico da proposta inicial.

Solicitação: preparar backlog após implementar Movimentações. Público: gestor, responsável pela aprovação e motorista da frota com PWA/WebView. Problema: garantir ciência da versão correta do documento antes da operação, sem confundir entrega de notificação/abertura com confirmação do motorista.

Backlog completo em `docs/backlog-romaneio-carga-pwa.md`: três opções de escopo, recomendação incremental, doze itens com prioridades/dependências/aceite, fluxo versionado e cenários de concorrência/offline/ownership. Prioridade inicial: contrato de aprovação, snapshot imutável, entrega confiável e confirmação online idempotente; depois reconciliação offline e acompanhamento.

Hipóteses de produto e políticas ainda para refinamento estão declaradas; o usuário pediu planejamento, não implementação do romaneio. Não foi definido prazo comercial nem obrigações fiscais/assinatura presumidas.
