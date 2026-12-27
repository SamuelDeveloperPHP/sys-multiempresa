<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuMontagemAtiva;
use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\RegrasPneus;
use App\Support\OperationalContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Painel operacional de pneus da empresa ou da filial selecionada. Cada total usa o mesmo
 * filtro da lista que ele abre, para os dois números sempre baterem.
 */
class PneuPainelController extends Controller
{
    private const LINHAS = 15;

    public function index(CalculadorCpkPneu $medicoes): Response
    {
        $empresa = CompanyContext::id();
        $pendentes = fn () => PneuAlerta::query()->whereNull('resolvido_em')->whereNull('reconhecido_em');

        $porTipo = [];
        foreach ($pendentes()->groupBy('tipo', 'severidade')->selectRaw('tipo, severidade, count(*) as total')->toBase()->get() as $l) {
            $porTipo[$l->tipo][$l->severidade] = (int) $l->total;
        }

        return Inertia::render('Admin/Frota/Pneus/Painel', [
            'estados' => Pneu::query()->groupBy('situacao')->selectRaw('situacao, count(*) as total')->toBase()->pluck('total', 'situacao'),
            'alertas' => collect(PneuAlerta::TIPOS)->map(fn ($nome, $tipo) => [
                'tipo' => $tipo, 'nome' => $nome, 'critico' => $porTipo[$tipo]['critico'] ?? 0,
                'atencao' => $porTipo[$tipo]['atencao'] ?? 0, 'informativo' => $porTipo[$tipo]['informativo'] ?? 0,
            ])->values(),
            'reconhecidos' => PneuAlerta::query()->whereNull('resolvido_em')->whereNotNull('reconhecido_em')->count(),
            'veiculos' => $this->veiculosComAlerta($pendentes()),
            'estoque' => $this->estoque($empresa),
            ...$this->montagens($medicoes),
        ]);
    }

    private function veiculosComAlerta($pendentes): array
    {
        $linhas = $pendentes->whereIn('veiculo_id', Veiculo::query()->select('id'))->whereIn('severidade', ['critico', 'atencao'])->groupBy('veiculo_id')
            ->selectRaw("veiculo_id, SUM(CASE WHEN severidade = 'critico' THEN 1 ELSE 0 END) as criticos, count(*) as total")
            ->orderByDesc('criticos')->orderByDesc('total')->orderBy('veiculo_id')->limit(self::LINHAS)->toBase()->get();
        $prefixos = Veiculo::whereKey($linhas->pluck('veiculo_id'))->pluck('prefixo', 'id');

        return $linhas->map(fn ($l) => [
            'id' => $l->veiculo_id, 'prefixo' => $prefixos[$l->veiculo_id], 'critico' => (int) $l->criticos, 'atencao' => (int) $l->total - (int) $l->criticos,
        ])->values()->all();
    }

    /** Estoque pronto para montar, por medida, contra o mínimo da regra. O mínimo é da empresa: não se compara com o saldo de uma filial. */
    private function estoque(int $empresa): array
    {
        $filial = OperationalContext::branch();
        $saldos = AvaliadorPneus::saldos($empresa, $filial);
        $linhas = array_map(fn ($s) => $s + ['minimo' => null], $saldos);
        foreach ($filial ? [] : RegrasPneus::daEmpresa($empresa)->medidas as $chave => $regra) {
            if ($regra->estoque_minimo > 0) {
                $linhas[$chave] = ['medida' => $regra->medida, 'saldo' => $saldos[$chave]['saldo'] ?? 0, 'minimo' => $regra->estoque_minimo];
            }
        }
        usort($linhas, fn ($a, $b) => [$a['saldo'] >= ($a['minimo'] ?? 0), $a['medida'] ?? '~'] <=> [$b['saldo'] >= ($b['minimo'] ?? 0), $b['medida'] ?? '~']);

        return $linhas;
    }

    /** Posições sem pneu (só de veículos que já usam o controle) e veículos com pneu e sem medição. */
    private function montagens(CalculadorCpkPneu $medicoes): array
    {
        $porVeiculo = PneuMontagemAtiva::query()->get(['veiculo_id', 'posicao'])->groupBy('veiculo_id');
        $veiculos = Veiculo::whereKey($porVeiculo->keys())->orderBy('prefixo')->get(['id', 'prefixo', 'config_pneus']);
        $atuais = $medicoes->medicoesAtuais($porVeiculo->keys());

        $vazias = $veiculos->map(fn ($v) => ['id' => $v->id, 'prefixo' => $v->prefixo, 'posicoes' => collect(config("frota_pneus.layouts.{$v->config_pneus}.posicoes", []))
            ->pluck('codigo')->diff($porVeiculo[$v->id]->pluck('posicao'))->values()->all()])->filter(fn ($v) => $v['posicoes'])->values();
        $semMedicao = $veiculos->filter(fn ($v) => ($atuais[$v->id][$atuais[$v->id]['unidade']] ?? null) === null)
            ->map(fn ($v) => ['id' => $v->id, 'prefixo' => $v->prefixo])->values();

        return [
            'posicoes_vazias' => ['total' => $vazias->sum(fn ($v) => count($v['posicoes'])), 'veiculos' => $vazias->take(self::LINHAS)->all(), 'mais' => max(0, $vazias->count() - self::LINHAS)],
            'sem_medicao' => ['total' => $semMedicao->count(), 'veiculos' => $semMedicao->take(self::LINHAS)->all(), 'mais' => max(0, $semMedicao->count() - self::LINHAS)],
        ];
    }
}
