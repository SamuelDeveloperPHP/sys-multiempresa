<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Helpers\ObraContext;
use App\Http\Controllers\Controller;
use App\Services\Frota\Pneus\IndicadoresPneus;
use App\Support\OperationalContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Indicadores gerenciais de pneus. A tela e a planilha usam o mesmo cálculo e os mesmos filtros. */
class PneuIndicadorController extends Controller
{
    private const POR_PAGINA = 50;

    public function index(Request $request, IndicadoresPneus $indicadores): Response
    {
        $filtros = $this->filtros($request);
        $dados = $indicadores->calcular(CompanyContext::id(), $filtros, OperationalContext::branch());
        $linhas = $this->ordenar($dados['linhas'], $filtros);
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return Inertia::render('Admin/Frota/Pneus/Indicadores', [
            'linhas'  => (new LengthAwarePaginator($linhas->forPage($pagina, self::POR_PAGINA)->values(), $linhas->count(), self::POR_PAGINA, $pagina, ['path' => $request->url()]))->withQueryString(),
            'totais'  => $dados['totais'],
            'base'    => $dados['base'],
            'periodo' => $dados['periodo'],
            'filtros' => $filtros,
            'grupos'  => IndicadoresPneus::GRUPOS,
            'motivos' => IndicadoresPneus::MOTIVOS,
            'opcoes'  => $indicadores->opcoes(CompanyContext::id(), OperationalContext::branch()),
        ]);
    }

    public function exportar(Request $request, IndicadoresPneus $indicadores): StreamedResponse
    {
        $filtros = $this->filtros($request);
        $dados = $indicadores->calcular(CompanyContext::id(), $filtros, OperationalContext::branch());
        $linhas = $this->ordenar($dados['linhas'], $filtros);
        $porVida = $filtros['agrupar'] === 'vida';
        [$empresa, $filial] = [CompanyContext::current()->name, ObraContext::current()?->nome_fantasia];
        $n = fn ($v, int $casas) => $v === null ? '' : number_format($v, $casas, ',', '');

        return response()->streamDownload(function () use ($linhas, $dados, $filtros, $porVida, $n, $empresa, $filial) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // o Excel só reconhece os acentos com o BOM
            $linha = fn (array $celulas) => fputcsv($saida, array_map(self::semFormula(...), $celulas), ';', '"', '');
            $linha([IndicadoresPneus::GRUPOS[$filtros['agrupar']], 'Pneus', 'Custo (R$)', 'Rodado', 'Unidade', 'Custo por unidade (R$)', ...($porVida ? ['Vidas encerradas', 'Rendimento médio'] : [])]);
            foreach ($linhas as $l) {
                $linha([$l['nome'], $l['pneus'], $n($l['custo'], 2), $l['rodado'], $l['unidade'], $n($l['cpk'], 4), ...($porVida ? [$l['encerradas'], $l['rendimento']] : [])]);
            }
            foreach ($dados['totais'] as $t) {
                $linha(['Total', $t['pneus'], $n($t['custo'], 2), $t['rodado'], $t['unidade'], $n($t['cpk'], 4)]);
            }
            $linha([]);
            $linha(['Empresa', $empresa]);
            if ($filial) {
                $linha(['Filial', $filial]);
            }
            foreach (['marca' => 'Marca', 'medida' => 'Medida', 'situacao' => 'Situação'] as $campo => $nome) {
                $linha([$nome, ['sucata' => 'Sucateados', 'ativos' => 'Em uso ou estoque'][$filtros[$campo] ?? ''] ?? $filtros[$campo] ?? 'Todas']);
            }
            $linha(['Pneus na conta', $dados['base']['na_conta'], 'de', $dados['base']['total']]);
            foreach ($dados['base']['fora'] as $motivo => $total) {
                $linha(['Fora da conta: '.IndicadoresPneus::MOTIVOS[$motivo], $total]);
            }
            $p = $dados['periodo'];
            $linha([]);
            $linha(['Período', CarbonImmutable::parse($filtros['de'])->format('d/m/Y'), 'a', CarbonImmutable::parse($filtros['ate'])->format('d/m/Y')]);
            $linha(['Recapagens', $p['recapagens']['quantidade'], 'Total (R$)', $n($p['recapagens']['total'], 2), 'Média (R$)', $n($p['recapagens']['medio'], 2)]);
            $linha(['Consertos', $p['consertos']['quantidade'], 'Total (R$)', $n($p['consertos']['total'], 2), 'Média (R$)', $n($p['consertos']['medio'], 2)]);
            $linha(['Sucateados', $p['sucateados'], 'Em serviço', $p['em_servico'], 'Taxa (%)', $n($p['taxa_sucateamento'], 1)]);
            fclose($saida);
        }, "pneus-por-{$filtros['agrupar']}-".now('America/Sao_Paulo')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Texto digitado por alguém não pode virar fórmula quando a planilha abrir. */
    private static function semFormula(mixed $celula): mixed
    {
        return is_string($celula) && preg_match('/^[=+\-@\t\r]/', $celula) ? "'".$celula : $celula;
    }

    private function filtros(Request $request): array
    {
        $dados = $request->validate([
            'agrupar'  => ['nullable', Rule::in(array_keys(IndicadoresPneus::GRUPOS))],
            'marca'    => ['nullable', 'string', 'max:80'],
            'medida'   => ['nullable', 'string', 'max:40'],
            'situacao' => ['nullable', Rule::in(['ativos', 'sucata'])],
            'de'       => ['nullable', 'date_format:Y-m-d'],
            'ate'      => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'ordenar'  => ['nullable', Rule::in(['nome', 'pneus', 'custo', 'rodado', 'cpk', 'rendimento'])],
            'direcao'  => ['nullable', Rule::in(['asc', 'desc'])],
        ], ['ate.after_or_equal' => 'A data final precisa ser igual ou posterior à inicial.']);
        $hoje = CarbonImmutable::now('America/Sao_Paulo');
        $dados['ate'] ??= $hoje->toDateString();
        $dados['de'] ??= min(CarbonImmutable::parse($dados['ate'])->subYearNoOverflow()->addDay()->toDateString(), $dados['ate']);
        $dados['agrupar'] ??= 'marca';
        $dados['ordenar'] ??= $dados['agrupar'] === 'vida' ? 'nome' : 'cpk';
        $dados['direcao'] ??= $dados['ordenar'] === 'nome' ? 'asc' : 'desc';

        return $dados + ['marca' => null, 'medida' => null, 'situacao' => null];
    }

    /** Km e horas ficam em blocos separados: os valores não se comparam. */
    private function ordenar(Collection $linhas, array $f): Collection
    {
        $sinal = $f['direcao'] === 'desc' ? -1 : 1;
        $valor = fn ($l) => $f['ordenar'] === 'nome' ? ($f['agrupar'] === 'vida' ? $l['grupo'] : $l['nome']) : ($l[$f['ordenar']] ?? null);

        return $linhas->sort(function ($a, $b) use ($sinal, $valor) {
            [$x, $y] = [$valor($a), $valor($b)];
            $ordem = is_string($x) && is_string($y) ? strnatcasecmp($x, $y) : $x <=> $y;

            return strcmp($b['unidade'], $a['unidade']) ?: $ordem * $sinal ?: strnatcasecmp($a['nome'], $b['nome']) ?: $a['grupo'] <=> $b['grupo'];
        })->values();
    }
}
