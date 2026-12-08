<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\{Romaneio, RomaneioVersao, VeiculoLocacao};
use App\Models\User;
use App\Services\Frota\{RomaneioAccess, RomaneioWorkflow};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RomaneioController extends Controller
{
    private function approval(Request $request): bool { return $request->routeIs('admin.frota.romaneios-aprovacoes.*'); }
    private function query(Request $request)
    {
        $branches = $request->user()->obrasForCompany(CompanyContext::id())->pluck('obras.id');
        return Romaneio::query()->whereHas('movimentacao', fn ($q) => $q
            ->where(fn ($q) => $q->whereNull('id_obra')->orWhereIn('id_obra', $branches))
            ->where(fn ($q) => $q->whereNull('id_obraDestino')->orWhereIn('id_obraDestino', $branches)));
    }
    public function index(Request $request)
    {
        $approval = $this->approval($request);
        app(RomaneioAccess::class)->manager($request->user(), 'list', null, $approval);
        $request->validate(['status' => 'nullable|in:rascunho,em_aprovacao,aprovado,disponibilizado,recebido,em_execucao,concluido,cancelado,devolvido', 'q' => 'nullable|string|max:100', 'veiculo_id' => 'nullable|integer', 'motorista_id' => 'nullable|integer']);
        $branch = \App\Support\BranchFilter::value($request, 'filial_id');
        $query = $this->query($request);
        $query->when($branch !== null, fn ($q) => $q->whereHas('movimentacao', fn ($m) => \App\Support\BranchFilter::apply($m, 'id_obraDestino', $branch)))
            ->when($request->filled('veiculo_id'), fn ($q) => $q->whereHas('movimentacao', fn ($m) => $m->where('veiculo_id', $request->veiculo_id)))
            ->when($request->filled('motorista_id'), fn ($q) => $q->where('rascunho->motorista_user_id', (int)$request->motorista_id));
        $counts = (clone $query)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $approvalHours = max(1, config('romaneios.approval_sla_hours')); $receiptHours = max(1, config('romaneios.receipt_sla_hours'));
        $alerts = (clone $query)->where(fn ($q) => $q->where(fn ($q) => $q->where('status', 'em_aprovacao')->where('updated_at', '<', now()->subHours($approvalHours)))
            ->orWhere(fn ($q) => $q->whereIn('status', ['aprovado', 'disponibilizado'])->where('updated_at', '<', now()->subHours($receiptHours))))->count();
        $records = $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('q'), fn ($q) => $q->where('numero', 'like', '%'.$request->q.'%'))
            ->orderByDesc('updated_at')->paginate(10)->withQueryString();
        return Inertia::render('Admin/Frota/Romaneios/Index', ['records' => $records, 'counts' => $counts, 'alerts' => $alerts, 'approval' => $approval, 'filters' => $request->only('status', 'q', 'filial_id', 'veiculo_id', 'motorista_id'),
            'branches' => $request->user()->obrasForCompany(CompanyContext::id())->get(['obras.id', 'nome_fantasia']),
            'vehicles' => \App\Models\Frota\Veiculo::orderBy('prefixo')->get(['id', 'prefixo']),
            'drivers' => User::whereHas('funcionario', fn ($q) => $q->where('user_funcionario.company_id', CompanyContext::id()))->get(['users.id', 'name']),
            'canCreate' => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.romaneios', 'create')]);
    }
    public function create(Request $request)
    {
        app(RomaneioAccess::class)->manager($request->user(), 'create');
        return Inertia::render('Admin/Frota/Romaneios/Form', $this->options($request) + ['record' => null]);
    }
    private function options(Request $request): array
    {
        $branches = $request->user()->obrasForCompany(CompanyContext::id())->pluck('obras.id');
        return ['movements' => VeiculoLocacao::with('veiculo:id,prefixo,placa')->where(fn ($q) => $q->whereNull('id_obra')->orWhereIn('id_obra', $branches))->where(fn ($q) => $q->whereNull('id_obraDestino')->orWhereIn('id_obraDestino', $branches))->orderByDesc('id')->limit(200)->get(),
            'drivers' => User::where('is_active', true)->whereHas('funcionario', fn ($q) => $q->where('user_funcionario.company_id', CompanyContext::id()))->get(['users.id', 'name'])];
    }
    public function store(Request $request, RomaneioWorkflow $flow)
    {
        $record = $flow->create($request->all(), $request->user());
        return redirect()->route('admin.frota.romaneios.show', $record)->with('success', 'Rascunho de romaneio cadastrado. Ainda não foi aprovado.');
    }
    public function edit(Request $request, Romaneio $romaneio)
    {
        app(RomaneioAccess::class)->manager($request->user(), 'edit', $romaneio);
        abort_unless(in_array($romaneio->status, ['rascunho', 'devolvido'], true), 409);
        return Inertia::render('Admin/Frota/Romaneios/Form', $this->options($request) + ['record' => $romaneio]);
    }
    public function action(Request $request, Romaneio $romaneio, string $acao, RomaneioWorkflow $flow)
    {
        $request->validate(['lock_version' => 'required|integer|min:1', 'motivo' => 'nullable|string|max:2000', 'version_id' => 'nullable|integer', 'version_hash' => 'nullable|string|size:64']);
        $flow->action($romaneio, $acao, $request->all(), $request->user());
        return back()->with('success', 'Ação registrada no histórico do romaneio.');
    }
    public function show(Request $request, Romaneio $romaneio)
    {
        $approval = $this->approval($request);
        app(RomaneioAccess::class)->manager($request->user(), 'view', $romaneio, $approval);
        $romaneio->load('versoes.recebimentos', 'eventos');
        // Datas com fuso (ISO 8601): cruas, "Y-m-d H:i:s" em UTC eram lidas como hora local no navegador.
        $delivery = DB::table('romaneio_destinatarios')->whereIn('version_id', $romaneio->versoes->pluck('id'))->get()->map(function ($d) {
            foreach (['disponibilizado_em', 'visualizado_em'] as $campo) $d->$campo = $d->$campo ? \Illuminate\Support\Carbon::parse($d->$campo)->toIso8601String() : null;
            return $d;
        });
        // Nomes de quem aparece no histórico, no aceite e na entrega (só id e nome).
        $pessoas = \App\Models\User::whereIn('id', $romaneio->eventos->pluck('user_id')
            ->merge($romaneio->versoes->flatMap->recebimentos->pluck('user_id'))
            ->merge($delivery->pluck('user_id'))->filter()->unique()->values())->pluck('name', 'id');
        return Inertia::render('Admin/Frota/Romaneios/Show', ['record' => $romaneio, 'approval' => $approval, 'pessoas' => $pessoas,
            'canEdit' => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.romaneios', 'edit'),
            'canCancel' => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.romaneios', 'delete'),
            'canApprove' => $approval && $romaneio->created_by !== $request->user()->id && $romaneio->versoes->first()?->submitted_by !== $request->user()->id && $request->user()->hasModulePermission(CompanyContext::id(), 'frota.romaneios-aprovacoes', 'edit'),
            'delivery' => $delivery,
            'outbox' => DB::table('romaneio_outbox')->where('romaneio_id', $romaneio->id)->get(['id', 'status', 'attempts', 'last_error', 'next_attempt_at'])]);
    }
    public function pdf(Request $request, RomaneioVersao $versao)
    {
        app(RomaneioAccess::class)->manager($request->user(), 'view', $versao->romaneio, $this->approval($request));
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('frota.romaneio-pdf', ['version' => $versao, 'record' => $versao->romaneio])->stream('romaneio-'.$versao->romaneio_id.'-v'.$versao->version.'.pdf', ['Attachment' => false])->header('Cache-Control', 'private, no-store');
    }
}
