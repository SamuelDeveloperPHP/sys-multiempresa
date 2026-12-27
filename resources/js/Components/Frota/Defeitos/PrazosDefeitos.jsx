import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { GRAVIDADES, campoParaHoras, horasParaCampo } from '@/utils/defeitos3d';

/** Prazo de cada gravidade na empresa. */
export default function PrazosDefeitos({ prazos, onClose }) {
  const [campos, setCampos] = useState(() => Object.fromEntries(Object.keys(GRAVIDADES).map((g) => [g, horasParaCampo(prazos[g])])));
  const { transform, put, processing, errors } = useForm({});
  const mudar = (g, parte) => setCampos({ ...campos, [g]: { ...campos[g], ...parte } });
  const salvar = (e) => {
    e.preventDefault();
    transform(() => Object.fromEntries(Object.entries(campos).map(([g, c]) => [`horas_${g}`, campoParaHoras(c)])));
    put(route('admin.frota.defeitos-3d.prazos'), { preserveScroll: true, onSuccess: onClose });
  };
  const erro = Object.values(errors)[0];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
      <form onSubmit={salvar} role="dialog" aria-modal="true" aria-labelledby="titulo-prazos" className="w-full max-w-md space-y-3 rounded-lg bg-white p-5 shadow-xl">
        <h2 id="titulo-prazos" className="text-lg font-bold">Prazo para resolver</h2>
        <p className="text-sm text-gray-700">Conta a partir da hora em que o defeito chega ao sistema, incluindo fins de semana.</p>
        {Object.entries(GRAVIDADES).map(([g, info], i) => (
          <div key={g} className="flex items-center gap-2">
            <label htmlFor={`prazo-${g}`} className="flex-1 text-sm font-medium">{info.label}<span className="block text-xs font-normal text-gray-600">{info.ajuda}</span></label>
            <input id={`prazo-${g}`} autoFocus={i === 0} type="number" min="1" required value={campos[g].valor} onChange={(e) => mudar(g, { valor: e.target.value })} className="w-20 rounded border border-gray-300 px-2 py-1.5 text-sm" />
            <select aria-label={`Unidade do prazo, gravidade ${info.label}`} value={campos[g].unidade} onChange={(e) => mudar(g, { unidade: e.target.value })} className="w-24 rounded border border-gray-300 px-2 py-1.5 text-sm"><option value="horas">horas</option><option value="dias">dias</option></select>
          </div>
        ))}
        {erro && <p role="alert" className="text-sm text-red-700">{erro}</p>}
        <p className="text-xs text-gray-600">Vale para os próximos defeitos. Os que já existem mantêm o prazo, a menos que a gravidade mude.</p>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded border px-4 py-2 hover:bg-gray-50">Cancelar</button>
          <button type="submit" disabled={processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">Salvar</button>
        </div>
      </form>
    </div>
  );
}
