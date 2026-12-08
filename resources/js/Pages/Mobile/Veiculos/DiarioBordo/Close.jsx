// resources/js/Pages/Mobile/Veiculos/DiarioBordo/Close.jsx
// -----------------------------------------------------------------------------
// FECHAMENTO de Diário de Bordo — registra km/hr final + observação + foto,
// no visual "Pátio".
//
// REGRAS:
//   - Só funciona para diários com ciclo_status: 'ABERTO'
//   - km_final >= km_inicial (não retrocede)
//   - hr_final >= hr_inicial
//   - Após fechar, motorista pode abrir novo diário em qualquer veículo
// -----------------------------------------------------------------------------

import { useEffect, useState, useCallback } from 'react';
import { router, Head, usePage, Link } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/diarioBordoRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import IntegerInput from '@/Components/Mobile/IntegerInput';
import CameraCapture from '@/Components/Mobile/CameraCapture';
import { patio, Campo, Aviso, FaixaVeiculo, RodapeDeAcoes, Destaque, FotoDoFormulario } from '@/Components/Mobile/Patio';
import { resumoDoDiario, minutosEntre } from '@/offline/resumoDiario';
import { integerNumberValue } from '@/utils/numberInput';
import { nowLocalDMYHM, nowLocalTimestamp, diffMinutos, formatMinutos, formatWallClock } from '@/utils/datetime';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');

