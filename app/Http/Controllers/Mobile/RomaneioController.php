<?php

namespace App\Http\Controllers\Mobile;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\{RomaneioRecebimento, RomaneioVersao};
use App\Services\Frota\RomaneioWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class RomaneioController extends Controller
{
    public function page() { return Inertia::render('Mobile/Romaneios/Index'); }
    public function index(Request $request)
    {
        abort_unless($request->user()->is_active && $request->user()->companies()->whereKey(CompanyContext::id())->exists(), 403);
        $versions = RomaneioVersao::with(['romaneio', 'recebimentos' => fn ($q) => $q->where('user_id', $request->user()->id)])->whereIn('id', DB::table('romaneio_destinatarios')->where('user_id', $request->user()->id)->where('company_id', CompanyContext::id())->select('version_id'))->orderByDesc('id')->paginate(30);
        $versions->getCollection()->transform(fn ($version) => $this->data($version, $request));
        return response()->json($versions)->header('Cache-Control', 'private, no-store');
    }
    public function receive(Request $request, RomaneioVersao $versao, RomaneioWorkflow $flow)
    {
        $data = $request->validate(['client_uuid' => 'required|uuid', 'hash' => 'required|string|size:64', 'acknowledged' => 'accepted']);
        try { $receipt = $flow->receive($versao, $data, $request->user()); }
        catch (\Illuminate\Database\UniqueConstraintViolationException) { abort(409, 'Identificador de operação já utilizado. Atualize os romaneios.'); }
        $state = $versao->romaneio->fresh();
        return response()->json(['data' => ['id' => $receipt->client_uuid, 'client_uuid' => $receipt->client_uuid, 'version_id' => $versao->id, 'recebido_em' => $receipt->recebido_em, 'hash' => $receipt->hash, 'server_status' => $state->status, 'server_revision' => $state->lock_version]])->header('Cache-Control', 'private, no-store');
    }
    public function action(Request $request, RomaneioVersao $versao, string $acao, RomaneioWorkflow $flow)
    {
        $request->validate(['motivo' => 'nullable|string|max:2000', 'client_uuid' => 'required|uuid']);
        try { $flow->driverAction($versao, $acao, $request->user(), $request->client_uuid, $request->input('motivo')); }
        catch (\Illuminate\Database\UniqueConstraintViolationException) { abort(409, 'Identificador de operação já utilizado. Atualize os romaneios.'); }
        $state = $versao->romaneio->fresh();
        return response()->json(['data' => ['id' => $request->client_uuid, 'client_uuid' => $request->client_uuid, 'version_id' => $versao->id, 'server_status' => $state->status, 'server_revision' => $state->lock_version, 'acao' => $acao, 'confirmed_at' => now()->toIso8601String()]])->header('Cache-Control', 'private, no-store');
    }
    private function data(RomaneioVersao $version, Request $request): array
    {
        return $version->only(['id', 'romaneio_id', 'version', 'snapshot', 'hash', 'created_at']) + ['revision' => $version->romaneio->lock_version, 'as_of' => now()->toIso8601String(), 'numero' => $version->romaneio->numero, 'status' => $version->romaneio->status, 'current' => $version->romaneio->current_version === $version->version && in_array($version->romaneio->status, ['disponibilizado','recebido','em_execucao','concluido'], true), 'receipt' => $version->recebimentos->first()?->only(['recebido_em', 'client_uuid'])];
    }
    public function pdf(Request $request, RomaneioVersao $versao, RomaneioWorkflow $flow)
    {
        $flow->recipient($versao, $request->user());
        $flow->driverAction($versao, 'visualizar', $request->user(), (string) \Illuminate\Support\Str::uuid());
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('frota.romaneio-pdf', ['version' => $versao, 'record' => $versao->romaneio])->stream('romaneio-v'.$versao->version.'.pdf', ['Attachment' => false])->header('Cache-Control', 'private, no-store');
    }
}
