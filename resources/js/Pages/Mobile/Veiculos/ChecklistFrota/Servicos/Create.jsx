// resources/js/Pages/Mobile/Veiculos/ChecklistFrota/Servicos/Create.jsx
// -----------------------------------------------------------------------------
// Registro de checklist — CADASTRO ÚNICO (decisão da gerência, 2026-07-08),
// no visual "Pátio".
//
// REGRAS:
//   - Sem ciclo de abertura/encerramento: um checklist é um registro completo
//   - Único impedimento: intervalo mínimo de 1h entre checklists do mesmo
//     usuário no mesmo veículo (anti-duplicação; validado aqui e no servidor)
//   - Cada item: Conforme / Não conforme (+observação obrigatória) + FOTO
// -----------------------------------------------------------------------------

import { useEffect, useState, useCallback } from 'react';
import { router, Head, usePage, Link } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/checklistsRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import IntegerInput from '@/Components/Mobile/IntegerInput';
import CameraCapture from '@/Components/Mobile/CameraCapture';
import ItemDoChecklist from '@/Components/Mobile/ItemDoChecklist';
import { patio, Campo, Aviso, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';
import { integerNumberValue } from '@/utils/numberInput';
import { nowLocalDMYHM, nowLocalTimestamp } from '@/utils/datetime';

const COOLDOWN_MS = 60 * 60 * 1000; // 1 hora entre checklists (usuário+veículo)

export default function ChecklistCreate({ veiculoId, templateId }) {
    const parts = window.location.pathname.split('/');
    const id = Number(veiculoId || parts[parts.indexOf('veiculos') + 1]);
    const tplId = templateId || parts[parts.length - 1].split('?')[0];
    const { auth } = usePage().props;
    const userId = auth?.user?.id;
    const voltar = `/mobile/veiculos/${id}/checklist`;

    const [veiculo, setVeiculo] = useState(null);
    const [template, setTemplate] = useState(null);
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState(null);
    const [reloadKey, setReloadKey] = useState(0); // "Tentar novamente" re-dispara o load
    const [cooldownMin, setCooldownMin] = useState(null); // minutos restantes do intervalo de 1h
    const [respostas, setRespostas] = useState({}); // { item_id: { ok, obs, foto_data_url } }
    const [meta, setMeta] = useState({
        responsavel: auth?.user?.name || '',
        km_atual: '',
        hr_atual: '',
        observacao_geral: '',
    });
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const [cameraOpen, setCameraOpen] = useState(null); // item_id atualmente capturando

    useEffect(() => {
        (async () => {
            setLoading(true);
            setLoadError(null);
            try {
                const v = await veiculosRepo.find(id);
                setVeiculo(v?.veiculo || v);

                // Cooldown de 1h (regra da gerência): já existe checklist DESTE
                // usuário NESTE veículo há menos de 1h? Checagem local para
                // feedback imediato — o servidor revalida no sync.
                const servicos = await repo.listServicosByVeiculo(id);
                const agora = Date.now();
                const recente = (servicos || []).find((s) => {
                    if (Number(s.user_id) !== Number(userId)) return false;
                    const t = s.data ? new Date(s.data).getTime() : 0;
                    return t && Math.abs(agora - t) < COOLDOWN_MS;
                });
                setCooldownMin(recente
                    ? Math.max(1, 60 - Math.round(Math.abs(agora - new Date(recente.data).getTime()) / 60000))
                    : null);

                let tpl = await repo.findChecklist(tplId);
                // Deep-link/refresh com cache frio: o template só é populado ao
                // visitar o Index do checklist. Se ausente (ou sem itens),
                // tenta sincronizar direto do servidor antes de desistir.
                if (!tpl?.itens?.length) {
                    try {
                        await repo.syncChecklists(id);
                        tpl = await repo.findChecklist(tplId);
                    } catch (_) { /* offline/servidor indisponível — tratado abaixo */ }
                }

                if (tpl?.itens?.length) {
                    setTemplate(tpl);
                    const init = {};
                    tpl.itens.forEach((it) => {
                        init[it.id] = { ok: null, obs: '', foto_data_url: null };
                    });
                    setRespostas(init);
                } else {
                    setTemplate(null);
                    setLoadError('Este checklist ainda não está disponível neste dispositivo. Conecte-se à internet e tente novamente.');
                }
            } catch (err) {
                setLoadError(err.message || 'Falha ao carregar o checklist.');
            } finally {
                setLoading(false);
            }
        })();
    }, [id, tplId, reloadKey]);

    const setResposta = (itemId, key, value) => {
        setRespostas((r) => ({ ...r, [itemId]: { ...(r[itemId] || {}), [key]: value } }));
    };

    const handleCaptureItem = ({ dataUrl }) => {
        if (!cameraOpen) return;
        setResposta(cameraOpen, 'foto_data_url', dataUrl);
        setCameraOpen(null);
    };

    const handleSave = useCallback(async () => {
        const obrigatorios = (template?.itens || []).filter((i) => i.obrigatorio !== false);
        const naoRespondidos = obrigatorios.filter((i) => respostas[i.id]?.ok == null);
        if (naoRespondidos.length) {
            setError(naoRespondidos.length === 1
                ? 'Falta responder 1 item obrigatório.'
                : `Faltam responder ${naoRespondidos.length} itens obrigatórios.`);
            return;
        }
        // Não conformidade exige evidência: observação obrigatória
        // (o servidor valida a mesma regra — ver StoreChecklistServicoRequest).
        const semObs = (template?.itens || []).filter(
            (i) => respostas[i.id]?.ok === false && !(respostas[i.id]?.obs || '').trim()
        );
        if (semObs.length) {
            const nomes = semObs.map((i) => i.nome || i.descricao).slice(0, 3).join(', ');
            setError(`Descreva a não conformidade de: ${nomes}${semObs.length > 3 ? '…' : ''}`);
            return;
        }
        setSaving(true);
        setError(null);
        try {
            const now = nowLocalTimestamp();
            const payload = {
                veiculo_id: id,
                checklist_id: Number(tplId),
                user_id: userId,
                user_create: auth?.user?.email || '',
                template_nome: template?.nome || template?.titulo || null,
                data: now,
                responsavel: meta.responsavel,
                km_atual: meta.km_atual ? integerNumberValue(meta.km_atual) : null,
                hr_atual: meta.hr_atual ? integerNumberValue(meta.hr_atual) : null,
                observacao_geral: meta.observacao_geral,
                respostas: Object.entries(respostas).map(([itemId, r]) => ({
                    item_id: Number(itemId),
                    item_nome: template.itens.find((i) => i.id == itemId)?.nome,
                    ok: r.ok,
                    obs: r.obs || null,
                    foto_data_url: r.foto_data_url || null,
                })),
            };
            await repo.createServico(payload);
            router.visit(voltar);
        } catch (e) {
            setError(e.message);
            setSaving(false);
        }
    }, [respostas, meta, id, tplId, template, auth, userId]);

    if (loading) {
        return (
            <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    // Cooldown de 1h: já registrou checklist deste veículo há pouco
    if (cooldownMin != null) {
        return (
            <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
                <Head title="Checklist" />
                <div className="p-4 space-y-3">
                    <section className={`${patio.cartao} p-5 text-center space-y-2`}>
                        <i className="fa-solid fa-clock text-4xl" aria-hidden="true" />
                        <p className={patio.titulo}>Aguarde para registrar de novo</p>
                        <p className="text-[16px] leading-snug">
                            Você já registrou um checklist deste veículo há pouco. O próximo fica liberado em
                        </p>
                        <p className="font-patio-cond text-[44px] font-bold leading-none">{cooldownMin} min</p>
                    </section>
                    <Link href={voltar} className={`${patio.botaoSecundario} w-full`}>Voltar</Link>
                </div>
            </MobileLayout>
        );
    }

    // Template indisponível (cache frio + sem rede): erro claro com retry,
    // em vez do antigo spinner infinito.
    if (!template) {
        return (
            <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
                <Head title="Checklist" />
                <div className="p-4 space-y-3">
                    <Aviso tipo="atencao">{loadError || 'Não foi possível carregar este checklist.'}</Aviso>
                    <button type="button" onClick={() => setReloadKey((k) => k + 1)} className={`${patio.botaoPrincipal} w-full`}>
                        <i className="fa-solid fa-rotate-right" aria-hidden="true" /> Tentar novamente
                    </button>
                    <Link href={voltar} className={`${patio.botaoSecundario} w-full`}>Voltar</Link>
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo == 4 || veiculo?.tipo_hr == 1;
    const respondidos = Object.values(respostas).filter((r) => r.ok != null).length;
    const naoConformes = Object.values(respostas).filter((r) => r.ok === false).length;
    const total = template.itens?.length || 0;
    const nomeDoModelo = template.nome || template.titulo || 'Checklist';

    return (
        <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
            <Head title="Novo checklist" />

            <FaixaVeiculo veiculo={veiculo}>
                <div>
                    <p className="font-patio-cond text-[26px] font-bold uppercase leading-none">{nomeDoModelo}</p>
                    <p className="text-[14px] text-patio-claro mt-1.5">
                        {nowLocalDMYHM()} · {total} {total === 1 ? 'item' : 'itens'}
                    </p>
                </div>
            </FaixaVeiculo>

            <div className="p-4 pb-24 space-y-4">
                <Campo rotulo="Responsável" htmlFor="checklist-responsavel">
                    <input
                        id="checklist-responsavel"
                        value={meta.responsavel}
                        onChange={(e) => setMeta((m) => ({ ...m, responsavel: e.target.value }))}
                        className={patio.entrada}
                    />
                </Campo>

                <IntegerInput
                    variant="patio"
                    label={isMaquina ? 'Horímetro atual' : 'KM atual'}
                    value={isMaquina ? meta.hr_atual : meta.km_atual}
                    onChange={(v) => setMeta((m) => ({ ...m, [isMaquina ? 'hr_atual' : 'km_atual']: v }))}
                    suffix={isMaquina ? 'h' : 'km'}
                />

                <div className="space-y-3">
                    {(template.itens || []).map((item, idx) => (
                        <ItemDoChecklist
                            key={item.id}
                            numero={idx + 1}
                            nome={item.nome || item.descricao}
                            critico={!!item.critico}
                            obrigatorio={item.obrigatorio !== false}
                            resposta={respostas[item.id]}
                            onResponder={(ok) => setResposta(item.id, 'ok', ok)}
                            onDescrever={(texto) => setResposta(item.id, 'obs', texto)}
                            foto={respostas[item.id]?.foto_data_url || null}
                            onTirarFoto={() => setCameraOpen(item.id)}
                            onRemoverFoto={() => setResposta(item.id, 'foto_data_url', null)}
                        />
                    ))}
                </div>

                <Campo rotulo="Observação geral" htmlFor="checklist-observacao">
                    <textarea
                        id="checklist-observacao"
                        rows={3}
                        value={meta.observacao_geral}
                        onChange={(e) => setMeta((m) => ({ ...m, observacao_geral: e.target.value }))}
                        placeholder="Opcional"
                        className={patio.textoLongo}
                    />
                </Campo>

                {/* Regra vigente: cadastro único, com intervalo mínimo de 1h */}
                <Aviso tipo="info">Um novo checklist deste veículo só poderá ser registrado depois de 1 hora.</Aviso>
            </div>

            <RodapeDeAcoes erro={error}>
                {/* Progresso fica junto do Salvar: o motorista vê o que falta sem rolar a tela */}
                <div className="w-full" aria-live="polite">
                    <div className="flex items-baseline justify-between text-[14px] font-semibold">
                        <span>{respondidos} de {total} respondidos</span>
                        {naoConformes > 0 && <span className="text-red-700">{naoConformes} não {naoConformes === 1 ? 'conforme' : 'conformes'}</span>}
                    </div>
                    <div className="h-2 mt-1 bg-patio-painel rounded-full overflow-hidden">
                        <div className="h-full bg-patio-ink rounded-full transition-all" style={{ width: `${total > 0 ? (respondidos / total) * 100 : 0}%` }} />
                    </div>
                </div>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving
                        ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Salvando…</>
                        : <><i className="fa-solid fa-check" aria-hidden="true" /> Salvar checklist</>}
                </button>
            </RodapeDeAcoes>

            <CameraCapture
                isOpen={!!cameraOpen}
                onClose={() => setCameraOpen(null)}
                onCapture={handleCaptureItem}
                title={cameraOpen ? 'Foto do item' : ''}
                quality={0.7}
                maxDimension={1600}
            />
        </MobileLayout>
    );
}
