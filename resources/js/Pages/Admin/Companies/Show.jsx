import { Head, Link, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import '../../../../css/fleet-dashboard.css';
import '../../../../css/fleet-records.css';

const sections = [
    ['Identificação', [['name', 'Nome no sistema'], ['nome_fantasia', 'Nome fantasia'], ['razao_social', 'Razão social'], ['cnpj', 'CNPJ']]],
    ['Contato', [['email', 'E-mail'], ['celular', 'Telefone']]],
    ['Endereço', [['cep', 'CEP'], ['endereco', 'Logradouro'], ['numero', 'Número'], ['bairro', 'Bairro'], ['cidade', 'Cidade'], ['estado', 'UF']]],
];

export default function Show({ company, canManage = false }) {
    const { flash } = usePage().props;
    return <AuthenticatedLayout header="Dados da empresa" theme="fleet">
        <Head title="Dados da empresa | Gestão de Frotas" />
        <div className="fleet-records fleet-dashboard">
            <header className="fd-page-heading"><div><p className="fd-eyebrow">Gestão de Frotas</p><h1>Dados da empresa</h1><p>Identificação, contato e identidade da sua operação.</p></div>{canManage && <Link className="fr-primary" href={route('companies.edit', company.id)}>Editar dados da empresa</Link>}</header>

            <section className="fd-panel fr-company-heading">
                {company.logo_path ? <img className="fr-company-logo" src={route('companies.logo', company.id)} alt={`Logo de ${company.name}`} /> : <div className="fr-company-placeholder" aria-hidden="true">{company.name?.slice(0, 1)}</div>}
                <div><h2>{company.nome_fantasia || company.name}</h2><p>{company.razao_social || 'Razão social não informada'}</p><span className={'fd-status ' + (company.is_active ? '' : 'fd-red')}>{company.is_active ? 'Empresa ativa' : 'Empresa inativa'}</span></div>
            </section>
            <div className="fr-company-grid">{sections.map(([title, fields]) => <section className="fd-panel" key={title}><h2>{title}</h2><dl className="fr-details">{fields.map(([key, label]) => <div key={key}><dt>{label}</dt><dd>{company[key] || 'Não informado'}</dd></div>)}</dl></section>)}</div>
            <p className="fr-permission-note">A alteração dos dados e da logo é exclusiva do administrador do sistema.</p>
        </div>
    </AuthenticatedLayout>;
}
