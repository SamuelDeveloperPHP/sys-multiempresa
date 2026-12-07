import { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';

const tones = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    error: 'border-red-200 bg-red-50 text-red-900',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    info: 'border-blue-200 bg-blue-50 text-blue-900',
};

export default function ActionFeedback() {
    const { flash = {}, errors = {} } = usePage().props;
    const [dismissed, setDismissed] = useState(false);
    const [requestNotice, setRequestNotice] = useState(null);
    useEffect(() => { setDismissed(false); setRequestNotice(null); }, [flash, errors]);
    useEffect(() => {
        const removeStart = router.on('start', () => { setRequestNotice(null); });
        const axios = window.axios;
        if (!axios) return removeStart;
        const interceptor = axios.interceptors.response.use(response => {
            if (response.config.feedback === false) return response;
            if (!['get', 'head', 'options'].includes(response.config.method)
                && response.headers['content-type']?.includes('application/json')
                && response.data?.ok !== false && !response.data?.errors) {
                setRequestNotice({ type: 'success', text: 'Alterações salvas com sucesso.' });
                setDismissed(false);
            }
            return response;
        }, error => {
            if (error.config?.feedback === false) return Promise.reject(error);
            if (axios.isCancel(error)) return Promise.reject(error);
            const status = error.response?.status;
            const text = status === 422 ? 'Não foi possível salvar. Revise os campos informados.'
                : status === 419 ? 'Sua sessão expirou. Atualize a página antes de tentar novamente.'
                : status === 403 ? 'Seu usuário não tem permissão para realizar esta ação.'
                : status === 404 ? 'O registro solicitado não foi encontrado. Atualize a página.'
                : status === 429 ? 'Muitas tentativas. Aguarde alguns instantes.'
                : !error.response ? 'Não foi possível conectar ao sistema. Verifique sua conexão antes de tentar novamente.'
                : 'Não foi possível concluir a solicitação. Tente novamente em instantes.';
            setRequestNotice({ type: 'error', text });
            setDismissed(false);
            return Promise.reject(error);
        });
        return () => { removeStart(); axios.interceptors.response.eject(interceptor); };
    }, []);

    const fieldErrors = [...new Set(Object.values(errors).flatMap(value => typeof value === 'string' ? [value] : Object.values(value || {}).filter(v => typeof v === 'string')))];
    const notices = requestNotice ? [requestNotice] : [
        ...['error', 'warning', 'success', 'info', 'message'].flatMap(key => typeof flash[key] === 'string' && flash[key]
            ? [{ type: key === 'message' ? 'info' : key, text: flash[key] }] : []),
        ...(fieldErrors.length ? [{ type: 'error', text: 'Não foi possível concluir. Revise os campos indicados.', details: fieldErrors }] : []),
    ];
    if (dismissed || !notices.length) return null;
    return <div className="sticky top-0 z-40 px-4 pt-4 sm:px-6 space-y-3" aria-label="Resultado da solicitação">
        {notices.map((notice, index) => <div key={`${notice.type}-${index}`} role={notice.type === 'error' ? 'alert' : 'status'} className={`flex items-start gap-4 rounded-lg border p-4 text-base leading-6 ${tones[notice.type]}`}>
            <div className="min-w-0 flex-1">
                <p className="font-medium">{notice.text}</p>
                {notice.details && <ul className="list-disc pl-5 mt-2 space-y-1">{notice.details.map(text => <li key={text}>{text}</li>)}</ul>}
            </div>
            <button type="button" onClick={() => setDismissed(true)} aria-label="Fechar mensagem" className="shrink-0 min-h-8 min-w-8 rounded border border-current focus:outline focus:outline-2 focus:outline-offset-2">×</button>
        </div>)}
    </div>;
}
