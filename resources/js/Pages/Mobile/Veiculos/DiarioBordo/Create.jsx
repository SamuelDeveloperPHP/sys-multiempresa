// resources/js/Pages/Mobile/Veiculos/DiarioBordo/Create.jsx
// -----------------------------------------------------------------------------
// ABERTURA de Diário de Bordo — port das regras do legado, no visual "Pátio".
//
// REGRAS:
//   - Salva com ciclo_status: 'ABERTO'
//   - BLOQUEIA abertura se já há diário ABERTO em OUTRO veículo
//   - Campos da abertura: km/hr INICIAL + descrição + foto câmera
//   - Foto é opcional na abertura (segue legado)
//   - Leitura menor que a do último registro só avisa (não bloqueia)
// -----------------------------------------------------------------------------

import { useContext, useEffect, useState, useCallback } from 'react';
import { router, Head, usePage, Link } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/diarioBordoRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import IntegerInput from '@/Components/Mobile/IntegerInput';
import CameraCapture from '@/Components/Mobile/CameraCapture';
import useOpenCycles from '@/offline/hooks/useOpenCycles';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { patio, Campo, Aviso, FaixaVeiculo, RodapeDeAcoes, FotoDoFormulario } from '@/Components/Mobile/Patio';
import { integerNumberValue } from '@/utils/numberInput';
import { nowLocalDMYHM, nowLocalTimestamp } from '@/utils/datetime';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');

