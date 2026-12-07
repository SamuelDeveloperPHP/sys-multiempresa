<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sistema de gestão de frotas para controlar veículos, manutenção preventiva e corretiva, abastecimentos, pneus, vistorias e locações. Conheça uma demonstração da operação.">
    <meta name="theme-color" content="#f4f8fe">
    <title>Gestão de Frotas | Disponibilidade, manutenção e custos</title>
    <link rel="canonical" href="{{ route('fleet.home') }}">
    <meta name="robots" content="index,follow">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:title" content="Gestão de Frotas | Disponibilidade, manutenção e custos">
    <meta property="og:description" content="Controle veículos, manutenção, abastecimentos, pneus, vistorias e locações em um só sistema.">
    <meta property="og:url" content="{{ route('fleet.home') }}">
    <meta property="og:image" content="{{ asset('imagens/patio-godot.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="stylesheet" href="{{ asset('css/fleet-site.css') }}?v={{ filemtime(public_path('css/fleet-site.css')) }}">
</head>
<body>
<a class="skip-link" href="#conteudo">Ir para o conteúdo</a>
<header class="site-header">
    <a class="brand" href="#" aria-label="Gestão de Frotas, início"><span class="brand-mark" aria-hidden="true">F</span>Gestão de Frotas</a>
    <nav aria-label="Navegação principal"><a href="#demonstracao">Demonstração</a><a href="#servicos">Funcionalidades</a><a href="#integracoes">Integrações</a></nav>
    <div class="header-actions"><a class="login" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Meu painel' : 'Entrar' }}</a><a class="header-demo" href="#demonstracao" data-open-demo="corrective">Ver demonstração <span aria-hidden="true">→</span></a></div>
