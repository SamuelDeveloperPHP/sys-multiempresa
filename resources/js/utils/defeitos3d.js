// Textos e regras de exibição dos defeitos 3D, iguais no painel e no app do motorista.
export const STATUS = {
  aberto:       { label: 'Aberto',       cls: 'bg-red-100 text-red-700' },
  em_andamento: { label: 'Em andamento', cls: 'bg-amber-100 text-amber-800' },
  resolvido:    { label: 'Resolvido',    cls: 'bg-green-100 text-green-700' },
  cancelado:    { label: 'Cancelado',    cls: 'bg-gray-200 text-gray-600' },
};

/** Da mais para a menos grave. "ajuda" responde à pergunta do motorista: dá para rodar? */
export const GRAVIDADES = {
  critica: { label: 'Crítica', ajuda: 'Não dá para rodar', cls: 'bg-red-700 text-white', cor: 0xb91c1c },
  alta:    { label: 'Alta',    ajuda: 'Roda com risco',    cls: 'bg-orange-100 text-orange-800', cor: 0xf97316 },
  media:   { label: 'Média',   ajuda: 'Roda, mas precisa de reparo', cls: 'bg-yellow-100 text-yellow-800', cor: 0xfacc15 },
  baixa:   { label: 'Baixa',   ajuda: 'Só aparência',      cls: 'bg-gray-100 text-gray-700', cor: 0x60a5fa },
};

export const dataHora = (iso) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');

/** 90 min → "1 h", 26 h → "1 dia", 50 h → "2 dias". */
export function duracao(ms) {
  const horas = Math.floor(Math.abs(ms) / 3600000);
  if (horas < 1) return 'menos de 1 h';
  if (horas < 24) return `${horas} h`;
  const dias = Math.floor(horas / 24);
  return `${dias} ${dias === 1 ? 'dia' : 'dias'}`;
}

/** Situação do prazo de um defeito em aberto; null quando não há o que mostrar. */
export function prazo(d, agora = Date.now()) {
  if (!d?.prazo_em || !['aberto', 'em_andamento'].includes(d.status)) return null;
  const falta = Date.parse(d.prazo_em) - agora;
  if (falta < 0) return { texto: `Atrasado há ${duracao(falta)}`, cls: 'text-red-700 font-semibold', vencido: true };
  return { texto: `Vence em ${duracao(falta)}`, cls: falta < 86400000 ? 'text-amber-700 font-semibold' : 'text-gray-600', vencido: false };
}

/** "72" horas → { valor: 3, unidade: 'dias' }: dias inteiros são mais fáceis de ler. */
export const horasParaCampo = (h) => (h >= 48 && h % 24 === 0 ? { valor: h / 24, unidade: 'dias' } : { valor: h, unidade: 'horas' });
export const campoParaHoras = ({ valor, unidade }) => Number(valor) * (unidade === 'dias' ? 24 : 1);

/** Frase de uma linha do histórico. */
export function frase(e) {
  switch (e.tipo) {
    case 'situacao': return `Situação: ${STATUS[e.de]?.label ?? e.de} → ${STATUS[e.para]?.label ?? e.para}`;
    case 'gravidade': return `Gravidade: ${GRAVIDADES[e.de]?.label ?? e.de} → ${GRAVIDADES[e.para]?.label ?? e.para}`;
    case 'prazo': return `Prazo: ${dataHora(e.de)} → ${dataHora(e.para)}`;
    case 'responsavel': return `Responsável: ${e.de ?? 'ninguém'} → ${e.para ?? 'ninguém'}`;
    case 'manutencao': return e.para ? `Manutenção ${e.para}` : `Saiu da manutenção ${e.de}`;
    case 'foto': return e.para ? `${e.para} incluída` : `${e.de} removida`;
    default: return 'Comentário';
  }
}

/** Fotos do defeito: as do servidor e as do aparelho que ele ainda não devolveu. */
export function juntarFotos(d, doAparelho = []) {
  const servidor = d.fotos ?? [];
  const vistas = new Set(servidor.map((f) => f.id));
  const minhas = doAparelho.filter((f) => d.client_uuid && f.defeito_uuid === d.client_uuid && !vistas.has(f.id));
  return [...servidor, ...minhas].map((f) => ({ id: f.id, momento: f.momento ?? 'defeito', src: f.dataUrl ?? f.url, pendente: !!f.dataUrl, erro: f._sync_error ?? null }));
}

/** Defeito ainda sem solução na mesma peça, para não apontar duas vezes a mesma coisa. */
export const abertoNaPeca = (defeitos, parte) => (parte
  ? defeitos.find((d) => d.parte_nome === parte && ['aberto', 'em_andamento'].includes(d.status)) ?? null : null);

/** Peças com mais defeitos primeiro; dentro da peça, na ordem recebida. */
export function porPeca(defeitos) {
  const grupos = new Map();
  for (const d of defeitos) {
    const chave = d.parte_nome ?? '';
    if (!grupos.has(chave)) grupos.set(chave, { chave, nome: d.peca ?? 'Sem peça marcada', abertos: 0, defeitos: [] });
    const g = grupos.get(chave);
    g.defeitos.push(d);
    if (['aberto', 'em_andamento'].includes(d.status)) g.abertos++;
  }
  return [...grupos.values()].sort((a, b) => b.abertos - a.abertos || b.defeitos.length - a.defeitos.length || a.nome.localeCompare(b.nome, 'pt-BR'));
}

/** Reduz a foto no navegador antes de enviar. O desenho no canvas também tira a localização gravada na imagem. */
export async function reduzirFoto(arquivo, { lado = 1600, qualidade = 0.75 } = {}) {
  const imagem = await createImageBitmap(arquivo, { imageOrientation: 'from-image' });
  const escala = Math.min(1, lado / Math.max(imagem.width, imagem.height));
  const tela = document.createElement('canvas');
  tela.width = Math.round(imagem.width * escala);
  tela.height = Math.round(imagem.height * escala);
  tela.getContext('2d').drawImage(imagem, 0, 0, tela.width, tela.height);
  imagem.close?.();
  const blob = await new Promise((r) => tela.toBlob(r, 'image/jpeg', qualidade));
  if (!blob) throw new Error('Não foi possível preparar a foto.');
  return blob;
}

/** Cor do ponto no modelo: a gravidade enquanto está em aberto, verde depois de resolvido. */
export const corDoPonto = (d) => (['aberto', 'em_andamento'].includes(d.status) ? GRAVIDADES[d.gravidade]?.cor ?? 0xb91c1c : 0x22c55e);
export const corCss = (n) => `#${n.toString(16).padStart(6, '0')}`;
