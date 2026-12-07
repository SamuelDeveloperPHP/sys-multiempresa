import { Head, Link } from '@inertiajs/react';

const messages = {
    409: ['O registro mudou', 'Confira a versão atual e a situação do registro antes de continuar.'],
    403: ['Acesso não permitido', 'Seu usuário não tem permissão para acessar este recurso. Procure o administrador se precisar desse acesso.'],
    404: ['Página não encontrada', 'O endereço pode ter mudado ou o registro não está mais disponível.'],
    405: ['Ação não disponível', 'Esta ação não está disponível neste endereço. Volte ao painel para continuar.'],
    429: ['Muitas tentativas', 'Aguarde alguns instantes antes de tentar novamente.'],
    500: ['Não foi possível concluir', 'O sistema encontrou uma falha. Confira o registro antes de repetir uma gravação.'],
    502: ['Serviço indisponível', 'Um serviço necessário não respondeu. Tente novamente em instantes.'],
    503: ['Serviço temporariamente indisponível', 'Tente novamente em instantes. Se o problema persistir, avise o administrador.'],
};

export default function Error({ status = 500 }) {
    const [title, description] = messages[status] || messages[500];
    return <main className="min-h-screen bg-[#f4f8fe] text-[#17324d] flex items-center justify-center p-6">
        <Head title={`${status} — ${title}`}><meta name="robots" content="noindex, nofollow" /></Head>
        <section className="w-full max-w-xl rounded-xl border border-[#dce6f4] bg-white p-8 sm:p-12">
            <p className="text-base font-semibold text-[#1554be] mb-8">Gestão de Frotas</p>
            <p className="text-sm text-[#5e7594] mb-3">Erro {status}</p>
            <h1 className="text-3xl font-semibold leading-tight mb-4">{title}</h1>
            <p className="text-base leading-7 text-[#5e7594] mb-8">{description}</p>
            <Link href="/dashboard" className="inline-flex min-h-11 items-center rounded-lg bg-[#1554be] px-5 py-3 font-semibold text-white focus:outline focus:outline-2 focus:outline-offset-4">Voltar ao painel</Link>
        </section>
    </main>;
}
