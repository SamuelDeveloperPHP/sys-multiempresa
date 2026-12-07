import { useEffect, useRef, useState } from 'react';
import { emptyAddress } from '@/Pages/Admin/Frota/Locacoes/movement-address';

const fields = [['logradouro', 'Rua / avenida', true], ['numero', 'Número ou S/N', true], ['complemento', 'Imóvel / residência / complemento'], ['bairro', 'Bairro'], ['cidade', 'Cidade', true], ['uf', 'UF', true], ['cep', 'CEP']];

export default function MovementAddressFields({ prefix, title, value, onChange, errors = {}, settings = {} }) {
    const address = { ...emptyAddress(), ...value };
    const [candidates, setCandidates] = useState([]), [busy, setBusy] = useState(false), [error, setError] = useState(''), [publicPlace, setPublicPlace] = useState(false);
    const pending = useRef(null);
    const addressKey = JSON.stringify(address);
    useEffect(() => { pending.current?.abort(); setBusy(false); setCandidates([]); setError(''); }, [addressKey]);
    useEffect(() => () => pending.current?.abort(), []);
    const update = (field, next) => {
        pending.current?.abort(); setBusy(false); setCandidates([]); setError('');
        onChange({ ...address, latitude: '', longitude: '', [field]: field === 'uf' ? next.toUpperCase() : next });
    };
    const coordinateChange = (field, value) => {
        pending.current?.abort(); setBusy(false); setCandidates([]); setError('');
        onChange({ ...address, [field]: value });
    };
    const search = async () => {
        pending.current?.abort(); const controller = new AbortController(); pending.current = controller;
        setBusy(true); setError(''); setCandidates([]);
        try {
            const response = await window.axios.post(route('admin.frota.locacoes.mapas.endereco'), { endereco: address, public_place: publicPlace }, { signal: controller.signal, feedback: false });
            if (controller.signal.aborted) return;
            setCandidates(response.data.candidates);
            if (!response.data.candidates.length) setError('Endereço não encontrado. Confira a rua, o número e a cidade ou informe as coordenadas.');
        } catch (e) {
            if (!controller.signal.aborted) setError(e.response?.status === 429 ? 'Aguarde dois segundos e tente novamente.' : Object.values(e.response?.data?.errors || {}).flat()[0] || 'Não foi possível consultar o endereço. Você pode preencher as coordenadas e salvar sem rota.');
        } finally { if (!controller.signal.aborted) setBusy(false); }
    };
    return <fieldset className="rounded-lg border border-[#dce6f4] p-4 min-w-0">
        <legend className="px-2 text-lg font-semibold text-[#17324d]">{title}</legend>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            {fields.map(([field, label, required]) => <label key={field} className={`block text-sm font-medium ${['logradouro', 'complemento'].includes(field) ? 'sm:col-span-2' : ''}`}>
                {label}{required && ' *'}
                <input name={`${prefix}.${field}`} required={!!required} maxLength={field === 'uf' ? 2 : field === 'numero' ? 30 : field === 'cep' ? 9 : field === 'cidade' || field === 'bairro' ? 100 : 180} value={address[field] ?? ''} onChange={e => update(field, e.target.value)} aria-invalid={!!errors[`${prefix}.${field}`]} aria-describedby={errors[`${prefix}.${field}`] ? `${prefix}-${field}-error` : undefined} className="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2" />
                {errors[`${prefix}.${field}`] && <span id={`${prefix}-${field}-error`} className="mt-1 block text-sm text-red-700">{errors[`${prefix}.${field}`]}</span>}
            </label>)}
        </div>
        <div className="mt-4 space-y-3">
            {settings.publicGeocoder && <label className="flex items-start gap-2 text-sm text-[#5e7594]"><input type="checkbox" checked={publicPlace} onChange={e => setPublicPlace(e.target.checked)} className="mt-1 rounded" />Este é um endereço público. A consulta de demonstração usa o Nominatim; para residências e locais privados, informe coordenadas ou configure um provedor próprio.</label>}
            <button type="button" onClick={search} disabled={busy || !settings.geocoderAvailable || (settings.publicGeocoder && !publicPlace)} className="min-h-11 px-4 py-2 rounded-md border border-[#b9cee9] text-[#1554be] font-semibold disabled:opacity-50">{busy ? 'Localizando…' : 'Localizar endereço'}</button>
            <p className="text-sm text-[#5e7594]">Confira o ponto encontrado: a busca pode indicar uma posição aproximada. Ajuste o marcador no mapa para a entrada do imóvel.</p>
            {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
            {!!candidates.length && <ul className="space-y-2" aria-label={`Resultados de ${title.toLowerCase()}`}>{candidates.map((candidate, i) => <li key={i}><button type="button" className="w-full text-left text-sm border border-[#dce6f4] rounded-md p-3 hover:bg-blue-50" onClick={() => { onChange({ ...address, latitude: candidate.latitude, longitude: candidate.longitude }); setCandidates([]); }}>{candidate.label}</button></li>)}</ul>}
            <details><summary className="cursor-pointer text-sm text-[#1554be]">Informar ou conferir coordenadas</summary><div className="grid grid-cols-2 gap-3 mt-3">{['latitude', 'longitude'].map(field => <label key={field} className="text-sm">{field === 'latitude' ? 'Latitude' : 'Longitude'}<input name={`${prefix}.${field}`} type="number" step="any" min={field === 'latitude' ? -90 : -180} max={field === 'latitude' ? 90 : 180} value={address[field] ?? ''} onChange={e => coordinateChange(field, e.target.value)} className="w-full mt-1 rounded-md border border-gray-300 px-3 py-2" />{errors[`${prefix}.${field}`] && <span className="text-red-700">{errors[`${prefix}.${field}`]}</span>}</label>)}</div></details>
        </div>
    </fieldset>;
}
