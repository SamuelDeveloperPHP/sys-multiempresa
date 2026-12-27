import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState } from 'react';
import Visualizador3D from '@/Components/Frota/Visualizador3D';
import FotosDefeito from './FotosDefeito';
import { GRAVIDADES, STATUS, dataHora, frase, prazo } from '@/utils/defeitos3d';

export const nomeVeiculo = (v) => (v ? [v.prefixo, v.placa].filter(Boolean).join(' · ') : '—');
export const mensagemDeErro = (e, padrao) => {
  if (e?.response?.status === 403) return 'Você não tem permissão para esta ação.';
  const erros = e?.response?.data?.errors;
  return erros ? Object.values(erros).flat().join(' ') : (e?.response?.data?.message || padrao);
};

// O que cada mudança de situação pede para escrever.
const ACOES = {
  em_andamento: { botao: 'Iniciar tratamento' },
  resolvido: { botao: 'Resolver', pergunta: 'O que foi feito?' },
  cancelado: { botao: 'Cancelar defeito', pergunta: 'Por que está cancelando?' },
  aberto: { botao: 'Voltar para aberto' },
  reabrir: { botao: 'Reabrir', pergunta: 'Por que está reabrindo?' },
};
const campo = 'w-full rounded-lg border border-gray-300 px-2 py-1.5 text-sm';
const botao = 'rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50';
// O campo de data e hora do navegador trabalha no fuso do computador, sem o "Z".
const paraCampo = (iso) => { const d = new Date(iso); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };

