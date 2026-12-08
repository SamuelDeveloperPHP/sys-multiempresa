// resources/js/offline/romaneiosProntos.js
// -----------------------------------------------------------------------------
// Regras puras (sem banco nem tela) sobre os romaneios do motorista: quais
// esperam o aceite dele, quais estão em andamento, quais ainda não geraram
// aviso no celular e como descrever o estado e o trajeto em poucas palavras.
// -----------------------------------------------------------------------------
import { effectivePhase } from './romaneioState.js';

const EM_REVISAO = ['rascunho', 'em_aprovacao', 'aprovado', 'devolvido'];
const ATIVAS = ['disponibilizado', 'recebido', 'em_execucao'];

const ESTADOS = {
    disponibilizado: { texto: 'Aguardando seu aceite', tom: 'aceite' },
    recebido: { texto: 'Aceito', tom: 'ativo' },
    em_execucao: { texto: 'Em execução', tom: 'ativo' },
    concluido: { texto: 'Concluído', tom: 'fim' },
};

const reciboDe = (record, receipts) => receipts.find((r) => r.version_id === record.id);

/**
 * O romaneio espera o aceite deste motorista: é a versão vigente, foi
 * disponibilizado, o servidor não tem o aceite e o aparelho também não
 * guardou um (nem pendente de envio, nem recusado).
 */
export function esperaAceite(record, local, actions = []) {
    return !!record?.current && !record.receipt && !local
        && effectivePhase(record, local, actions) === 'disponibilizado';
}

/** Romaneios que o motorista ainda precisa conferir e aceitar. */
export function romaneiosParaAceitar(records = [], receipts = [], actions = []) {
    return records.filter((r) => esperaAceite(r, reciboDe(r, receipts), actions));
}

/** Romaneios já aceitos (ou com aceite a enviar) que ainda não terminaram. */
export function romaneiosEmAndamento(records = [], receipts = [], actions = []) {
    return records.filter((r) => {
        const local = reciboDe(r, receipts);
        return r.current && !esperaAceite(r, local, actions) && ATIVAS.includes(effectivePhase(r, local, actions));
    });
}

/** Dos romaneios pendentes, os que ainda não geraram aviso no celular. */
export function novosParaAvisar(pendentes = [], jaAvisados = []) {
    const vistos = new Set(jaAvisados);
    return pendentes.filter((r) => !vistos.has(r.id));
}

/**
 * Estado do romaneio do ponto de vista do motorista: texto e tom do selo.
 * `local` é o aceite guardado no aparelho, se houver: enquanto o servidor não
 * confirma, o romaneio continua "disponibilizado", mas para o motorista ele
 * já aceitou (falta enviar) ou o servidor recusou.
 */
export function estadoParaMotorista(record, fase, local = null) {
    if (fase === 'cancelado' || record?.status === 'cancelado') return { texto: 'Cancelado', tom: 'cancelado' };
    if (!record?.current) {
        return EM_REVISAO.includes(record?.status)
            ? { texto: 'Em revisão', tom: 'antigo' }
            : { texto: 'Versão substituída', tom: 'antigo' };
    }
    if (fase === 'disponibilizado' && local) {
        return local._sync_status === 'rejected'
            ? { texto: 'Aceite recusado', tom: 'cancelado' }
            : { texto: 'Aceite não enviado', tom: 'ativo' };
    }
    return ESTADOS[fase] || { texto: fase || '—', tom: 'antigo' };
}

/** "Cidade/UF" do endereço; sem cidade, a primeira parte que houver. */
export function lugarCurto(endereco) {
    if (!endereco) return '—';
    const cidade = [endereco.cidade, endereco.uf].filter(Boolean).join('/');
    return cidade || endereco.bairro || endereco.logradouro || '—';
}

/** Número no formato brasileiro; o texto original se não for número. */
export function numeroBr(valor, casas = 3) {
    if (valor === null || valor === undefined || valor === '') return '—';
    const n = Number(valor);
    return Number.isFinite(n) ? n.toLocaleString('pt-BR', { maximumFractionDigits: casas }) : String(valor);
}
