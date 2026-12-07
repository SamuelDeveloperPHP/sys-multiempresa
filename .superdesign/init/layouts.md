<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sistema de gestão de frotas e locação de veículos</title>
    <meta name="description" content="Gerencie veículos, locações, vistorias, manutenções e pneus em um só painel. Integre rastreadores veiculares e consulte dados de telemetria.">
    <link rel="canonical" href="{{ route('fleet.home') }}">
    <link rel="stylesheet" href="{{ asset('css/fleet-site.css') }}">
</head>
<body>
<header class="site-header">
    <div class="wrap navigation">
        <a class="brand" href="{{ route('fleet.home') }}">Gestão de Frotas</a>
        <nav aria-label="Navegação principal">
            <a href="#recursos">Recursos</a>
            <a href="#demonstracao">Demonstração</a>
            @auth
                <a href="{{ route('dashboard') }}">Meu painel</a>
            @else
                <a href="{{ route('login') }}">Entrar</a>
            @endauth
        </nav>
    </div>
</header>
<main>
    <section class="hero wrap">
        <div>
            <h1>Sistema de gestão de frotas para empresas</h1>
            <p class="lead">Saiba quais veículos estão disponíveis, acompanhe retiradas e devoluções e consulte o histórico de locações, vistorias, manutenções e pneus em um só painel.</p>
            <a class="button" href="#demonstracao">Ver como funciona</a>
        </div>
        <section class="overview" aria-labelledby="overview-title">
            <div class="overview-header">
                <h2 id="overview-title">Visão da frota</h2>
                <small>Dados ilustrativos</small>
            </div>
            <dl class="metrics">
                <div><dt>Veículos</dt><dd>24</dd></div>
                <div><dt>Disponíveis</dt><dd>8</dd></div>
                <div><dt>Em locação</dt><dd>13</dd></div>
            </dl>
            <table>
                <thead><tr><th scope="col">Veículo</th><th scope="col">Situação</th></tr></thead>
                <tbody>
                    <tr><td>Caminhão baú</td><td><span class="status">Em locação</span></td></tr>
                    <tr><td>Van de passageiros</td><td><span class="status available">Disponível</span></td></tr>
                    <tr><td>Utilitário</td><td><span class="status maintenance">Em manutenção</span></td></tr>
                </tbody>
            </table>
        </section>
    </section>

    <section class="demo" id="demonstracao">
        <div class="wrap">
            <h2>Veja como funciona o ciclo de locação</h2>
            <p>Na retirada, o veículo sai vinculado à locação. Na devolução, a vistoria registra as condições do veículo e indica se ele pode voltar à frota ou precisa passar pela oficina.</p>
            <iframe src="{{ route('fleet.demo') }}" title="Simulação do pátio com retirada, vistoria e oficina" loading="lazy"></iframe>
            <a class="demo-link" href="{{ route('fleet.demo') }}">Abrir demonstração em tela inteira</a>
        </div>
    </section>

    <section class="wrap features" id="recursos">
        <h2>O que você pode controlar na sua frota</h2>
        <div class="feature-grid">
            <article><h3>Disponibilidade e locações</h3><p>Consulte a locação ativa e o histórico de retiradas e devoluções na ficha de cada veículo.</p></article>
            <article><h3>Manutenção de veículos</h3><p>Acompanhe os serviços preventivos e corretivos e consulte o que já foi feito em cada veículo.</p></article>
            <article><h3>Gestão de pneus</h3><p>Consulte o estoque, a posição de montagem e o histórico de inspeções de cada pneu.</p></article>
            <article><h3>Rastreamento e telemetria</h3><p>Integre rastreadores veiculares para consultar posição GPS, velocidade, ignição e hodômetro, conforme os dados fornecidos pelo provedor.</p><p><strong>A integração requer credenciais de acesso do seu provedor de rastreamento.</strong></p></article>
        </div>
    </section>
</main>
<footer class="site-footer">
    <div class="wrap navigation">
        <span class="brand">Gestão de Frotas</span>
        @guest
            @if (Route::has('register'))
                <a href="{{ route('register') }}">Criar conta</a>
            @endif
        @endguest
    </div>
</footer>
</body>
</html>