</header>
<main id="conteudo">
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-copy">
            <p class="eyebrow hero-badge">Gestão de frotas para empresas</p>
            <h1 id="hero-title">Frota, manutenção e custos em um único sistema.</h1>
            <p class="hero-description">Acompanhe a disponibilidade dos veículos, organize as manutenções e consulte os custos da operação. Reúna abastecimentos, pneus, vistorias e locações em uma visão conectada à sua frota.</p>
            <div class="hero-actions"><a class="cta" href="#demonstracao" data-open-demo="corrective">Ver demonstração <span aria-hidden="true">→</span></a><a class="outline-cta" href="#servicos">Conhecer funcionalidades <span aria-hidden="true">›</span></a></div>
            <div class="hero-modules" aria-label="Áreas do sistema">
                <div><strong>Frota</strong><span>Veículos e histórico</span></div>
                <div><strong>Manutenção</strong><span>Preventiva e corretiva</span></div>
                <div><strong>Custos</strong><span>Abastecimentos</span></div>
                <div><strong>Vistorias</strong><span>Checklists</span></div>
                <div><strong>Operação</strong><span>Locações</span></div>
            </div>
            <p class="supporting">Para empresas com carros, vans, ônibus, caminhões e equipamentos.</p>
        </div>
        <section class="product-preview" id="demonstracao" aria-roledescription="carrossel" aria-labelledby="preview-title">
            <h2 id="preview-title" class="visually-hidden">Demonstrações de corretivas, preventivas e checklist</h2>
            <div class="deck-stage" data-carousel-stage>
                <div class="card-orbit" data-card-orbit></div>
            </div>
            <template data-card-template>
                <div class="carousel-card">
                    <div class="preview-header"><span class="demo-label">Dados demonstrativos</span><span class="record-area">Frota / Operação</span></div>
                    <div class="carousel-heading"><p data-slide-title>Manutenção corretiva</p><h2 data-document-title>Ordem de serviço</h2><p class="record-subtitle">Exemplo de registro para apresentar o fluxo</p></div>
                    <div class="carousel-track" aria-hidden="true"><span data-carousel-progress></span></div>
                    <div data-record-panel role="group" aria-roledescription="slide" aria-label="1 de 3 — Manutenção corretiva" aria-live="off" tabindex="0">
                        <div class="record-summary"><div class="record-summary-heading"><strong data-record-id></strong><span class="record-status" data-record-status></span></div><dl class="record-fields" data-record-fields></dl></div>
                        <div class="decision-note"><span class="decision-dot" aria-hidden="true"></span><div><strong>Resumo do acompanhamento</strong><p data-insight></p></div></div>
                    </div>
                </div>
            </template>
            <div class="preview-footer carousel-footer">
                <span data-carousel-status>Reprodução automática</span>
                <div class="carousel-controls">
                    <button type="button" data-carousel-previous aria-label="Slide anterior">‹</button>
                    <div class="carousel-dots" role="group" aria-label="Escolher demonstração">
                        <button type="button" data-carousel-index="0" aria-label="Mostrar corretivas" aria-current="true"></button>
                        <button type="button" data-carousel-index="1" aria-label="Mostrar preventivas" aria-current="false"></button>
                        <button type="button" data-carousel-index="2" aria-label="Mostrar checklist" aria-current="false"></button>
                    </div>
                    <button type="button" data-carousel-next aria-label="Próximo slide">›</button>
                    <button type="button" class="carousel-toggle" data-carousel-toggle>Pausar</button>
                </div>
            </div>
            <p class="preview-disclaimer">Prévias com dados fictícios para ilustrar o funcionamento do sistema.</p>
            <noscript><p class="no-script">A demonstração interativa precisa de JavaScript. Conheça as funcionalidades e o fluxo de operação nas seções abaixo.</p></noscript>
        </section>
    </section>
    <div class="scope-strip"><p>Da rotina do motorista à decisão do gestor.</p><div><span>Veículos</span><span>Manutenção</span><span>Abastecimentos</span><span>Pneus</span><span>Vistorias</span></div></div>
    <section class="decisions section-wrap" aria-labelledby="decisions-title">
        <div class="section-intro"><p class="eyebrow">Comece pelo que exige uma decisão</p><h2 id="decisions-title">A rotina muda.<br>Seu controle acompanha.</h2><p>Organize os registros por veículo e consulte as informações que sustentam cada próxima ação.</p></div>
        <div class="decision-list">
            <button type="button" data-open-demo="corrective"><span class="decision-icon warning" aria-hidden="true">!</span><span><strong>Resolver as corretivas</strong><span>Acompanhe o diagnóstico, o reparo e as pendências de cada atendimento.</span></span><span class="small-arrow" aria-hidden="true">↗</span></button>
            <button type="button" data-open-demo="preventive"><span class="decision-icon available" aria-hidden="true">✓</span><span><strong>Antecipar as preventivas</strong><span>Consulte as revisões pendentes e organize as próximas paradas.</span></span><span class="small-arrow" aria-hidden="true">↗</span></button>
            <button type="button" data-open-demo="checklist"><span class="decision-icon neutral" aria-hidden="true">✓</span><span><strong>Conferir antes da saída</strong><span>Revise o checklist do veículo e acompanhe os itens que exigem atenção.</span></span><span class="small-arrow" aria-hidden="true">↗</span></button>
        </div>
    </section>
    <section class="yard-section section-wrap" aria-labelledby="yard-title">
        <div class="yard-copy"><p class="eyebrow">O pátio faz parte da gestão</p><h2 id="yard-title">Cada movimentação<br>tem um motivo.</h2><p>Uma entrada pode exigir vistoria. Uma parada pode ser uma preventiva. Uma saída começa pela disponibilidade do veículo.</p><p>Explore o cenário para visualizar o fluxo de atendimento da frota.</p><div class="yard-flow"><span>Entrada e vistoria</span><span>Preparação e manutenção</span><span>Liberação e saída</span></div></div>
        <figure class="hero-yard" data-fleet-yard>
            <div class="yard-heading"><span>Pátio da frota</span><span class="simulation-label">Cenário ilustrativo em 3D</span></div>
            <div class="fleet-yard-view godot-yard">
                <img src="{{ asset('imagens/patio-godot.png') }}" data-yard-poster="{{ asset('imagens/patio-godot.png') }}" loading="lazy" decoding="async" width="1440" height="900" alt="Pátio isométrico com oficina, docas e operação de ônibus, vans e caminhões.">
                <iframe title="Simulação de entrada, atendimento e saída da frota" data-godot-frame data-src="{{ asset('godot/patio/index.html') }}" loading="lazy" allow="fullscreen" hidden></iframe>
                <button class="yard-start" type="button" data-start-godot>Explorar o pátio animado <span aria-hidden="true">↗</span></button>
            </div>
            <figcaption><span>Ônibus, vans e caminhões de diferentes portes.</span><span>Controle de pausa dentro da cena.</span></figcaption>
            <p data-yard-message role="status"></p>
        </figure>
    </section>
    <section class="services section-wrap" id="servicos" aria-labelledby="services-title">
        <div class="section-heading"><div><p class="eyebrow">Informação conectada ao veículo</p><h2 id="services-title">O histórico completo.<br>Em cada etapa da operação.</h2></div><p>Reúna os registros da frota para acompanhar a operação e consultar o que já foi realizado.</p></div>
        <div class="service-grid">
            <article><span class="service-tag">Planejamento</span><h3>Manutenção preventiva</h3><p>Organize planos de revisão e consulte serviços, situação e histórico de manutenção por veículo.</p></article>
            <article><span class="service-tag">Atendimento</span><h3>Manutenção corretiva</h3><p>Registre reparos e acompanhe as intervenções para consultar o histórico técnico da frota.</p></article>
            <article><span class="service-tag">Custos</span><h3>Abastecimentos e consumo</h3><p>Consulte volume abastecido, gastos e indicadores por distância para entender os custos dos veículos.</p></article>
            <article><span class="service-tag">Vida útil</span><h3>Pneus e componentes</h3><p>Organize o cadastro dos pneus e consulte movimentações, trocas e histórico de uso.</p></article>
            <article><span class="service-tag">Operação</span><h3>Locações e vistorias</h3><p>Acompanhe locações, retiradas e devoluções, com os registros de vistoria vinculados à operação.</p></article>
            <article><span class="service-tag">Rotina de campo</span><h3>Diário de bordo e checklists</h3><p>Reúna registros de utilização e verificações dos veículos para acompanhar a rotina da equipe.</p></article>
        </div>
    </section>
    <section class="integrations section-wrap" id="integracoes" aria-labelledby="integration-title">
        <div><p class="eyebrow">Rastreadores e telemetria</p><h2 id="integration-title">Conecte os dados<br>da sua operação.</h2></div>
        <div><p>O sistema pode se conectar a provedores de rastreamento veicular e telemetria. A disponibilidade dos dados depende da integração com o seu provedor.</p><p class="credential-note">São necessárias credenciais de acesso e a confirmação de compatibilidade com o serviço contratado.</p></div>
    </section>
    <section class="meeting section-wrap" aria-labelledby="meeting-title">
        <div><p class="eyebrow">Conheça o fluxo de ponta a ponta</p><h2 id="meeting-title">Da entrada do veículo<br>à próxima saída.</h2><p>Conheça o cadastro, a manutenção, os abastecimentos e o histórico de um veículo. Veja como o sistema se encaixa na rotina da sua empresa.</p></div>
        <div class="meeting-actions"><a class="cta" href="{{ auth()->check() ? route('dashboard') : route('login') }}">Acessar o sistema <span aria-hidden="true">↗</span></a><a class="secondary-link" href="#demonstracao" data-open-demo="preventive">Rever a demonstração</a></div>
    </section>
</main>
<footer><a class="brand" href="#">Gestão de Frotas</a><span>Informação para cada decisão da sua operação.</span></footer>
<script src="{{ asset('js/fleet-landing.js') }}?v={{ filemtime(public_path('js/fleet-landing.js')) }}" defer></script>
</body>
</html>
