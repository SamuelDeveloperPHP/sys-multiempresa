export const SEVERIDADES = {
  critico: { label: 'Crítico', cls: 'bg-red-100 text-red-800' },
  atencao: { label: 'Atenção', cls: 'bg-amber-100 text-amber-900' },
  informativo: { label: 'Informativo', cls: 'bg-gray-100 text-gray-700' },
};

export default function Severidade({ valor }) {
  const s = SEVERIDADES[valor] ?? SEVERIDADES.informativo;
  return <span className={`inline-block whitespace-nowrap rounded px-2 py-0.5 text-xs font-semibold ${s.cls}`}>{s.label}</span>;
}
