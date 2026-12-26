// Registro de erros do navegador (painel e app do motorista).
// O erro fica guardado no aparelho e só sai da fila quando o servidor confirma, então o que
// acontece sem rede também chega. Os textos são limpos de novo no servidor (LimpaTexto.php).
// Nada aqui pode lançar erro: isto roda justamente quando algo já deu errado.

export const CHAVE = 'sga_erros_pendentes';
const MAXIMO = 30;
const LOTE = 20;
const REPETICAO_MS = 60_000;

// Ruído do navegador ou falta de rede: não é defeito do sistema.
const IGNORAR = [
    /^ResizeObserver loop/i,
    /^Script error\.?$/i,
    /AbortError|aborted|cancell?ed/i,
    /^(TypeError: )?(Failed to fetch|Load failed|NetworkError when attempting to fetch resource\.?)$/i,
    /^(AxiosError: )?(Network Error|timeout of \d+ms exceeded)$/i,
];

export function deveIgnorar(mensagem, pilha = '', { online = true } = {}) {
    if (IGNORAR.some((padrao) => padrao.test(mensagem))) return true;
    if (/(chrome|moz|safari-web)-extension:\/\//.test(pilha)) return true;
    // Sem rede, a parte da tela que ainda não foi guardada não carrega: é esperado.
    if (!online && /dynamically imported module|Importing a module script failed/i.test(mensagem)) return true;
    // Respostas do servidor: 5xx já foi registrado lá; 4xx é recusa, não defeito.
    return /^(AxiosError: )?Request failed with status code \d+$/i.test(mensagem);
}

export function novoId() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
    // randomUUID só existe em HTTPS.
    return 'xxxxxxxx-xxxx-4xxx-8xxx-xxxxxxxxxxxx'.replace(/x/g, () => Math.floor(Math.random() * 16).toString(16));
}

export function prepararErro(erro, contexto, { tipo, agora = new Date() } = {}) {
    const ehErro = erro && typeof erro === 'object';
    const mensagem = String((ehErro ? erro.message : erro) || 'Sem mensagem').slice(0, 2000);
    return {
        id: novoId(),
        origem: contexto.componente?.startsWith('Mobile/') || contexto.caminho?.startsWith('/mobile') ? 'mobile' : 'painel',
        tipo: String(tipo || (ehErro && erro.name) || 'Error').slice(0, 150),
        mensagem,
        tela: (contexto.caminho || '').split(/[?#]/)[0].slice(0, 500) || null,
        pilha: ehErro && erro.stack ? String(erro.stack).slice(0, 10000) : null,
        ocorrido_em: agora.toISOString(),
        usuario: contexto.usuario ?? null,
        empresa: contexto.empresa ?? null,
        sem_rede: contexto.online === false,
        versao: contexto.versao ?? null,
    };
}

export function criarRegistro({ armazenamento, contexto, enviar, podeEnviar = () => true, relogio = () => Date.now() }) {
    const recentes = new Map();
    let enviando = null;

    const ler = () => {
        try {
            const itens = JSON.parse(armazenamento.getItem(CHAVE) || '[]');
            return Array.isArray(itens) ? itens : [];
        } catch { return []; }
    };
    const gravar = (itens) => {
        try {
            if (itens.length) armazenamento.setItem(CHAVE, JSON.stringify(itens.slice(-MAXIMO)));
            else armazenamento.removeItem(CHAVE);
        } catch { /* armazenamento cheio ou bloqueado */ }
    };

    function registrar(erro, opcoes = {}) {
        try {
            const item = prepararErro(erro, contexto(), { ...opcoes, agora: new Date(relogio()) });
            if (deveIgnorar(item.mensagem, item.pilha || '', { online: !item.sem_rede })) return false;
            // O mesmo erro em série (um loop, por exemplo) conta uma vez por minuto.
            const chave = `${item.tipo}|${item.mensagem}|${item.tela}`;
            if (relogio() - (recentes.get(chave) ?? -Infinity) < REPETICAO_MS) return false;
            recentes.set(chave, relogio());
            gravar([...ler(), item]);
            return true;
        } catch { return false; }
    }

    async function descarregar() {
        if (enviando) return enviando;
        enviando = (async () => {
            const lote = ler().slice(0, LOTE);
            if (!lote.length || !contexto().usuario || !podeEnviar()) return 0;
            try {
                await enviar(lote);
            } catch (falha) {
                // 422: o servidor nunca vai aceitar este lote. O resto (rede, sessão, 5xx) tenta depois.
                if (falha?.response?.status !== 422) return 0;
            }
            // Relê a fila: pode ter entrado erro novo durante o envio.
            const enviados = new Set(lote.map((item) => item.id));
            gravar(ler().filter((item) => !enviados.has(item.id)));
            return lote.length;
        })().catch(() => 0).finally(() => { enviando = null; });
        return enviando;
    }

    return { registrar, descarregar, pendentes: ler };
}

let registro = null;
let agendado = null;

export function registrarErro(erro, opcoes) {
    if (!registro?.registrar(erro, opcoes)) return;
    clearTimeout(agendado);
    agendado = setTimeout(() => registro.descarregar(), 2000);
}

export function iniciarRegistroErros({ pagina, roteador, http }) {
    let atual = pagina;
    const versao = import.meta.url.split('/').pop().split('?')[0].slice(0, 60);
    const semRedeForcado = () => { try { return localStorage.getItem('sga_forced_offline') === '1'; } catch { return false; } };

    let armazenamento;
    try { armazenamento = window.localStorage; } catch { armazenamento = { getItem: () => null, setItem() {}, removeItem() {} }; }

    registro = criarRegistro({
        armazenamento,
        contexto: () => ({
            componente: atual?.component,
            caminho: window.location.pathname,
            usuario: atual?.props?.auth?.user?.id,
            empresa: atual?.props?.auth?.company?.id,
            online: navigator.onLine && !semRedeForcado(),
            versao,
        }),
        podeEnviar: () => navigator.onLine && !semRedeForcado(),
        enviar: (erros) => http.post('/registro-erros', { erros }, { headers: { Accept: 'application/json' }, timeout: 15000 }),
    });

    roteador.on('navigate', (evento) => { atual = evento.detail.page; });
    window.addEventListener('error', (evento) => {
        if (evento.error || evento.message) registrarErro(evento.error || evento.message);
    });
    window.addEventListener('unhandledrejection', (evento) => registrarErro(evento.reason, evento.reason?.name ? {} : { tipo: 'Promise' }));
    window.addEventListener('online', () => registro.descarregar());
    setTimeout(() => registro.descarregar(), 3000);
}
