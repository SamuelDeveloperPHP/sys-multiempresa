// resources/js/offline/avisoNoCelular.js
// -----------------------------------------------------------------------------
// Notificação do sistema (a que aparece na barra do celular) para romaneio
// pronto. É gerada pelo próprio app, quando a busca automática encontra um
// romaneio novo: funciona com o app aberto ou em segundo plano, não com ele
// fechado (isso exigiria push do servidor). Sem permissão, fica só a faixa
// amarela dentro do app.
//
// O toque na notificação é tratado no service worker (notificationclick em
// resources/sw/sw.js), que abre o romaneio no app.
// -----------------------------------------------------------------------------
import { getMeta, setMeta } from './db';
import { novosParaAvisar } from './romaneiosProntos';

const CHAVE_AVISADOS = 'romaneios_avisados';
const ICONE = '/imagens/icons/icon.svg';

export const avisoDisponivel = () => typeof window !== 'undefined' && 'Notification' in window;

/** 'granted' | 'denied' | 'default' | 'indisponivel' (navegador sem suporte). */
export const permissaoDeAviso = () => (avisoDisponivel() ? Notification.permission : 'indisponivel');

/** Pede a permissão; precisa vir de um toque do usuário. */
export async function pedirPermissaoDeAviso() {
    if (!avisoDisponivel()) return 'indisponivel';
    try { return await Notification.requestPermission(); } catch { return Notification.permission; }
}

async function mostrar(titulo, opcoes) {
    const registro = await navigator.serviceWorker?.getRegistration?.().catch(() => null);
    if (registro) return registro.showNotification(titulo, opcoes);
    // Sem service worker (ex.: desktop em desenvolvimento). No Android o
    // construtor não existe para páginas, por isso fica só como reserva.
    try {
        const n = new Notification(titulo, opcoes);
        n.onclick = () => { window.focus(); window.location.href = opcoes.data.url; };
    } catch { /* sem como avisar: a faixa do app continua valendo */ }
}

/**
 * Avisa no celular os romaneios pendentes que ainda não foram avisados. A
 * lista de avisados guarda só os pendentes de agora, para não crescer sem fim.
 */
export async function avisarRomaneiosNovos(pendentes) {
    const avisados = (await getMeta(CHAVE_AVISADOS)) || [];
    const novos = novosParaAvisar(pendentes, avisados);
    await setMeta(CHAVE_AVISADOS, pendentes.map((r) => r.id));
    if (!novos.length || permissaoDeAviso() !== 'granted') return;

    if (novos.length === 1) {
        const r = novos[0];
        const prefixo = r.snapshot?.veiculo?.prefixo;
        await mostrar('Romaneio pronto', {
            body: `${r.numero}${prefixo ? ` · ${prefixo}` : ''}: confira e aceite no app.`,
            tag: `romaneio-${r.id}`,
            icon: ICONE,
            data: { url: `/mobile/romaneios?versao=${r.id}` },
        });
        return;
    }
    await mostrar('Romaneios prontos', {
        body: `${novos.length} romaneios para conferir e aceitar.`,
        tag: 'romaneios-prontos',
        icon: ICONE,
        data: { url: '/mobile/romaneios' },
    });
}
