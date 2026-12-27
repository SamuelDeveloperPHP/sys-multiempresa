<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuAlertaEnvio;
use App\Models\Frota\Veiculo;
use App\Models\User;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\AvisosPneus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Central de alertas de pneus da empresa ou da filial selecionada. Avaliar e enviar e-mail valem sempre para a empresa inteira. */
class PneuAlertaController extends Controller
{
    public function index(Request $request, AvisosPneus $avisos): Response
    {
        $filtros = $request->validate([
            'situacao'   => ['nullable', Rule::in(['pendentes', 'reconhecidos', 'resolvidos'])],
            'severidade' => ['nullable', Rule::in(PneuAlerta::SEVERIDADES)],
            'tipo'       => ['nullable', Rule::in(array_keys(PneuAlerta::TIPOS))],
            'veiculo'    => ['nullable', 'integer'],
        ]);
        $situacao = $filtros['situacao'] ?? 'pendentes';
        $porSituacao = fn ($q) => match ($situacao) {
            'resolvidos'   => $q->whereNotNull('resolvido_em'),
            'reconhecidos' => $q->whereNull('resolvido_em')->whereNotNull('reconhecido_em'),
            default        => $q->whereNull('resolvido_em')->whereNull('reconhecido_em'),
        };

        $base = fn () => $porSituacao(PneuAlerta::query()->when($filtros['veiculo'] ?? null, fn ($q, $v) => $q->where('veiculo_id', $v)));

        $alertas = $base()
            ->when($filtros['severidade'] ?? null, fn ($q, $s) => $q->where('severidade', $s))
            ->when($filtros['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
            ->with(['pneu:id,numero_fogo,medida', 'veiculo:id,prefixo', 'quemReconheceu:id,name'])
            ->when($situacao === 'resolvidos', fn ($q) => $q->orderByDesc('resolvido_em'))
            ->orderByRaw("CASE severidade WHEN 'critico' THEN 1 WHEN 'atencao' THEN 2 ELSE 3 END")
            ->orderBy('aberto_em')->orderBy('id')
            ->paginate(30)->withQueryString()
            ->through(fn (PneuAlerta $a) => [
                'id' => $a->id, 'tipo' => PneuAlerta::TIPOS[$a->tipo] ?? $a->tipo, 'severidade' => $a->severidade, 'mensagem' => $a->mensagem,
                'pneu_id' => $a->pneu_id, 'numero_fogo' => $a->pneu?->numero_fogo, 'medida' => $a->medida,
                'veiculo' => $a->veiculo?->prefixo, 'posicao' => $a->posicao,
                'aberto_em' => $a->aberto_em?->toIso8601String(), 'agravado_em' => $a->agravado_em?->toIso8601String(),
                'avisado_em' => $a->avisado_em?->toIso8601String(), 'resolvido_em' => $a->resolvido_em?->toIso8601String(),
                'reconhecido_em' => $a->reconhecido_em?->toIso8601String(), 'reconhecido_por' => $a->quemReconheceu?->name, 'reconhecido_obs' => $a->reconhecido_obs,
            ]);

        return Inertia::render('Admin/Frota/Pneus/Alertas', [
            'alertas' => $alertas,
            'filtros' => ['situacao' => $situacao] + $filtros,
            'veiculo' => isset($filtros['veiculo']) ? Veiculo::whereKey($filtros['veiculo'])->value('prefixo') : null,
            'tipos'   => PneuAlerta::TIPOS,
            'totais'  => [
                'severidade' => $base()->groupBy('severidade')->selectRaw('severidade, count(*) as total')->pluck('total', 'severidade'),
                'tipo'       => $base()->when($filtros['severidade'] ?? null, fn ($q, $s) => $q->where('severidade', $s))
                    ->groupBy('tipo')->selectRaw('tipo, count(*) as total')->pluck('total', 'tipo'),
            ],
            'envios' => PneuAlertaEnvio::query()->latest('id')->limit(10)->get()->map(fn (PneuAlertaEnvio $e) => [
                'id' => $e->id, 'motivo' => $e->motivo, 'situacao' => $e->situacao, 'destinatarios' => $e->destinatarios, 'total' => count($e->alertas),
                'tentativas' => $e->tentativas, 'erro' => $e->erro, 'em' => ($e->enviado_em ?? $e->ultima_tentativa_em ?? $e->created_at)?->toIso8601String(),
            ]),
            'destinatarios' => $avisos->destinatarios(CompanyContext::current()),
            'pode_editar' => self::podeEditar($request->user()),
        ]);
    }

    /** Quem só consulta não vê os botões; o servidor recusa de qualquer forma. */
    public static function podeEditar(User $usuario): bool
    {
        return $usuario->modulePermissions()->where('company_id', CompanyContext::id())->where('can_edit', true)
            ->whereHas('module', fn ($q) => $q->where('route_name', 'admin.frota.pneus.index'))->exists();
    }

    public function reconhecer(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'ids'        => ['required', 'array', 'min:1', 'max:200'],
            'ids.*'      => ['integer'],
            'observacao' => ['nullable', 'string', 'max:255'],
            'desfazer'   => ['nullable', 'boolean'],
        ]);
        $desfazer = $request->boolean('desfazer');
        $alertas = PneuAlerta::whereKey($dados['ids'])->whereNull('resolvido_em')
            ->when($desfazer, fn ($q) => $q->whereNotNull('reconhecido_em'), fn ($q) => $q->whereNull('reconhecido_em'))->get();
        // Um a um, para cada reconhecimento ficar na auditoria.
        $alertas->each->update($desfazer
            ? ['reconhecido_em' => null, 'reconhecido_por' => null, 'reconhecido_obs' => null]
            : ['reconhecido_em' => now(), 'reconhecido_por' => $request->user()->id, 'reconhecido_obs' => $dados['observacao'] ?? null]);

        if ($alertas->isEmpty()) {
            return back()->with('error', 'Estes alertas já mudaram. Confira a lista atualizada.');
        }

        return back()->with('success', $alertas->count().($alertas->count() === 1 ? ' alerta ' : ' alertas ').($desfazer
            ? 'de volta aos pendentes.' : ($alertas->count() === 1 ? 'reconhecido.' : 'reconhecidos.')));
    }

    public function avaliar(AvaliadorPneus $avaliador): RedirectResponse
    {
        $r = $avaliador->avaliar(CompanyContext::id());

        return back()->with('success', "Pneus da empresa avaliados: {$r['abertos']} alerta(s) novo(s) e {$r['resolvidos']} resolvido(s).");
    }

    public function testar(AvisosPneus $avisos): RedirectResponse
    {
        return $this->resultado($avisos->testar(CompanyContext::current()));
    }

    public function reenviar(int $envio, AvisosPneus $avisos): RedirectResponse
    {
        $resultado = $avisos->reenviar(PneuAlertaEnvio::findOrFail($envio));

        return $resultado ? $this->resultado($resultado) : back()->with('error', 'Este envio já foi tratado. Confira a lista atualizada.');
    }

    private function resultado(PneuAlertaEnvio $envio): RedirectResponse
    {
        return $envio->situacao === 'enviado'
            ? back()->with('success', 'E-mail enviado para '.implode(', ', $envio->destinatarios).'.')
            : back()->with('error', $envio->erro);
    }
}