export default function DiarioBordoClose({ veiculoId, diarioId }) {
    const segments = window.location.pathname.split('/');
    const id = Number(veiculoId || segments[3]);
    const dId = diarioId || segments[5];
    const voltar = `/mobile/veiculos/${id}/diario-bordo`;

    const { auth } = usePage().props;

    const [diario, setDiario] = useState(null);
    const [veiculo, setVeiculo] = useState(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const [cameraOpen, setCameraOpen] = useState(false);

    const [form, setForm] = useState({
        km_final: '',
        hr_final: '',
        observacao_fechamento: '',
        arquivo_fechamento: null,
    });

    useEffect(() => {
        (async () => {
            setLoading(true);
            try {
                const v = await veiculosRepo.find(id);
                setVeiculo(v?.veiculo || v);

                const d = await repo.find(dId);
                if (!d) {
                    setError('Diário não encontrado.');
                    return;
                }
                if (d.ciclo_status === 'FECHADO') {
                    setError('Este diário já está FECHADO.');
                }
                setDiario(d);
            } catch (err) {
                setError(err.message);
            } finally {
                setLoading(false);
            }
        })();
    }, [id, dId]);

    const handleField = (field, value) => setForm((f) => ({ ...f, [field]: value }));

    const handleCapture = ({ dataUrl, blob, width, height }) => {
        setForm((f) => ({
            ...f,
            arquivo_fechamento: { dataUrl, width, height, size: blob.size },
        }));
        setCameraOpen(false);
    };

    const validate = () => {
        const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
        if (isMaquina) {
            const hrFinal = integerNumberValue(form.hr_final);
            const hrInicial = integerNumberValue(diario?.hr_inicial);
            if (!hrFinal) return 'Informe o horímetro final.';
            if (hrFinal < hrInicial) {
                return `Horímetro final (${hrFinal}h) não pode ser menor que o inicial (${hrInicial}h).`;
            }
        } else {
            const kmFinal = integerNumberValue(form.km_final);
            const kmInicial = integerNumberValue(diario?.km_inicial);
            if (!kmFinal) return 'Informe a quilometragem final.';
            if (kmFinal < kmInicial) {
                return `Hodômetro final (${kmFinal} km) não pode ser menor que o inicial (${kmInicial} km).`;
            }
        }
        return null;
    };

    const handleClose = useCallback(async () => {
        const err = validate();
        if (err) { setError(err); return; }
        setError(null);
        setSaving(true);

        try {
            const now = nowLocalTimestamp();
            // Calcula horas trabalhadas em minutos (regra do legado):
            // diff entre horario_inicial e horario_final em minutos
            const minutosTrabalhados = diffMinutos(diario.horario_inicial, now);

            const payload = {
                ciclo_status: 'FECHADO',
                horario_final: now,
                horas_trabalhadas_minutos: minutosTrabalhados,
                user_edit: auth?.user?.email || '',
                km_final: form.km_final ? integerNumberValue(form.km_final) : null,
                hr_final: form.hr_final ? integerNumberValue(form.hr_final) : null,
                observacao_fechamento: form.observacao_fechamento || '',
                arquivo_fechamento_data_url: form.arquivo_fechamento?.dataUrl || null,
            };
            await repo.update(diario.id, payload);
            router.visit(voltar);
        } catch (e) {
            setError(e.message || 'Erro ao fechar.');
            setSaving(false);
        }
    }, [form, diario, id, veiculo, auth]);

    if (loading) {
        return (
            <MobileLayout header="Fechar diário" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    if (!diario || diario.ciclo_status === 'FECHADO') {
        return (
            <MobileLayout header="Fechar diário" backUrl={voltar} hideBottomNav>
                <div className="p-4 space-y-3">
                    <Aviso tipo="atencao">{error || 'Este diário não pode ser fechado.'}</Aviso>
                    <Link href={voltar} className={`${patio.botaoSecundario} w-full`}>Voltar</Link>
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
    const unidade = isMaquina ? 'h' : 'km';
    const r = resumoDoDiario(diario, { porHora: isMaquina });
    const inicial = integerNumberValue(isMaquina ? diario.hr_inicial : diario.km_inicial);
    const final = integerNumberValue(isMaquina ? form.hr_final : form.km_final);
    const abertoHa = minutosEntre(r.inicio, nowLocalTimestamp());
    // Leitura final abaixo da inicial: o salvar recusa; o campo já mostra enquanto digita.
    const erroDaLeitura = final > 0 && inicial > 0 && final < inicial
        ? `Menor que ${isMaquina ? 'o horímetro' : 'o KM'} inicial (${br(inicial)} ${unidade}).`
        : null;

    return (
        <MobileLayout header="Fechar diário" backUrl={voltar} hideBottomNav>
            <Head title="Fechar diário" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    Aberto em <strong className="text-white">{r.inicio ? formatWallClock(r.inicio).replace(',', '').slice(0, 16) : '—'}</strong>
                    {' '}· Fim: <strong className="text-white">{nowLocalDMYHM()}</strong>
                </p>
                <div className="grid grid-cols-2 gap-2.5">
                    <Destaque rotulo={isMaquina ? 'Horímetro inicial' : 'KM inicial'} valor={inicial ? `${br(inicial)} ${unidade}` : '—'} />
                    <Destaque rotulo="Aberto há" valor={abertoHa !== null ? formatMinutos(abertoHa) : '—'} amarelo />
                </div>
            </FaixaVeiculo>

            <div className="p-4 pb-16 space-y-5">
                {r.descricao && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Atividade</p>
                        <p className="text-[16px] whitespace-pre-line">{r.descricao}</p>
                    </section>
                )}

                <div className="space-y-2">
                    <IntegerInput
                        variant="patio"
                        label={isMaquina ? 'Horímetro final' : 'KM final'}
                        required
                        value={isMaquina ? form.hr_final : form.km_final}
                        onChange={(v) => handleField(isMaquina ? 'hr_final' : 'km_final', v)}
                        suffix={unidade}
                        placeholder={inicial ? String(inicial) : '0'}
                        error={erroDaLeitura}
                    />
                    {!erroDaLeitura && final > 0 && final >= inicial && (
                        <p className="text-[14px] text-[#45453F]">
                            {isMaquina ? 'Trabalhou' : 'Rodou'} <strong>{br(final - inicial)} {unidade}</strong> neste diário
                        </p>
                    )}
                </div>

                <Campo rotulo="Observações do fechamento" htmlFor="diario-observacao">
                    <textarea
                        id="diario-observacao"
                        rows={3}
                        value={form.observacao_fechamento}
                        onChange={(e) => handleField('observacao_fechamento', e.target.value)}
                        placeholder="Opcional"
                        className={patio.textoLongo}
                    />
                </Campo>

                <FotoDoFormulario
                    rotulo="Foto do fechamento (opcional)"
                    textoDoBotao="Tirar foto"
                    foto={form.arquivo_fechamento?.dataUrl}
                    onTirar={() => setCameraOpen(true)}
                    onRemover={() => setForm((f) => ({ ...f, arquivo_fechamento: null }))}
                />
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleClose} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving
                        ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Fechando…</>
                        : <><i className="fa-solid fa-flag-checkered" aria-hidden="true" /> Fechar diário</>}
                </button>
            </RodapeDeAcoes>

            <CameraCapture isOpen={cameraOpen} onClose={() => setCameraOpen(false)}
                onCapture={handleCapture} title="Foto do fechamento" quality={0.7} maxDimension={1920} />
        </MobileLayout>
    );
}
