// resources/js/Components/Mobile/BiometriaSetup.jsx
// -----------------------------------------------------------------------------
// Setup de biometria (WebAuthn / Passkey) — usa @laragear/webpass.
//
// REQUISITOS:
//   - HTTPS ou localhost (window.isSecureContext)
//   - Browser com PublicKeyCredential (Chrome 67+, Safari 14+, Firefox 60+)
//   - Dispositivo com plataforma de autenticação (Touch ID, Face ID, Windows
//     Hello, biometria Android, etc.)
//
// FLUXO:
//   1. Usuário clica "Configurar biometria"
//   2. Frontend chama POST /webauthn/register/options → recebe challenge
//   3. Browser invoca navigator.credentials.create() → biometria do dispositivo
//   4. Frontend envia attestation para POST /webauthn/register → server salva
//   5. Sucesso: marker em localStorage indica que biometria está ativa
// -----------------------------------------------------------------------------

import { useEffect, useState } from 'react';
import { registerBiometric, isSupported as bioSupported, friendlyError } from '@/offline/webauthn';
import { Aviso, botao } from '@/Components/Mobile/Patio';

const STORAGE_KEY = 'sga_webauthn_active';

export default function BiometriaSetup({ onChange }) {
    const [supported, setSupported] = useState(null); // null = checking
    const [active, setActive] = useState(false);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState(null);
    const [success, setSuccess] = useState(null);

    // Detecta suporte ao montar
    useEffect(() => {
        setSupported(bioSupported());
        setActive(localStorage.getItem(STORAGE_KEY) === '1');
    }, []);

    const handleEnable = async () => {
        if (!supported || working) return;
        setError(null);
        setSuccess(null);
        setWorking(true);

        try {
            const response = await registerBiometric();

            if (response.success) {
                localStorage.setItem(STORAGE_KEY, '1');
                setActive(true);
                setSuccess('Biometria configurada! Use sua impressão digital ou Face ID para entrar.');
                onChange?.(true);
            } else {
                throw response.error || new Error('Falha ao registrar biometria.');
            }
        } catch (err) {
            console.error('[BiometriaSetup] erro:', err);
            setError(friendlyError(err, 'cadastro de biometria'));
        } finally {
            setWorking(false);
        }
    };

    const handleDisable = () => {
        if (!confirm('Desativar biometria? Você precisará digitar email e senha no próximo login.')) {
            return;
        }
        // Apenas remove o marker local — credencial fica no servidor mas marker
        // off impede o botão "Entrar com biometria" de aparecer.
        // Para apagar credencial do servidor, usuário precisa contatar admin.
        localStorage.removeItem(STORAGE_KEY);
        setActive(false);
        setSuccess(null);
        setError(null);
        onChange?.(false);
    };

    if (supported === null) return null;

    if (!supported) {
        return (
            <Aviso tipo="info">
                Biometria indisponível neste aparelho: ele ou o navegador não tem impressão digital / Face ID,
                ou o sistema não está aberto em HTTPS.
            </Aviso>
        );
    }

    return (
        <div className="space-y-2">
            <div className="flex items-center gap-3">
                <span className={`w-11 h-11 flex-shrink-0 flex items-center justify-center rounded-md ${active ? 'bg-patio-ink text-patio-amarelo' : 'bg-patio-painel text-patio-cinza'}`}>
                    <i className="fa-solid fa-fingerprint text-xl" aria-hidden="true" />
                </span>
                <div className="flex-1 min-w-0">
                    <p className="text-[16px] font-bold">Entrar com biometria</p>
                    <p className="text-[13px] text-[#45453F]">{active ? 'Ativa neste aparelho' : 'Desativada'}</p>
                </div>
                {active ? (
                    <button type="button" onClick={handleDisable} className={botao('perigo', 'compacto')}>
                        Desativar
                    </button>
                ) : (
                    <button type="button" onClick={handleEnable} disabled={working} className={botao('principal', 'compacto')}>
                        {working
                            ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Ativando…</>
                            : 'Ativar'}
                    </button>
                )}
            </div>

            {error && <Aviso tipo="erro">{error}</Aviso>}
            {success && <Aviso tipo="ok">{success}</Aviso>}
        </div>
    );
}

/**
 * Helper exportado pra outros componentes verificarem se biometria está ativa.
 */
export function isBiometriaActive() {
    try {
        return localStorage.getItem(STORAGE_KEY) === '1';
    } catch (_) {
        return false;
    }
}
