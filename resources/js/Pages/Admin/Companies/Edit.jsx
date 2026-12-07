import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import '../../../../css/fleet-dashboard.css';
import '../../../../css/fleet-records.css';

const groups = [
    ['Identificação', [['name', 'Nome no sistema', 'text'], ['nome_fantasia', 'Nome fantasia', 'text'], ['razao_social', 'Razão social', 'text'], ['cnpj', 'CNPJ', 'text']]],
    ['Contato', [['email', 'E-mail', 'email'], ['celular', 'Telefone', 'tel']]],
    ['Endereço', [['cep', 'CEP', 'text'], ['endereco', 'Logradouro', 'text'], ['numero', 'Número', 'text'], ['bairro', 'Bairro', 'text'], ['cidade', 'Cidade', 'text'], ['estado', 'UF', 'text']]],
];

export default function Edit({ company }) {
    const { data, setData, post, processing, errors, progress } = useForm({
        _method: 'put', ...Object.fromEntries(groups.flatMap(([, fields]) => fields.map(([key]) => [key, company[key] || '']))), is_active: !!company.is_active, logo: null,
    });
    const submit = event => { event.preventDefault(); post(route('companies.update', company.id), { forceFormData: true }); };
    return <AuthenticatedLayout header="Editar empresa" theme="fleet">
        <Head title="Editar empresa | Gestão de Frotas" />
        <div className="fleet-records fleet-dashboard">
            <header className="fd-page-heading"><div><h1>Editar dados da empresa</h1><p>Mantenha os dados e a identidade da sua operação atualizados.</p></div><Link className="fd-button" href={route('companies.index')}>Voltar para a empresa</Link></header>
            <form onSubmit={submit} className="fr-company-form">
                <section className="fd-panel"><h2>Logo da empresa</h2><div className="fr-company-heading">
                    {company.logo_path && <img className="fr-company-logo" src={route('companies.logo', company.id)} alt="Logo atual da empresa" />}
                    <label className="fr-field">Selecionar imagem<input type="file" accept="image/png,image/jpeg,image/webp" onChange={event => setData('logo', event.target.files[0] || null)} aria-describedby="logo-help" /><span id="logo-help">PNG, JPG ou WebP, até 2 MB. A imagem atual é mantida se você não escolher outra.</span>{errors.logo && <span className="fr-error" role="alert">{errors.logo}</span>}</label>
                </div>{progress && <p role="status">Enviando imagem: {progress.percentage}%</p>}</section>
                {groups.map(([title, fields]) => <section className="fd-panel" key={title}><h2>{title}</h2><div className="fr-form-grid">{fields.map(([key, label, type]) => <label className="fr-field" key={key}>{label}{key === 'name' ? ' *' : ''}<input type={type} value={data[key]} onChange={event => setData(key, event.target.value)} required={key === 'name'} maxLength={key === 'estado' ? 2 : 255} aria-invalid={!!errors[key]} />{errors[key] && <span className="fr-error" role="alert">{errors[key]}</span>}</label>)}</div></section>)}
                <section className="fd-panel fr-form-actions"><label><input type="checkbox" checked={data.is_active} onChange={event => setData('is_active', event.target.checked)} /> Empresa ativa</label><button className="fr-primary" type="submit" disabled={processing}>{processing ? 'Salvando…' : 'Salvar alterações'}</button></section>
            </form>
        </div>
    </AuthenticatedLayout>;
}
