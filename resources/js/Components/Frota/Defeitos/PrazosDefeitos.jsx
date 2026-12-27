import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { GRAVIDADES, campoParaHoras, dataHora, horasParaCampo } from '@/utils/defeitos3d';

const MOTIVOS = { aviso: 'Aviso', resumo: 'Resumo', teste: 'Teste' };
const SITUACOES = { enviado: 'Enviado', falhou: 'Falhou', enviando: 'Enviando' };

/** Prazo de cada gravidade na empresa e quem recebe os avisos por e-mail. */
export default function PrazosDefeitos({ prazos, avisos, onClose }) {
  const [avisar, setAvisar] = useState(avisos.avisar);
  const [emails, setEmails] = useState(avisos.emails.join('\n'));
  const [testando, setTestando] = useState(false);
  const [campos, setCampos] = useState(() => Object.fromEntries(Object.keys(GRAVIDADES).map((g) => [g, horasParaCampo(prazos[g])])));
  const { transform, put, processing, errors } = useForm({});
  const mudar = (g, parte) => setCampos({ ...campos, [g]: { ...campos[g], ...parte } });
  const salvar = (e) => {
    e.preventDefault();
    transform(() => ({
      ...Object.fromEntries(Object.entries(campos).map(([g, c]) => [`horas_${g}`, campoParaHoras(c)])),
      avisar, emails: emails.split(/[\s,;]+/).filter(Boolean),
    }));
    put(route('admin.frota.defeitos-3d.prazos'), { preserveScroll: true, onSuccess: onClose });
  };
  const erro = Object.values(errors)[0];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
      <form onSubmit={salvar} role="dialog" aria-modal="true" aria-labelledby="titulo-prazos" className="max-h-[90vh] w-full max-w-lg space-y-3 overflow-y-auto rounded-lg bg-white p-5 shadow-xl">
        <h2 id="titulo-prazos" className="text-lg font-bold">Prazos e avisos</h2>
        <h3 className="font-semibold">Prazo para resolver</h3>
        <p className="text-sm text-gray-700">Conta a partir da hora em que o defeito chega ao sistema, incluindo fins de semana.</p>
        {Object.entries(GRAVIDADES).map(([g, info], i) => (
          <div key={g} className="flex items-center gap-2">
            <label htmlFor={`prazo-${g}`} className="flex-1 text-sm font-medium">{info.label}<span className="block text-xs font-normal text-gray-600">{info.ajuda}</span></label>
            <input id={`prazo-${g}`} autoFocus={i === 0} type="number" min="1" required value={campos[g].valor} onChange={(e) => mudar(g, { valor: e.target.value })} className="w-20 rounded border border-gray-300 px-2 py-1.5 text-sm" />
            <select aria-label={`Unidade do prazo, gravidade ${info.label}`} value={campos[g].unidade} onChange={(e) => mudar(g, { unidade: e.target.value })} className="w-24 rounded border border-gray-300 px-2 py-1.5 text-sm"><option value="horas">horas</option><option value="dias">dias</option></select>
          </div>
        ))}
        <h3 className="border-t pt-3 font-semibold">Avisos por e-mail</h3>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={avisar} onChange={(e) => setAvisar(e.target.checked)} className="mt-0.5 rounded border-gray-300" />
          <span>Avisar quando chega um defeito crítico, quando falta um dia para o prazo e quando ele vence. O responsável recebe só os dele.</span></label>
        {avisar && (
          <label className="block text-sm font-medium">E-mails da empresa, um por linha
            <textarea rows={3} value={emails} onChange={(e) => setEmails(e.target.value)} className="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-normal" />
            {avisos.padrao.length > 0 && <span className="block text-xs font-normal text-gray-600 [overflow-wrap:anywhere]">Vazio, vai para: {avisos.padrao.join(', ')}</span>}
          </label>
        )}
        {avisos.envios.length > 0 && (
          <details className="text-sm"><summary className="cursor-pointer font-medium">Últimos envios</summary>
            <ul className="mt-1 divide-y">
              {avisos.envios.map((e) => (
                <li key={e.id} className="py-1.5 [overflow-wrap:anywhere]">
                  <span className={e.situacao === 'falhou' ? 'font-medium text-red-700' : 'font-medium'}>{SITUACOES[e.situacao] ?? e.situacao}</span> · {MOTIVOS[e.motivo]} · {dataHora(e.quando)}{e.motivo !== 'teste' ? ` · ${e.defeitos === 1 ? '1 defeito' : `${e.defeitos} defeitos`}` : ''}
                  <span className="block text-xs text-gray-600">{e.para}{e.tentativas > 1 ? ` · ${e.tentativas} tentativas` : ''}</span>
                  {e.erro && <span className="block text-xs text-red-700">{e.erro}</span>}
                </li>
              ))}
            </ul>
          </details>
        )}
        {erro && <p role="alert" className="text-sm text-red-700">{erro}</p>}
        <p className="text-xs text-gray-600">O prazo vale para os próximos defeitos. Os que já existem mantêm o prazo, a menos que a gravidade mude.</p>
        <div className="flex flex-wrap justify-end gap-2">
          {avisar && <button type="button" disabled={testando} title="Usa os endereços já salvos" className="mr-auto rounded border px-4 py-2 hover:bg-gray-50 disabled:opacity-50"
            onClick={() => router.post(route('admin.frota.defeitos-3d.avisos.testar'), {}, { preserveScroll: true, preserveState: true, onStart: () => setTestando(true), onFinish: () => setTestando(false) })}>{testando ? 'Enviando…' : 'Enviar teste'}</button>}
          <button type="button" onClick={onClose} className="rounded border px-4 py-2 hover:bg-gray-50">Cancelar</button>
          <button type="submit" disabled={processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">Salvar</button>
        </div>
      </form>
    </div>
  );
}
