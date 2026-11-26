import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Modal from '@/Components/Modal';

// Shows the 2FA recovery codes once, on whatever page the user lands after enabling it.
export default function RecoveryCodesNotice() {
    const codes = usePage().props.flash?.two_factor_recovery_codes;
    const [open, setOpen] = useState(false);
    useEffect(() => { setOpen(Array.isArray(codes) && codes.length > 0); }, [codes]);

    if (!Array.isArray(codes) || codes.length === 0) return null;

    return <Modal show={open} maxWidth="md" closeable={false}>
        <div className="p-6">
            <h2 className="text-lg font-semibold text-gray-900">Autenticação em 2 fatores ativada</h2>
            <p className="mt-2 text-sm text-gray-600">Guarde estes códigos de recuperação agora. Cada código pode ser usado uma única vez e eles não serão exibidos novamente.</p>
            <div className="mt-4 grid grid-cols-2 gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 font-mono text-sm text-amber-950">
                {codes.map(code => <code key={code}>{code}</code>)}
            </div>
            <div className="mt-6 flex justify-end gap-3">
                <button type="button" onClick={() => navigator.clipboard?.writeText(codes.join('\n'))}
                    className="rounded-md border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Copiar códigos</button>
                <button type="button" onClick={() => setOpen(false)}
                    className="rounded-md bg-[#557bbb] px-4 py-2 text-sm font-medium text-white hover:bg-[#4a6ca6]">Já guardei os códigos</button>
            </div>
        </div>
    </Modal>;
}
