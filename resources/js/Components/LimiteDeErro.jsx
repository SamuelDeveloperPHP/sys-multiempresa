import { Component } from 'react';

// Sem isto, um erro ao desenhar a tela deixa a página em branco.
// Usa só <a> e recarregamento: o restante do aplicativo pode estar quebrado.
export default class LimiteDeErro extends Component {
    state = { falhou: false };

    static getDerivedStateFromError() {
        return { falhou: true };
    }

    componentDidMount() {
        window.addEventListener('popstate', this.aoVoltar);
    }

    componentWillUnmount() {
        window.removeEventListener('popstate', this.aoVoltar);
    }

    aoVoltar = () => {
        if (this.state.falhou) window.location.reload();
    };

    render() {
        if (!this.state.falhou) return this.props.children;
        const inicio = window.location.pathname.startsWith('/mobile') ? '/mobile/veiculos' : '/dashboard';
        return (
            <main className="flex min-h-screen items-center justify-center bg-[#f4f8fe] p-6 text-[#17324d]">
                <section role="alert" className="w-full max-w-xl rounded-xl border border-[#dce6f4] bg-white p-8">
                    <h1 className="mb-3 text-2xl font-semibold">Esta tela parou de funcionar</h1>
                    <p className="mb-6 text-base leading-7 text-[#5e7594]">
                        O problema foi registrado. O que já estava salvo continua salvo. Se você preenchia um formulário, confira os dados antes de enviar de novo.
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <button type="button" onClick={() => window.location.reload()} className="inline-flex min-h-11 items-center rounded-lg bg-[#1554be] px-5 py-3 font-semibold text-white">
                            Recarregar a tela
                        </button>
                        <a href={inicio} className="inline-flex min-h-11 items-center rounded-lg border border-[#c5d5ea] px-5 py-3 font-semibold text-[#1554be]">
                            Voltar ao início
                        </a>
                    </div>
                </section>
            </main>
        );
    }
}
