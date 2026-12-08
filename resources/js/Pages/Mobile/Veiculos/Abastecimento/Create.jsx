// resources/js/Pages/Mobile/Veiculos/Abastecimento/Create.jsx
// -----------------------------------------------------------------------------
// Cadastro de Abastecimento — port das regras do legado (legado RN), no
// visual "Pátio" (alto contraste, alvos grandes).
//
// CARACTERÍSTICAS:
//   - Máscara BRL (R$ X,YZ) em valor_do_litro e valor_total
//   - Máscara decimal (123,7) em quantidade de litros
//   - Máscara integer pura em km/hr atual (não aceita separador algum)
//   - Cálculo automático: valor_total = quantidade × valor_do_litro
//   - Câmera-only para foto do comprovante (CameraCapture sem fallback de galeria)
//   - Validações do legado:
//       * km_atual >= km_anterior
//       * hr_atual >= hr_anterior
//   - Hodômetro/horímetro anterior calculado do último abastecimento
//   - Aviso (sem bloquear) quando a leitura daria consumo impossível: esse
//     abastecimento ficaria fora das médias de consumo.
// -----------------------------------------------------------------------------

import { useEffect, useState, useCallback } from 'react';
import { router, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/abastecimentosRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import MoneyInput from '@/Components/Mobile/MoneyInput';
import DecimalInput from '@/Components/Mobile/DecimalInput';
import IntegerInput from '@/Components/Mobile/IntegerInput';
import CameraCapture from '@/Components/Mobile/CameraCapture';
import { patio, Campo, Opcoes, Aviso, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';
import { conferirLeitura, formatarConsumo } from '@/offline/indicadoresCombustivel';
import {
    currencyToNumber,
    decimalToNumber,
    integerNumberValue,
} from '@/utils/numberInput';
import { nowLocalDMYHM, nowLocalTimestamp } from '@/utils/datetime';

const COMBUSTIVEIS = ['Diesel S10', 'Diesel S500', 'Gasolina', 'Etanol', 'GNV', 'Arla 32'];
const br = (n) => Number(n || 0).toLocaleString('pt-BR');

export default function AbastecimentoCreate({ veiculoId }) {
    const id = veiculoId || window.location.pathname.split('/').reverse()[2];
    const voltar = `/mobile/veiculos/${id}/abastecimentos`;
    const [veiculo, setVeiculo] = useState(null);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const [cameraOpen, setCameraOpen] = useState(false);
    const [valoresAnteriores, setValoresAnteriores] = useState({ km: 0, hr: 0 });

    const [form, setForm] = useState({
        veiculo_id: Number(id),
        data: nowLocalTimestamp(),
        fornecedor: '',
        combustivel: 'Diesel S10',
        quantidade: '',
        valor_do_litro: '',
        valor_total: '',
        km_atual: '',
        hr_atual: '',
        observacao: '',
        arquivo_app: null,         // { dataUrl, size, width, height }
    });

    // -------------------------------------------------------------------------
    // Carrega veículo + último abastecimento para calcular km/hr anterior
    // -------------------------------------------------------------------------
    useEffect(() => {
        (async () => {
            setLoading(true);
            try {
                const v = await veiculosRepo.find(id);
                const veiculoData = v?.veiculo || v;
                setVeiculo(veiculoData);

                // Busca último abastecimento desse veículo no cache local
                const lista = await repo.listByVeiculo(id);
                const ult = lista?.[0]; // já vem ordenado desc por data

                setValoresAnteriores({
                    km: integerNumberValue(ult?.km_atual || 0),
                    hr: integerNumberValue(ult?.hr_atual || 0),
                });
            } catch (err) {
                console.error('Erro ao carregar veículo:', err);
            } finally {
                setLoading(false);
            }
        })();
    }, [id]);

    // -------------------------------------------------------------------------
    // Auto-cálculo do valor total quando quantidade ou valor_do_litro mudam
    // -------------------------------------------------------------------------
    useEffect(() => {
        const q = decimalToNumber(form.quantidade);
        const v = currencyToNumber(form.valor_do_litro);
        if (q > 0 && v > 0) {
            const total = q * v;
            const centavos = Math.round(total * 100);
            // Formata como mascarado: "1234" centavos → "R$ 12,34"
            const masked = (centavos / 100).toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
            setForm((f) => ({ ...f, valor_total: `R$ ${masked}` }));
        } else {
            setForm((f) => ({ ...f, valor_total: '' }));
        }
    }, [form.quantidade, form.valor_do_litro]);

    const handleField = (field, value) => {
        setForm((f) => ({ ...f, [field]: value }));
    };

    // -------------------------------------------------------------------------
    // Captura de foto
    // -------------------------------------------------------------------------
    const handleCapture = ({ dataUrl, blob, width, height }) => {
        setForm((f) => ({
            ...f,
            arquivo_app: { dataUrl, width, height, size: blob.size },
        }));
        setCameraOpen(false);
    };

    const handleRemovePhoto = () => {
        setForm((f) => ({ ...f, arquivo_app: null }));
    };

    // -------------------------------------------------------------------------
    // Validação (regras do legado)
    // -------------------------------------------------------------------------
    const validate = () => {
        if (!form.fornecedor.trim()) return 'Informe o fornecedor/posto.';
        if (!form.combustivel) return 'Selecione o combustível.';

        const quantidade = decimalToNumber(form.quantidade);
        const valorLitro = currencyToNumber(form.valor_do_litro);

        if (quantidade <= 0) return 'Informe a quantidade em litros.';
        if (valorLitro <= 0) return 'Informe o valor por litro.';

        const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;

        if (isMaquina) {
            const hrAtual = integerNumberValue(form.hr_atual);
            const hrAnterior = valoresAnteriores.hr;
            if (!hrAtual) return 'Informe o horímetro atual.';
            if (hrAtual < hrAnterior) {
                return `Horímetro atual (${hrAtual}h) não pode ser menor que o anterior (${hrAnterior}h).`;
            }
        } else {
            const kmAtual = integerNumberValue(form.km_atual);
            const kmAnterior = valoresAnteriores.km;
            if (!kmAtual) return 'Informe a quilometragem atual.';
            if (kmAtual < kmAnterior) {
                return `Hodômetro atual (${kmAtual} km) não pode ser menor que o anterior (${kmAnterior} km).`;
            }
        }
        return null;
    };

    // -------------------------------------------------------------------------
    // Salvar
    // -------------------------------------------------------------------------
    const handleSave = useCallback(async () => {
        const err = validate();
        if (err) {
            setError(err);
            return;
        }
        setError(null);
        setSaving(true);

        try {
            const payload = {
                veiculo_id: Number(id),
                data: form.data || nowLocalTimestamp(),
                fornecedor: form.fornecedor.trim(),
                combustivel: form.combustivel,
                quantidade: decimalToNumber(form.quantidade),
                valor_do_litro: currencyToNumber(form.valor_do_litro),
                valor_total: currencyToNumber(form.valor_total),
                km_atual: form.km_atual ? integerNumberValue(form.km_atual) : null,
                hr_atual: form.hr_atual ? integerNumberValue(form.hr_atual) : null,
                km_anterior: valoresAnteriores.km || null,
                hr_anterior: valoresAnteriores.hr || null,
                observacao: form.observacao || '',
                // Foto como dataUrl base64 (será decoded no server)
                arquivo_app_data_url: form.arquivo_app?.dataUrl || null,
            };
            await repo.create(payload);
            router.visit(voltar);
        } catch (e) {
            setError(e.message || 'Erro ao salvar.');
            setSaving(false);
        }
    }, [form, id, valoresAnteriores, veiculo]);

    if (loading) {
        return (
            <MobileLayout header="Abastecer" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl mb-2" aria-hidden="true" />
                    <p className="text-[15px]">Carregando…</p>
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
    const anterior = isMaquina ? valoresAnteriores.hr : valoresAnteriores.km;
    const conferencia = conferirLeitura({
        unidade: isMaquina ? 'hr' : 'km',
        anterior,
        atual: integerNumberValue(isMaquina ? form.hr_atual : form.km_atual),
        litros: decimalToNumber(form.quantidade),
        combustivel: form.combustivel,
    });
    const unidade = isMaquina ? 'h' : 'km';

    return (
        <MobileLayout header="Abastecer" backUrl={voltar} hideBottomNav>
            <Head title="Novo abastecimento" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    <i className="fa-solid fa-clock mr-1.5" aria-hidden="true" />
                    Registrado agora: {nowLocalDMYHM()}
                </p>
            </FaixaVeiculo>

            {/* pb extra: o rodapé fixo com o erro cresce acima do espaço da barra de baixo. */}
            <div className="p-4 pb-16 space-y-5">
                {/* Leitura do painel do veículo */}
                <div className="space-y-2">
                    <IntegerInput
                        variant="patio"
                        label={isMaquina ? 'Horímetro atual' : 'KM atual'}
                        required
                        value={isMaquina ? form.hr_atual : form.km_atual}
                        onChange={(v) => handleField(isMaquina ? 'hr_atual' : 'km_atual', v)}
                        suffix={unidade}
                        placeholder={anterior ? String(anterior) : '0'}
                    />
                    <p className="text-[14px] text-[#45453F]">
                        Anterior: <strong>{anterior ? `${br(anterior)} ${unidade}` : 'sem registro no aparelho'}</strong>
                        {conferencia && <> · {isMaquina ? 'trabalhou' : 'rodou'} <strong>{br(conferencia.trecho)} {unidade}</strong></>}
                    </p>
                    {conferencia && !conferencia.plausivel && (
                        <Aviso tipo="atencao">
                            Confira {isMaquina ? 'o horímetro' : 'o KM'} e os litros: daria {formatarConsumo(conferencia.consumo)} {isMaquina ? 'L/h' : 'km/L'}.
                            Assim este abastecimento fica fora da média de consumo.
                        </Aviso>
                    )}
                </div>

                <Campo rotulo="Posto / fornecedor" obrigatorio htmlFor="abastecimento-fornecedor">
                    <input
                        id="abastecimento-fornecedor"
                        type="text"
                        value={form.fornecedor}
                        onChange={(e) => handleField('fornecedor', e.target.value)}
                        placeholder="Ex.: Posto Shell BR-101"
                        autoComplete="off"
                        className={patio.entrada}
                    />
                </Campo>

                <Opcoes
                    rotulo="Combustível"
                    obrigatorio
                    opcoes={COMBUSTIVEIS}
                    valor={form.combustivel}
                    onChange={(c) => handleField('combustivel', c)}
                />

                <div className="grid grid-cols-2 gap-3">
                    <DecimalInput
                        variant="patio"
                        label="Litros"
                        required
                        value={form.quantidade}
                        onChange={(v) => handleField('quantidade', v)}
                        suffix="L"
                        placeholder="0,0"
                    />
                    <MoneyInput
                        variant="patio"
                        label="Preço do litro"
                        required
                        value={form.valor_do_litro}
                        onChange={(v) => handleField('valor_do_litro', v)}
                        placeholder="R$ 0,00"
                    />
                </div>

                {/* Valor total (calculado automaticamente) */}
                <div className="flex items-center justify-between gap-3 bg-patio-painel rounded-md px-4 py-3" aria-live="polite">
                    <div>
                        <p className="text-[13px] font-bold uppercase tracking-wide text-[#45453F]">Total</p>
                        <p className="text-[12px] text-patio-cinza">litros × preço do litro</p>
                    </div>
                    <p className="font-patio-cond text-[32px] font-bold leading-none">{form.valor_total || 'R$ 0,00'}</p>
                </div>

                {/* Foto do comprovante */}
                <div>
                    <p className={patio.rotulo}>Foto do comprovante</p>
                    {form.arquivo_app?.dataUrl ? (
                        <div className="space-y-2">
                            <img
                                src={form.arquivo_app.dataUrl}
                                alt="Comprovante"
                                className="w-full h-48 object-cover rounded-md border-2 border-patio-ink"
                            />
                            <div className="grid grid-cols-2 gap-2">
                                <button type="button" onClick={() => setCameraOpen(true)} className={patio.botaoSecundario}>
                                    <i className="fa-solid fa-camera-rotate" aria-hidden="true" /> Tirar outra
                                </button>
                                <button type="button" onClick={handleRemovePhoto} className={patio.botaoPerigo}>
                                    <i className="fa-solid fa-trash" aria-hidden="true" /> Remover
                                </button>
                            </div>
                        </div>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setCameraOpen(true)}
                            className="w-full h-20 border-2 border-dashed border-patio-ink rounded-md bg-white flex items-center justify-center gap-3 font-patio-cond text-[20px] font-bold uppercase active:bg-patio-painel"
                        >
                            <i className="fa-solid fa-camera text-[26px]" aria-hidden="true" />
                            Tirar foto do comprovante
                        </button>
                    )}
                </div>

                <Campo rotulo="Observação" htmlFor="abastecimento-observacao">
                    <textarea
                        id="abastecimento-observacao"
                        rows={3}
                        value={form.observacao}
                        onChange={(e) => handleField('observacao', e.target.value)}
                        placeholder="Opcional"
                        className={patio.textoLongo}
                    />
                </Campo>

                <p className="text-[13px] text-patio-cinza">
                    <i className="fa-solid fa-mobile-screen mr-1" aria-hidden="true" />
                    Fica salvo no celular e vai para o servidor quando você sincronizar.
                </p>
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving
                        ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Salvando…</>
                        : <><i className="fa-solid fa-check" aria-hidden="true" /> Salvar</>}
                </button>
            </RodapeDeAcoes>

            {/* Camera modal */}
            <CameraCapture
                isOpen={cameraOpen}
                onClose={() => setCameraOpen(false)}
                onCapture={handleCapture}
                title="Foto do comprovante"
                quality={0.7}
                maxDimension={1920}
            />
        </MobileLayout>
    );
}
