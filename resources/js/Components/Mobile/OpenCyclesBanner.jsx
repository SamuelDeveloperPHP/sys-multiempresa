// resources/js/Components/Mobile/OpenCyclesBanner.jsx
// -----------------------------------------------------------------------------
// Banner persistente que avisa o motorista quando há ciclo (diário ou checklist)
// ABERTO em algum veículo. Aparece em todo o módulo Mobile via MobileLayout.
//
// Comportamento:
//   - Discreto quando não há ciclo aberto (não renderiza)
//   - Amarelo destacado quando há ciclo aberto
//   - Mostra qual veículo e tipo do ciclo
//   - CTA: "Ir agora" leva para a tela de fechamento
//   - Dispensável (X) — mas reaparece na próxima navegação
// -----------------------------------------------------------------------------

import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import useOpenCycles from '@/offline/hooks/useOpenCycles';

export default function OpenCyclesBanner() {
    const { auth } = usePage().props;
    const userId = auth?.user?.id;
    const { openDiario } = useOpenCycles(userId);
    const [dismissed, setDismissed] = useState(false);

    if (dismissed) return null;
    if (!openDiario) return null;

    // Só o DIÁRIO tem ciclo — checklist virou cadastro único (2026-07-08).
    const cycles = [{
        kind: 'diario',
        icon: 'fa-book',
        label: 'Diário de Bordo',
        color: 'amber',
        prefixo: openDiario.prefixo,
        closeHref: `/mobile/veiculos/${openDiario.veiculo_id}/diario-bordo/${openDiario.id}/close`,
        indexHref: `/mobile/veiculos/${openDiario.veiculo_id}/diario-bordo`,
    }];

    return (
        <div className="bg-patio-amarelo border-b-2 border-patio-ink text-patio-ink">
            {cycles.map((c) => (
                <div key={c.kind} className="px-3 py-2 flex items-center gap-2">
                    <span className="w-2.5 h-2.5 rounded-full bg-patio-ink flex-shrink-0" />
                    <p className="flex-1 min-w-0 text-[14px] font-semibold leading-tight">
                        {c.label} aberto em <strong>{c.prefixo}</strong>
                    </p>
                    <Link
                        href={c.closeHref}
                        className="h-10 px-3 flex items-center bg-patio-ink text-white text-[13px] font-bold uppercase rounded-md whitespace-nowrap"
                    >
                        Ir agora
                    </Link>
                    <button
                        type="button"
                        onClick={() => setDismissed(true)}
                        className="w-10 h-10 flex items-center justify-center rounded-md hover:bg-black/10 flex-shrink-0"
                        aria-label="Dispensar"
                    >
                        <i className="fa-solid fa-xmark" />
                    </button>
                </div>
            ))}
        </div>
    );
}
