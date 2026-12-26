<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuPolitica;
use App\Models\Frota\PneuRegraMedida;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\AvisosPneus;
use App\Services\Frota\Pneus\RegrasPneus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Regras de pneus da empresa selecionada: as gerais e as de cada medida. */
class PneuRegraController extends Controller
{
    public function index(Request $request, AvisosPneus $avisos): Response
    {
        $regras = RegrasPneus::daEmpresa(CompanyContext::id());
        $emUso = Pneu::query()->where('situacao', '!=', 'sucata')->whereNotNull('medida')->groupBy('medida')
            ->selectRaw("medida, count(*) as total, sum(case when situacao = 'estoque' then 1 else 0 end) as estoque")->toBase()->get()
            ->groupBy(fn ($m) => RegrasPneus::chave($m->medida))->map(fn ($grupo) => [
                'medida' => $grupo->first()->medida, 'total' => (int) $grupo->sum('total'), 'estoque' => (int) $grupo->sum('estoque'),
            ]);

        return Inertia::render('Admin/Frota/Pneus/Regras', [
            'politica' => $regras->politica->only(['sulco_minimo', 'sulco_alerta', 'inspecao_dias', 'dot_anos', 'dot_aviso_meses', 'vidas_max', 'emails']),
            'personalizada' => $regras->politica->exists,
            'medidas' => collect($regras->medidas)->map(fn (PneuRegraMedida $r, $chave) => $r->toArray() + ['em_uso' => $emUso[$chave] ?? null])->values(),
            'medidas_sem_regra' => $emUso->diffKeys($regras->medidas)->filter(fn ($m, $chave) => $chave !== '')->values(),
            'destinatarios_padrao' => $regras->politica->emails ? null : $avisos->destinatarios(CompanyContext::current()),
            'pode_editar' => PneuAlertaController::podeEditar($request->user()),
        ]);
    }

    public function update(Request $request, AvaliadorPneus $avaliador): RedirectResponse
    {
        $legal = config('frota_pneus.sulco.minimo_legal');
        $dados = $request->validate([
            'sulco_minimo'    => ['required', 'numeric', "min:{$legal}", 'max:50'],
            'sulco_alerta'    => ['required', 'numeric', 'gte:sulco_minimo', 'max:50'],
            'inspecao_dias'   => ['required', 'integer', 'min:1', 'max:365'],
            'dot_anos'        => ['required', 'integer', 'min:1', 'max:20'],
            'dot_aviso_meses' => ['required', 'integer', 'min:0', 'max:24'],
            'vidas_max'       => ['nullable', 'integer', 'min:0', 'max:20'],
            'emails'          => ['nullable', 'array', 'max:20'],
            'emails.*'        => ['email', 'max:191'],
        ], [
            'sulco_minimo.min' => 'O mínimo não pode ficar abaixo do limite legal de '.number_format($legal, 1, ',', '').' mm.',
            'sulco_alerta.gte' => 'O alerta precisa ser igual ou maior que o mínimo.',
            'emails.*.email'   => 'Há um endereço de e-mail inválido na lista.',
        ]);
        PneuPolitica::updateOrCreate(['company_id' => CompanyContext::id()], [
            'emails' => array_values(array_unique($dados['emails'] ?? [])), 'user_edit' => $request->user()->email,
        ] + $dados);
        $avaliador->depoisDe(CompanyContext::id(), null);

        return back()->with('success', 'Regras salvas e pneus reavaliados.');
    }

    public function salvarMedida(Request $request, AvaliadorPneus $avaliador): RedirectResponse
    {
        $psi = ['nullable', 'integer', 'min:1', 'max:300'];
        $dados = $request->validate([
            'medida'                => ['required', 'string', 'max:40'],
            'estoque_minimo'        => ['nullable', 'integer', 'min:0', 'max:10000'],
            'vidas_max'             => ['nullable', 'integer', 'min:0', 'max:20'],
            'pressao_min'           => $psi,
            'pressao_max'           => [...$psi, ...($request->filled('pressao_min') ? ['gte:pressao_min'] : [])],
            'pressao_dianteiro_min' => $psi,
            'pressao_dianteiro_max' => [...$psi, ...($request->filled('pressao_dianteiro_min') ? ['gte:pressao_dianteiro_min'] : [])],
        ], ['gte' => 'O máximo precisa ser igual ou maior que o mínimo.']);

        PneuRegraMedida::updateOrCreate(
            ['company_id' => CompanyContext::id(), 'medida_chave' => RegrasPneus::chave($dados['medida'])],
            ['user_edit' => $request->user()->email] + $dados,
        );
        $avaliador->depoisDe(CompanyContext::id(), null);

        return back()->with('success', "Regra da medida {$dados['medida']} salva.");
    }

    public function excluirMedida(int $regra, AvaliadorPneus $avaliador): RedirectResponse
    {
        PneuRegraMedida::findOrFail($regra)->delete();
        $avaliador->depoisDe(CompanyContext::id(), null);

        return back()->with('success', 'Regra da medida removida.');
    }
}
