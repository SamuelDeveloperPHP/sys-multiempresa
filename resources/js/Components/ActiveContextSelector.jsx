import { useEffect, useRef, useState } from 'react';
import Swal from 'sweetalert2';
import { router, usePage } from '@inertiajs/react';
import SearchableSelect from './SearchableSelect';
import { getNetworkStatus } from '@/offline/hooks/useOnlineStatus';

export default function ActiveContextSelector({ className = 'w-40 sm:w-72' }) {
    const { props: { auth, flash = {} }, url } = usePage();
    const context = auth?.operationalContext;
    const [busy, setBusy] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [notice, setNotice] = useState('');
    const [attempt, setAttempt] = useState(0);
    const lastNotice = useRef(null);
    useEffect(() => {
        const notice = flash.context_changed;
        if (!notice?.id || lastNotice.current === notice.id) return;
        lastNotice.current = notice.id;
        const key = `context-notice:${auth?.user?.id}`;
        try {
            if (sessionStorage.getItem(key) === notice.id) return;
            sessionStorage.setItem(key, notice.id);
        } catch { /* The in-memory ref still prevents duplicate effects. */ }
        Swal.fire({
            icon: 'success',
            title: 'Empresa / filial alterada',
            text: `${notice.company} · ${notice.branch || 'Visão geral da empresa'}. Os dados exibidos correspondem ao ambiente selecionado.`,
            confirmButtonText: 'Continuar',
            confirmButtonColor: '#1554be',
        });
    }, [flash.context_changed?.id]);
    useEffect(() => {
        setDirty(false);
        const changed = event => { if (event.target.closest('main form')) setDirty(true); };
        document.addEventListener('input', changed);
        document.addEventListener('change', changed);
        return () => { document.removeEventListener('input', changed); document.removeEventListener('change', changed); };
    }, [url]);
    useEffect(() => {
        if (!context) return;
        const storageKey = 'active_operational_context';
        try { localStorage.setItem(storageKey, context.key); } catch { /* Storage may be unavailable; server checks remain authoritative. */ }
        const switched = event => {
            if (event.key === storageKey && event.newValue && event.newValue !== context.key) window.location.assign(route('dashboard'));
        };
        const focused = () => {
            try { const key = localStorage.getItem(storageKey); if (key && key !== context.key) window.location.assign(route('dashboard')); } catch { /* Server rejects stale writes. */ }
        };
        window.addEventListener('storage', switched);
        window.addEventListener('focus', focused);
        const remove = router.on('before', event => { event.detail.visit.headers['X-Operational-Context'] = context.key; });
        const axios = window.axios;
        const interceptor = axios?.interceptors.request.use(config => { config.headers['X-Operational-Context'] = context.key; return config; });
        const response = axios?.interceptors.response.use(value => value, error => {
            if (error.response?.data?.code === 'operational_context_changed') window.location.assign(route('dashboard'));
            return Promise.reject(error);
        });
        return () => { remove(); window.removeEventListener('storage', switched); window.removeEventListener('focus', focused); if (axios && interceptor != null) axios.interceptors.request.eject(interceptor); if (axios && response != null) axios.interceptors.response.eject(response); };
    }, [context?.key]);
    if (!context) return null;
    const change = value => {
        if (!value || value === context.value || busy) return;
        const network = getNetworkStatus();
        if (window.location.pathname.startsWith('/mobile') && (network.forcedOffline || !network.navigatorOnline)) {
            setNotice('Conecte-se para trocar a empresa ou filial. O contexto atual continua ativo.');
            setAttempt(count => count + 1);
            return;
        }
        if (dirty && !window.confirm('Trocar empresa ou filial abrirá a dashboard. As alterações não salvas neste formulário serão perdidas. Continuar?')) {
            setAttempt(count => count + 1);
            return;
        }
        const [company, branch] = value.split(':');
        setBusy(true);
        setNotice('');
        router.post(route('companies.set'), {company_id:Number(company), obra_id:branch === 'company' ? null : Number(branch)}, {onFinish:()=>setBusy(false)});
    };
    return <div className={`relative min-w-0 ${className}`}>
        <SearchableSelect key={`${context.key}:${busy}:${attempt}`} value={context.value} options={context.choices} onChange={change} disabled={busy} clearable={false} ariaLabel="Selecionar empresa ou filial ativa" className="w-full" placeholder="Pesquisar empresa ou filial" />
        {notice && <p role="alert" className="text-amber-900">{notice}</p>}
        {busy && <span role="status" className="sr-only">Recarregando o ambiente…</span>}
    </div>;
}