export default function DiarioBordoCreate({ veiculoId }) {
    const id = Number(veiculoId || window.location.pathname.split('/').reverse()[2]);
    const { auth } = usePage().props;
    const userId = auth?.user?.id;
    const voltar = `/mobile/veiculos/${id}/diario-bordo`;

    const [veiculo, setVeiculo] = useState(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const [cameraOpen, setCameraOpen] = useState(false);
    const [valoresAnteriores, setValoresAnteriores] = useState({ km: 0, hr: 0 });

    const { getOpenInOtherVehicle } = useOpenCycles(userId);
    // Fechar exige a permissão de editar; sem ela o atalho leva ao detalhe do diário aberto.
    const podeFechar = allows(useContext(GrantedModules), 'frota.diario', 'edit');

    const [form, setForm] = useState({
        veiculo_id: id,
        km_inicial: '',
        hr_inicial: '',
        descricao_atividade: '',
        arquivo_app: null,
    });

    // Carrega veículo e calcula valores anteriores (último diário)
    useEffect(() => {
        (async () => {
            setLoading(true);
            try {
                const v = await veiculosRepo.find(id);
                const veiculoData = v?.veiculo || v;
                setVeiculo(veiculoData);

                const lista = await repo.listByVeiculo(id);
                const ult = lista?.[0];

                setValoresAnteriores({
                    km: integerNumberValue(ult?.km_final || ult?.km_inicial || 0),
                    hr: integerNumberValue(ult?.hr_final || ult?.hr_inicial || 0),
                });
            } catch (err) {
                console.error('Erro:', err);
            } finally {
                setLoading(false);
            }
        })();
    }, [id]);

    const handleField = (field, value) => {
        setForm((f) => ({ ...f, [field]: value }));
    };

    const handleCapture = ({ dataUrl, blob, width, height }) => {
        setForm((f) => ({
            ...f,
            arquivo_app: { dataUrl, width, height, size: blob.size },
        }));
        setCameraOpen(false);
    };

    const validate = () => {
        if (!form.descricao_atividade.trim() || form.descricao_atividade.trim().length < 3) {
            return 'Descreva a atividade (mínimo 3 caracteres).';
        }
        const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
        if (isMaquina && !form.hr_inicial) {
            return 'Informe o horímetro inicial.';
        }
        if (!isMaquina && !form.km_inicial) {
            return 'Informe a quilometragem inicial.';
        }
        return null;
    };

    const handleSave = useCallback(async () => {
        const err = validate();
        if (err) { setError(err); return; }
        setError(null);
        setSaving(true);

        try {
            const now = nowLocalTimestamp();
            const payload = {
                veiculo_id: id,
                user_id: userId,
                user_create: auth?.user?.email || '',
                data: now,
                horario_inicial: now,
                ciclo_status: 'ABERTO',
                km_inicial: form.km_inicial ? integerNumberValue(form.km_inicial) : null,
                km_anterior: valoresAnteriores.km || null,
                hr_inicial: form.hr_inicial ? integerNumberValue(form.hr_inicial) : null,
                hr_anterior: valoresAnteriores.hr || null,
                descricao_atividade: form.descricao_atividade.trim(),
                arquivo_app_data_url: form.arquivo_app?.dataUrl || null,
            };
            await repo.create(payload);
            router.visit(voltar);
        } catch (e) {
            setError(e.message || 'Erro ao salvar.');
            setSaving(false);
        }
    }, [form, id, userId, auth, valoresAnteriores]);

    if (loading) {
        return (
            <MobileLayout header="Abrir diário" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    // BLOQUEIO: se há diário aberto em outro veículo, mostra aviso
    const blockers = getOpenInOtherVehicle(id);
    if (blockers.length > 0) {
        return (
            <MobileLayout header="Abrir diário" backUrl={voltar} hideBottomNav>
                <Head title="Abrir diário" />
                <div className="p-4 space-y-3">
                    <Aviso tipo="atencao">
                        Você tem um diário aberto em outro veículo. Feche esse diário antes de abrir um novo.
                    </Aviso>
                    <ul className="space-y-2.5">
                        {blockers.map((b) => (
                            <li key={`${b.kind}-${b.id}`} className={`${patio.cartao} p-3 space-y-3`}>
                                <div>
                                    <p className={patio.rotulo}>Diário aberto</p>
                                    <p className="font-patio-cond text-[24px] font-bold leading-none">{b.prefixo}</p>
                                </div>
                                {b.kind === 'diario' && (podeFechar ? (
                                    <Link href={`/mobile/veiculos/${b.veiculo_id}/diario-bordo/${b.id}/close`} className={`${patio.botaoPrincipal} w-full`}>
                                        <i className="fa-solid fa-flag-checkered" aria-hidden="true" /> Ir para fechar
                                    </Link>
                                ) : (
                                    <Link href={`/mobile/veiculos/${b.veiculo_id}/diario-bordo/${b.id}`} className={`${patio.botaoSecundario} w-full`}>
                                        Ver diário aberto
                                    </Link>
                                ))}
                            </li>
                        ))}
                    </ul>
                    <Link href={voltar} className={`${patio.botaoSecundario} w-full`}>Voltar</Link>
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
    const unidade = isMaquina ? 'h' : 'km';
    const anterior = isMaquina ? valoresAnteriores.hr : valoresAnteriores.km;
    const digitado = integerNumberValue(isMaquina ? form.hr_inicial : form.km_inicial);
    const abaixoDoAnterior = anterior > 0 && digitado > 0 && digitado < anterior;

    return (
        <MobileLayout header="Abrir diário" backUrl={voltar} hideBottomNav>
            <Head title="Abrir diário de bordo" />

            {/* Início e responsável vêm do aparelho e do login: não se digitam. */}
            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    Início: <strong className="text-white">{nowLocalDMYHM()}</strong>
                    {auth?.user?.name && <> · Responsável: <strong className="text-white">{auth.user.name}</strong></>}
                </p>
            </FaixaVeiculo>

            <div className="p-4 pb-16 space-y-5">
                <div className="space-y-2">
                    <IntegerInput
                        variant="patio"
                        label={isMaquina ? 'Horímetro inicial' : 'KM inicial'}
                        required
                        value={isMaquina ? form.hr_inicial : form.km_inicial}
                        onChange={(v) => handleField(isMaquina ? 'hr_inicial' : 'km_inicial', v)}
                        suffix={unidade}
                        placeholder={anterior ? String(anterior) : '0'}
                    />
                    <p className="text-[14px] text-[#45453F]">
                        Último registro: <strong>{anterior ? `${br(anterior)} ${unidade}` : 'nenhum no aparelho'}</strong>
                    </p>
                    {abaixoDoAnterior && (
                        <Aviso tipo="atencao">
                            Menor que o último registro ({br(anterior)} {unidade}). Confira {isMaquina ? 'o horímetro' : 'o painel'}.
                        </Aviso>
                    )}
                </div>

                <Campo rotulo="Atividade" obrigatorio htmlFor="diario-atividade">
                    <textarea
                        id="diario-atividade"
                        rows={4}
                        value={form.descricao_atividade}
                        onChange={(e) => handleField('descricao_atividade', e.target.value)}
                        placeholder="O que vai ser feito? Ex.: levar brita para a obra"
                        className={patio.textoLongo}
                    />
                </Campo>

                <FotoDoFormulario
                    rotulo="Foto da abertura (opcional)"
                    textoDoBotao="Tirar foto"
                    foto={form.arquivo_app?.dataUrl}
                    onTirar={() => setCameraOpen(true)}
                    onRemover={() => setForm((f) => ({ ...f, arquivo_app: null }))}
                />

                {/* Regra que o motorista precisa LER antes de abrir: abertura obriga fechamento. */}
                <Aviso tipo="atencao">
                    Depois de abrir, você precisa <strong className="underline">fechar este diário</strong> antes de abrir outro, em qualquer veículo.
                </Aviso>
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving
                        ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Abrindo…</>
                        : <><i className="fa-solid fa-play" aria-hidden="true" /> Abrir diário</>}
                </button>
            </RodapeDeAcoes>

            <CameraCapture isOpen={cameraOpen} onClose={() => setCameraOpen(false)}
                onCapture={handleCapture} title="Foto da abertura" quality={0.7} maxDimension={1920} />
        </MobileLayout>
    );
}
