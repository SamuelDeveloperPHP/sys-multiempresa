import { Link, usePage } from '@inertiajs/react';

const ABAS = [
  ['admin.frota.pneus.index', 'Catálogo'],
  ['admin.frota.pneus.painel', 'Painel'],
  ['admin.frota.pneus.alertas.index', 'Alertas'],
  ['admin.frota.pneus.indicadores.index', 'Indicadores'],
  ['admin.frota.pneus.regras.index', 'Regras'],
  ['admin.frota.pneus.registro.index', 'Registro'],
  ['admin.frota.pneus.diagnostico.index', 'Diagnóstico'],
];

export default function AbasPneus({ atual }) {
  const filial = usePage().props.auth?.branch;

  return <>
    <nav aria-label="Gestão de pneus" className="mb-5 flex gap-1 overflow-x-auto overflow-y-hidden border-b">
      {ABAS.map(([rota, nome]) => (
        <Link key={rota} href={route(rota)} aria-current={atual === nome ? 'page' : undefined}
          className={`whitespace-nowrap border-b-2 px-4 py-2 text-sm font-medium ${atual === nome ? 'border-rise-600 text-rise-700' : 'border-transparent text-gray-600 hover:text-gray-900'}`}>{nome}</Link>
      ))}
    </nav>
    {/* As regras são da empresa inteira; nas outras abas, quem está em uma filial precisa saber o que não vê. */}
    {filial && atual !== 'Regras' && (
      <p className="mb-4 text-sm text-gray-600">Mostrando os pneus da filial {filial.nome_fantasia}. Pneus sem filial e o estoque mínimo, que é da empresa, aparecem na Visão geral da empresa.</p>
    )}
  </>;
}
