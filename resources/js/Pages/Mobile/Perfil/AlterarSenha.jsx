// resources/js/Pages/Mobile/Perfil/AlterarSenha.jsx
// -----------------------------------------------------------------------------
// Alterar senha, no visual "Pátio".
//
//   - Só com rede.
//   - Regras na tela (offline/regrasDeSenha.js) iguais às do servidor: mínimo 8,
//     letras e números (qualquer caixa), sem sequência numérica. O servidor
//     ainda confere a senha atual e se a nova apareceu em vazamentos.
//   - O botão fica sempre ativo: ao tocar, cada campo diz o que falta.
//   - Depois de trocar: aviso com contagem de 5 s e saída da conta.
// -----------------------------------------------------------------------------

import { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import apiClient from '@/offline/api/client';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import { Aviso, Campo, RodapeDeAcoes, botao, patio } from '@/Components/Mobile/Patio';
import { errosDaTroca, forcaDaSenha, regrasDaNovaSenha, temSequenciaNumerica } from '@/offline/regrasDeSenha';

const CONFIRA_OS_CAMPOS = 'Confira os campos marcados.';

function CampoDeSenha({ id, rotulo, valor, onChange, erro, autoComplete, desabilitado }) {
    const [mostrar, setMostrar] = useState(false);
    return (
        <Campo rotulo={rotulo} htmlFor={id} obrigatorio erro={erro}>
            <div className="relative">
                <input
                    id={id}
                    type={mostrar ? 'text' : 'password'}
                    value={valor}
                    onChange={(e) => onChange(e.target.value)}
                    disabled={desabilitado}
                    autoComplete={autoComplete}
                    aria-invalid={erro ? 'true' : undefined}
                    className={`${patio.entrada} pr-16 ${erro ? patio.entradaComErro : ''}`}
                />
                <button
                    type="button"
                    onClick={() => setMostrar((m) => !m)}
                    className="absolute right-1.5 top-1/2 -translate-y-1/2 w-12 h-11 flex items-center justify-center rounded text-patio-ink active:bg-patio-painel"
                    aria-label={mostrar ? 'Esconder senha' : 'Mostrar senha'}
                >
                    <i className={`fa-solid ${mostrar ? 'fa-eye-slash' : 'fa-eye'} text-[20px]`} aria-hidden="true" />
                </button>
            </div>
        </Campo>
    );
}

function BarraDeForca({ senha }) {
    const forca = forcaDaSenha(senha);
    const sequencia = temSequenciaNumerica(senha);
    const cor = sequencia ? 'bg-red-700' : forca >= 4 ? 'bg-patio-ink' : 'bg-patio-amarelo';
    const texto = sequencia ? 'Fraca: tem sequência numérica' : forca >= 4 ? 'Forte' : forca >= 3 ? 'Razoável' : 'Fraca: misture maiúsculas, números e símbolos';
    return (
        <div className="mt-2" aria-live="polite">
            <div className="flex gap-1.5" aria-hidden="true">
                {[1, 2, 3, 4].map((n) => (
                    <div key={n} className={`h-2 flex-1 rounded-sm border border-patio-ink ${forca >= n ? cor : 'bg-white'}`} />
                ))}
            </div>
            {senha && <p className={`mt-1 text-[13px] font-bold ${sequencia ? 'text-red-700' : 'text-[#45453F]'}`}>Força: {texto}</p>}
        </div>
    );
}

export default function AlterarSenha() {
    const { online } = useOnlineStatus();
    const [senhaAtual, setSenhaAtual] = useState('');
    const [novaSenha, setNovaSenha] = useState('');
    const [confirmacaoSenha, setConfirmacaoSenha] = useState('');
    const [tentou, setTentou] = useState(false);
    const [loading, setLoading] = useState(false);
    const [erro, setErro] = useState(null);
    const [success, setSuccess] = useState(false);
    const [countdown, setCountdown] = useState(5);

    const erros = useMemo(() => errosDaTroca({ atual: senhaAtual, nova: novaSenha, confirmacao: confirmacaoSenha }), [senhaAtual, novaSenha, confirmacaoSenha]);
    const errosNaTela = tentou ? erros : {};
    // "Confira os campos" some sozinho quando os campos ficam certos.
    const erroNoRodape = erro === CONFIRA_OS_CAMPOS && !Object.keys(erros).length ? null : erro;
    const regras = regrasDaNovaSenha(novaSenha);

    // Contagem depois de trocar → sai da conta
    useEffect(() => {
        if (!success) return undefined;
        const timer = setInterval(() => {
            setCountdown((c) => {
                if (c <= 1) {
                    clearInterval(timer);
                    router.post('/logout');
                    return 0;
                }
                return c - 1;
            });
        }, 1000);
        return () => clearInterval(timer);
    }, [success]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setTentou(true);
        setErro(null);
        if (!online) { setErro('Sem rede: a senha só pode ser trocada com internet.'); return; }
        if (Object.keys(erros).length) { setErro(CONFIRA_OS_CAMPOS); return; }

        setLoading(true);
        try {
            await apiClient.put('/users/change-password', {
                current_password: senhaAtual,
                password: novaSenha,
                password_confirmation: confirmacaoSenha,
            });
            setSuccess(true);
            setCountdown(5);
        } catch (err) {
            const data = err?.response?.data;
            const errosDoServidor = data?.errors || {};
            let msg = data?.message || 'Não foi possível alterar a senha.';
            // Pelo campo que o Laravel recusou, não pelo texto (que muda com o idioma).
            if (errosDoServidor.current_password) {
                msg = 'A senha atual não confere.';
            } else if (errosDoServidor.password) {
                msg = /vazamento|data leak|uncompromised|pwned/i.test(errosDoServidor.password[0])
                    ? 'Esta senha apareceu em vazamentos públicos. Escolha outra.'
                    : errosDoServidor.password[0];
            } else if (!err?.response) {
                msg = 'Sem resposta do servidor. Confira a internet e tente de novo.';
            }
            setErro(msg);
        } finally {
            setLoading(false);
        }
    };

    const travado = loading || success;

    return (
        <MobileLayout header="Alterar senha" backUrl="/mobile/perfil" hideBottomNav>
            <Head title="Alterar senha" />

            <form onSubmit={handleSubmit} noValidate className="p-4 pb-40 space-y-4">
                {!online && <Aviso tipo="atencao">Sem rede: a senha só pode ser trocada com internet.</Aviso>}

                <div className={`${patio.cartao} p-4 space-y-4`}>
                    <CampoDeSenha id="senha-atual" rotulo="Senha atual" valor={senhaAtual} onChange={setSenhaAtual}
                        erro={errosNaTela.atual} autoComplete="current-password" desabilitado={travado} />

                    <div>
                        <CampoDeSenha id="senha-nova" rotulo="Nova senha" valor={novaSenha} onChange={setNovaSenha}
                            erro={errosNaTela.nova} autoComplete="new-password" desabilitado={travado} />
                        <BarraDeForca senha={novaSenha} />
                    </div>

                    <CampoDeSenha id="senha-confirmacao" rotulo="Repita a nova senha" valor={confirmacaoSenha} onChange={setConfirmacaoSenha}
                        erro={errosNaTela.confirmacao} autoComplete="new-password" desabilitado={travado} />
                </div>

                <section className={`${patio.cartao} p-4`} aria-label="Regras da nova senha">
                    <h2 className={`${patio.titulo} mb-3`}>A nova senha precisa ter</h2>
                    <ul className="space-y-2">
                        {regras.map((r) => (
                            <li key={r.texto} className="flex items-center gap-2.5 text-[16px]">
                                <i className={`fa-solid ${r.ok ? 'fa-circle-check text-patio-ink' : 'fa-circle text-patio-claro'} text-[18px]`} aria-hidden="true" />
                                <span className={r.ok ? 'font-bold' : ''}>{r.texto}</span>
                                <span className="sr-only">{r.ok ? '(cumprida)' : '(falta)'}</span>
                            </li>
                        ))}
                        <li className="flex items-center gap-2.5 text-[16px] text-[#45453F]">
                            <i className="fa-solid fa-shield-halved text-[18px]" aria-hidden="true" />
                            Não ter aparecido em vazamentos (o servidor confere)
                        </li>
                    </ul>
                </section>

                <RodapeDeAcoes erro={erroNoRodape}>
                    <button type="submit" disabled={travado || !online} className={`${patio.botaoPrincipal} w-full`}>
                        {loading
                            ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Salvando…</>
                            : <><i className="fa-solid fa-floppy-disk" aria-hidden="true" /> Salvar nova senha</>}
                    </button>
                </RodapeDeAcoes>
            </form>

            {success && (
                <div className="fixed inset-0 z-[9999] bg-black/60 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="senha-trocada">
                    <div className={`${patio.cartao} p-6 max-w-sm w-full text-center space-y-4`}>
                        <span className="w-16 h-16 mx-auto flex items-center justify-center rounded-md bg-patio-amarelo text-patio-ink border-2 border-patio-ink">
                            <i className="fa-solid fa-check text-3xl" aria-hidden="true" />
                        </span>
                        <h2 id="senha-trocada" className="font-patio-cond text-[26px] font-bold uppercase leading-tight">Senha alterada</h2>
                        <p className="text-[16px]">
                            Por segurança, você sai da conta em{' '}
                            <strong className="font-patio-cond text-[28px]">{countdown}</strong> s.
                            Entre de novo com a senha nova.
                        </p>
                        <button type="button" onClick={() => router.post('/logout')} className={`${botao('secundario')} w-full`}>
                            Sair agora
                        </button>
                    </div>
                </div>
            )}
        </MobileLayout>
    );
}
