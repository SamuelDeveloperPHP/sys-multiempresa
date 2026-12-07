import { Link } from '@inertiajs/react';
import '../../css/fleet-auth.css';

export default function FleetAuthLayout({ children }) {
    return (
        <div className="fleet-auth">
            <header className="fleet-auth-header">
                <Link href="/" className="fleet-auth-brand" aria-label="Gestão de Frotas, início">
                    <span className="fleet-auth-mark" aria-hidden="true">F</span>
                    Gestão de Frotas
                </Link>
                <Link href="/" className="fleet-auth-back">
                    <span aria-hidden="true">←</span> Voltar ao início
                </Link>
            </header>

            <main className="fleet-auth-main">
                <section className="fleet-auth-story" aria-labelledby="fleet-auth-title">
                    <p className="fleet-auth-eyebrow">Do pátio à estrada</p>
                    <h1 id="fleet-auth-title">Sua frota em movimento.<br />Sua gestão no controle.</h1>
                    <p className="fleet-auth-description">
                        Acompanhe os veículos, organize as manutenções e consulte
                        o histórico da sua operação em um só lugar.
                    </p>
                    <figure className="fleet-auth-scene">
                        <img
                            src="/imagens/patio-godot.png"
                            width="1440"
                            height="900"
                            alt="Pátio isométrico com oficina, vistoria, ônibus, vans e caminhões."
                            decoding="async"
                        />
                        <figcaption>Ilustração do fluxo de atendimento da frota.</figcaption>
                    </figure>
                    <div className="fleet-auth-capabilities">
                        <span>Veículos e disponibilidade</span>
                        <span>Manutenção e vistorias</span>
                        <span>Histórico da operação</span>
                    </div>
                </section>

                <section className="fleet-login-card" aria-labelledby="fleet-login-title">
                    <div className="fleet-login-kicker">
                        <i className="fa-solid fa-truck" aria-hidden="true" />
                        Acesso ao sistema
                    </div>
                    {children}
                </section>
            </main>
            <footer className="fleet-auth-footer">Gestão de Frotas · Informação para cada decisão da sua operação.</footer>
        </div>
    );
}
