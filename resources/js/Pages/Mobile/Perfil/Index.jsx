// resources/js/Pages/Mobile/Perfil/Index.jsx
// -----------------------------------------------------------------------------
// Perfil do motorista, no visual "Pátio".
//
// Mostra:
//   - Foto (ou iniciais), nome, e-mail e se o aparelho está com rede
//   - Acesso: alterar senha (só com rede) e biometria (WebAuthn)
//   - Dados: unidade de trabalho, nome, e-mail, função, contato
//   - QR Code com a matrícula
//   - Sair da conta (funciona sem rede) e links LGPD
//
// Carrega via /api/mobile/users/me. A cópia em localStorage deixa ver os dados
// sem rede.
// -----------------------------------------------------------------------------

import { useEffect, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { QRCodeCanvas } from 'qrcode.react';
import MobileLayout from '@/Layouts/MobileLayout';
import apiClient from '@/offline/api/client';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import BiometriaSetup from '@/Components/Mobile/BiometriaSetup';
import { logoutSafely } from '@/offline/logout';
import { Aviso, LinhaDeDetalhe, botao, patio } from '@/Components/Mobile/Patio';

const STORAGE_PROFILE = 'sga_user_profile_cache';

function loadCache() {
    try {
        const raw = localStorage.getItem(STORAGE_PROFILE);
        return raw ? JSON.parse(raw) : null;
    } catch (_) { return null; }
}
function saveCache(data) {
    try { localStorage.setItem(STORAGE_PROFILE, JSON.stringify(data)); } catch (_) {}
}

function Cartao({ titulo, children }) {
    return (
        <section className={patio.cartao}>
            <h2 className={`${patio.titulo} px-4 pt-4 pb-1`}>{titulo}</h2>
            {children}
        </section>
    );
}

export default function PerfilIndex() {
    const { auth } = usePage().props;
    const { online } = useOnlineStatus();
    const [profile, setProfile] = useState(loadCache());
    const [loading, setLoading] = useState(false);
    const [imageError, setImageError] = useState(false);

    useEffect(() => {
        if (!online) return;
        (async () => {
            setLoading(true);
            try {
                const { data } = await apiClient.get('/users/me');
                if (data?.status) {
                    setProfile(data);
                    saveCache(data);
                    setImageError(false);
                }
            } catch (e) { /* sem resposta: fica a cópia do aparelho */ }
            finally { setLoading(false); }
        })();
    }, [online]);

    const user = profile?.user || { name: auth?.user?.name, email: auth?.user?.email };
    const funcionario = profile?.funcionario;
    const obra = profile?.obra;
    const funcao = profile?.funcao;

    const nome = funcionario?.nome || user?.name || 'Usuário';
    const matricula = funcionario?.matricula || `USR-${user?.id || '0'}`;
    const fotoUrl = funcionario?.imagem_usuario
        ? `/admin/frota/locacoes/funcionario/${funcionario.id}/foto`
        : null;
    const iniciais = nome.split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
    const ou = (v) => v || 'Não informado';

    return (
        <MobileLayout header="Meu Perfil" backUrl="/mobile/dashboard">
            <Head title="Meu Perfil" />

            {/* Faixa preta: quem está usando o aparelho */}
            <section className="bg-patio-ink text-white px-4 pb-5 pt-1">
                <div className="flex items-center gap-4">
                    {fotoUrl && !imageError ? (
                        <img
                            src={fotoUrl}
                            alt=""
                            onError={() => setImageError(true)}
                            className="w-20 h-20 rounded-md object-cover border-2 border-patio-amarelo flex-shrink-0"
                        />
                    ) : (
                        <span className="w-20 h-20 rounded-md bg-patio-amarelo text-patio-ink flex items-center justify-center font-patio-cond text-[32px] font-bold flex-shrink-0" aria-hidden="true">
                            {iniciais}
                        </span>
                    )}
                    <div className="min-w-0 space-y-1">
                        <p className="font-patio-cond text-[26px] font-bold leading-tight break-words">{nome}</p>
                        <p className="text-[14px] text-patio-claro truncate">{user?.email}</p>
                        <p className="text-[13px] font-bold uppercase tracking-wide">
                            <i className={`fa-solid ${online ? 'fa-wifi text-patio-amarelo' : 'fa-plane'} mr-1.5`} aria-hidden="true" />
                            {online ? 'Com rede' : 'Sem rede'}
                            {loading && <span className="font-normal normal-case text-patio-claro ml-2">atualizando…</span>}
                        </p>
                    </div>
                </div>
            </section>

            <div className="p-4 space-y-3">
                <Cartao titulo="Acesso">
                    <div className="px-4 pb-4 pt-2 space-y-3">
                        {online ? (
                            <Link href="/mobile/perfil/alterar-senha" className={`${botao('secundario')} w-full`}>
                                <i className="fa-solid fa-lock" aria-hidden="true" /> Alterar senha
                            </Link>
                        ) : (
                            <Aviso tipo="info">Para alterar a senha, conecte o aparelho à internet.</Aviso>
                        )}
                        <div className="border-t-2 border-patio-painel pt-3">
                            <BiometriaSetup />
                        </div>
                    </div>
                </Cartao>

                <Cartao titulo="Meus dados">
                    <div className="divide-y-2 divide-patio-painel">
                        <LinhaDeDetalhe rotulo="Unidade de trabalho" valor={ou(obra?.codigo_obra || obra?.nome)} />
                        <LinhaDeDetalhe rotulo="Função" valor={ou(funcao?.funcao)} />
                        <LinhaDeDetalhe rotulo="Contato" valor={ou(funcionario?.celular)} />
                        <LinhaDeDetalhe rotulo="E-mail" valor={<span className="break-all">{ou(user?.email)}</span>} />
                    </div>
                </Cartao>

                <Cartao titulo="Minha matrícula">
                    <div className="flex flex-col items-center px-4 pb-4 pt-2">
                        <div className="bg-white p-3 rounded-md border-2 border-patio-ink">
                            <QRCodeCanvas value={matricula} size={176} level="M" includeMargin={false} />
                        </div>
                        <p className="mt-3 font-patio-cond text-[24px] font-bold tracking-wider">{matricula}</p>
                        <p className="text-[14px] text-[#45453F] text-center mt-1">Mostre este código ao supervisor quando ele pedir.</p>
                    </div>
                </Cartao>

                {/* Sem Inertia Link/POST: sem rede, o logoutSafely limpa o aparelho e vai
                    direto para o login, em vez de tentar o servidor em loop. */}
                <button type="button" onClick={() => logoutSafely()} className={`${botao('perigo')} w-full`}>
                    <i className="fa-solid fa-right-from-bracket" aria-hidden="true" /> Sair da conta
                </button>

                <nav className="flex items-center justify-center gap-4 py-2 text-[14px]" aria-label="Documentos">
                    <a href="/privacidade" target="_blank" rel="noreferrer" className="font-semibold underline">Política de Privacidade</a>
                    <a href="/suporte" target="_blank" rel="noreferrer" className="font-semibold underline">Termos e Suporte</a>
                </nav>
            </div>
        </MobileLayout>
    );
}