export default function DetalheDefeito({ defeito, responsaveis, podeTratar, podeRemover, onAlterado }) {
  const [erro, setErro] = useState(null);
  const [salvando, setSalvando] = useState(false);
  const [detalhe, setDetalhe] = useState(null); // histórico e manutenções abertas
  // Com um filtro ativo, o defeito alterado pode sair da lista: vale o que o servidor diz agora.
  const d = detalhe?.id === defeito.id ? detalhe.linha : defeito;
  const [pedindo, setPedindo] = useState(null); // situação que espera um texto, ou "prazo"
  const [texto, setTexto] = useState('');
  const [novoPrazo, setNovoPrazo] = useState('');
  const [comentario, setComentario] = useState('');
  const [manutencao, setManutencao] = useState('');

  const lerDetalhe = () => axios.get(route('admin.frota.defeitos-3d.show', defeito.id)).then((r) => setDetalhe({ id: defeito.id, ...r.data })).catch(() => {});
  useEffect(() => { setErro(null); setPedindo(null); setTexto(''); setComentario(''); setManutencao(''); }, [d.id]);
  // Relê quando o defeito muda, também por outra pessoa ou pela manutenção.
  useEffect(() => { lerDetalhe(); }, [defeito.id, defeito.status, defeito.gravidade, defeito.prazo_em, defeito.responsavel?.id, defeito.manutencao_id]); // eslint-disable-line react-hooks/exhaustive-deps

  const enviar = (dados, padrao) => {
    setSalvando(true); setErro(null);
    return axios.patch(route('admin.frota.defeitos-3d.update', d.id), dados)
      .then(() => { setPedindo(null); setTexto(''); onAlterado(); return lerDetalhe(); })
      .catch((e) => setErro(mensagemDeErro(e, padrao)))
      .finally(() => setSalvando(false));
  };
  const aberto = ['aberto', 'em_andamento'].includes(d.status);
  const acaoDe = (s) => (s === 'aberto' && !aberto ? ACOES.reabrir : ACOES[s]);
  const mudarSituacao = (s) => (acaoDe(s).pergunta ? (setTexto(''), setPedindo(s)) : enviar({ status: s }, 'Não foi possível mudar a situação.'));
  const comentar = (e) => {
    e.preventDefault();
    setSalvando(true); setErro(null);
    axios.post(route('admin.frota.defeitos-3d.comentar', d.id), { texto: comentario })
      .then(() => { setComentario(''); return lerDetalhe(); })
      .catch((er) => setErro(mensagemDeErro(er, 'Não foi possível salvar o comentário.')))
      .finally(() => setSalvando(false));
  };
  const postar = (nome, dados = {}) => router.post(route(nome, d.id), dados, {
    preserveScroll: true, preserveState: true, onStart: () => setSalvando(true), onSuccess: lerDetalhe, onFinish: () => setSalvando(false),
  });

  const eventos = detalhe?.id === d.id ? detalhe.eventos : [];
  const abertas = detalhe?.id === d.id ? detalhe.manutencoes : [];
  const p = prazo(d);

  return (
    <div className="space-y-3 rounded-lg border bg-white p-3">
      {d.modelo_3d ? (
        <Visualizador3D url={d.modelo_3d.url} chave={d.modelo_3d.url_chave} defeito={d} />
      ) : (
        <div className="rounded-lg border border-dashed p-6 text-center text-sm text-gray-600">
          Este veículo não tem modelo 3D. <Link href={route('admin.frota.modelos-3d.index')} className="text-rise-700 underline">Escolher um modelo</Link>
        </div>
      )}

      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 className="text-lg font-semibold text-gray-800">{d.tipo}{d.peca ? ` · ${d.peca}` : ''}</h2>
          <p className="text-sm text-gray-600">{nomeVeiculo(d.veiculo)}{d.veiculo?.modelo ? ` · ${d.veiculo.modelo}` : ''}{d.componente ? ` · ${d.componente}` : ''}</p>
        </div>
        <div className="flex flex-wrap gap-1.5">
          <span className={`rounded px-2 py-0.5 text-xs font-medium ${GRAVIDADES[d.gravidade]?.cls}`}>Gravidade {GRAVIDADES[d.gravidade]?.label.toLowerCase()}</span>
          <span className={`rounded px-2 py-0.5 text-xs font-medium ${STATUS[d.status]?.cls ?? 'bg-gray-100'}`}>{STATUS[d.status]?.label ?? d.status}</span>
        </div>
      </div>

      <p className="whitespace-pre-line text-sm text-gray-700">{d.descricao}</p>
      <p className="text-xs text-gray-600">Defeito #{d.id} · registrado em {dataHora(d.registrado_em)}{d.usuario ? ` por ${d.usuario}` : ''}</p>
      {!aberto && d.solucao && (
        <div className="rounded-lg border bg-gray-50 px-3 py-2 text-sm">
          <p className="font-medium">{d.status === 'resolvido' ? 'O que foi feito' : 'Motivo do cancelamento'} · {dataHora(d.encerrado_em)}</p>
          <p className="whitespace-pre-line text-gray-700">{d.solucao}</p>
        </div>
      )}

      <FotosDefeito defeito={d} podeTratar={podeTratar} podeRemover={podeRemover} onAlterado={lerDetalhe} />

      {erro && <p role="alert" className="rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{erro}</p>}

      <div className="grid grid-cols-1 gap-3 border-t pt-3 sm:grid-cols-3">
        <div>
          <label htmlFor="gravidade-defeito" className="text-sm font-medium">Gravidade</label>
          <select id="gravidade-defeito" value={d.gravidade} disabled={!podeTratar || !aberto || salvando} className={`mt-1 ${campo}`}
            onChange={(e) => enviar({ gravidade: e.target.value }, 'Não foi possível mudar a gravidade.')}>
            {Object.entries(GRAVIDADES).map(([k, g]) => <option key={k} value={k}>{g.label}</option>)}
          </select>
          <p className="mt-1 text-xs text-gray-600">{GRAVIDADES[d.gravidade]?.ajuda}</p>
        </div>
        <div>
          <label htmlFor="responsavel-defeito" className="text-sm font-medium">Responsável</label>
          <select id="responsavel-defeito" value={d.responsavel?.id ?? ''} disabled={!podeTratar || !aberto || salvando} className={`mt-1 ${campo}`}
            onChange={(e) => enviar({ responsavel_id: e.target.value || null }, 'Não foi possível mudar o responsável.')}>
            <option value="">Ninguém</option>
            {d.responsavel && !responsaveis.some((r) => r.id === d.responsavel.id) && <option value={d.responsavel.id}>{d.responsavel.nome}</option>}
            {responsaveis.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
          </select>
        </div>
        <div>
          <p className="text-sm font-medium">Prazo</p>
          <p className="mt-1 py-1.5 text-sm">{d.prazo_em ? dataHora(d.prazo_em) : 'Sem prazo'}{p && <span className={`block ${p.cls}`}>{p.texto}</span>}</p>
          {podeTratar && aberto && <button type="button" className="text-xs font-medium text-rise-700 hover:underline"
            onClick={() => { setNovoPrazo(d.prazo_em ? paraCampo(d.prazo_em) : ''); setTexto(''); setPedindo('prazo'); }}>Mudar prazo</button>}
        </div>
      </div>

      {pedindo && (
        <form className="space-y-2 rounded-lg border border-rise-300 bg-rise-50 p-3" onSubmit={(e) => {
          e.preventDefault();
          enviar(pedindo === 'prazo' ? { prazo_em: new Date(novoPrazo).toISOString(), texto } : { status: pedindo, texto }, 'Não foi possível salvar.');
        }}>
          {pedindo === 'prazo' && (
            <label className="block text-sm font-medium">Novo prazo
              <input type="datetime-local" required value={novoPrazo} onChange={(e) => setNovoPrazo(e.target.value)} className={`mt-1 ${campo}`} />
            </label>
          )}
          <label className="block text-sm font-medium">{pedindo === 'prazo' ? 'Por que o prazo está mudando?' : acaoDe(pedindo).pergunta}
            <textarea autoFocus required rows={2} maxLength={2000} value={texto} onChange={(e) => setTexto(e.target.value)} className={`mt-1 ${campo}`} />
          </label>
          <div className="flex flex-wrap justify-end gap-2">
            {pedindo === 'prazo' && d.prazo_manual && <button type="button" disabled={salvando} className={`${botao} mr-auto`} onClick={() => enviar({ prazo_em: null, texto: texto || null }, 'Não foi possível salvar.')}>Usar o prazo da gravidade</button>}
            <button type="button" onClick={() => setPedindo(null)} className={botao}>Voltar</button>
            <button type="submit" disabled={salvando} className="rounded-lg bg-rise-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-rise-700 disabled:opacity-50">{pedindo === 'prazo' ? 'Salvar prazo' : acaoDe(pedindo).botao}</button>
          </div>
        </form>
      )}

      <div className="flex flex-wrap items-center gap-2">
        {podeTratar && !pedindo && d.transicoes.filter((s) => !(s === 'aberto' && d.manutencao_id && aberto)).map((s) => (
          <button key={s} type="button" disabled={salvando} onClick={() => mudarSituacao(s)} className={botao}>{acaoDe(s).botao}</button>
        ))}
        {d.manutencao_id && d.veiculo && (
          <Link href={`${route('admin.frota.veiculos.show', d.veiculo.id)}#manutencao/corretivas`} className="rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-sm text-blue-700 hover:bg-blue-100">Manutenção #{d.manutencao_id}</Link>
        )}
        {podeTratar && aberto && !d.manutencao_id && (
          <button type="button" disabled={salvando} className="rounded-lg bg-rise-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-rise-700 disabled:opacity-50"
            onClick={() => confirm(`Abrir uma manutenção corretiva no veículo ${d.veiculo?.prefixo ?? ''} para este defeito?`) && postar('admin.frota.defeitos-3d.manutencao')}>Abrir manutenção</button>
        )}
      </div>
      {podeTratar && abertas.length > 0 && (
        <div className="flex flex-wrap items-end gap-2">
          <label className="min-w-0 flex-1 text-sm font-medium">Ou incluir em uma manutenção já aberta deste veículo
            <select value={manutencao} onChange={(e) => setManutencao(e.target.value)} className={`mt-1 ${campo}`}><option value="">Escolha</option>{abertas.map((m) => <option key={m.id} value={m.id}>{m.nome}</option>)}</select>
          </label>
          <button type="button" disabled={!manutencao || salvando} onClick={() => postar('admin.frota.defeitos-3d.manutencao.usar', { manutencao_id: manutencao })} className={botao}>Incluir</button>
        </div>
      )}
      {d.manutencao_id && aberto && <p className="text-xs text-gray-600">Quando a manutenção for concluída, o defeito fica resolvido. Se ela for cancelada, ele volta para aberto.</p>}

      <section className="border-t pt-3" aria-label="Histórico">
        <h3 className="font-semibold">Histórico</h3>
        <ol className="mt-2 space-y-2 text-sm">
          {eventos.map((e) => (
            <li key={e.id} className="border-l-2 border-gray-200 pl-3">
              <p>{frase(e)}</p>
              {e.texto && <p className="whitespace-pre-line text-gray-700">{e.texto}</p>}
              <p className="text-xs text-gray-600">{dataHora(e.quando)}{e.ator ? ` · ${e.ator}` : ''}</p>
            </li>
          ))}
          <li className="border-l-2 border-gray-200 pl-3"><p>Defeito registrado</p><p className="text-xs text-gray-600">{dataHora(d.registrado_em)}{d.usuario ? ` · ${d.usuario}` : ''}</p></li>
        </ol>
        {podeTratar && (
          <form onSubmit={comentar} className="mt-3 flex gap-2">
            <input aria-label="Comentário" value={comentario} onChange={(e) => setComentario(e.target.value)} maxLength={2000} placeholder="Escreva um comentário" className={campo} />
            <button type="submit" disabled={!comentario.trim() || salvando} className={botao}>Comentar</button>
          </form>
        )}
      </section>
    </div>
  );
}
