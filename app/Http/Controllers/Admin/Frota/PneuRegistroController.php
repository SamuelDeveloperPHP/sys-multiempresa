<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\PneuOperacao;
use App\Models\Frota\Veiculo;
use App\Support\OperationalContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quem alterou cada pneu, quando, de onde e o que mudou. Somente leitura.
 * Com uma filial ativa, a operação com mais de um pneu (troca) mostra só os da filial (FilialDoPneuScope).
 */
class PneuRegistroController extends Controller
{
    private const FUSO = 'America/Sao_Paulo';

    private const CAMPOS = [
        'obra_id' => 'Filial',
        'numero_fogo' => 'Nº de fogo', 'dot' => 'DOT', 'marca' => 'Marca', 'modelo' => 'Modelo', 'medida' => 'Medida', 'desenho' => 'Desenho', 'tipo' => 'Tipo',
        'vida_atual' => 'Vida', 'valor_compra' => 'Valor de compra', 'data_compra' => 'Data de compra', 'nota_fiscal' => 'Nota fiscal', 'fornecedor_id' => 'Fornecedor',
        'situacao' => 'Situação', 'sulco_novo_mm' => 'Sulco novo (mm)', 'deleted_at' => 'Removido', 'veiculo_id' => 'Veículo', 'posicao' => 'Posição', 'medicao' => 'Medição',
    ];

    private const DADOS = ['data' => 'Data', 'medicao' => 'Medição', 'valor' => 'Valor', 'sulco_mm' => 'Sulco (mm)', 'pressao_psi' => 'Pressão (psi)', 'destino' => 'Destino'];

    /** Nome de cada filial que pode aparecer na tela. */
    private Collection $filiais;

    public function index(Request $request): Response
    {
        $filtros = $request->validate([
            'pneu' => 'nullable|string|max:60', 'tipo' => ['nullable', Rule::in(array_keys(PneuOperacao::TIPOS))],
            'de'   => 'nullable|date_format:Y-m-d', 'ate' => 'nullable|date_format:Y-m-d|after_or_equal:de',
        ], ['ate.after_or_equal' => 'A data final precisa ser igual ou posterior à inicial.']);
        $dia = fn (string $d) => CarbonImmutable::parse($d, self::FUSO)->startOfDay()->utc();

        $pagina = PneuOperacao::query()->with(['usuario:id,name', 'veiculo:id,prefixo', 'itens.pneu:id,numero_fogo,deleted_at'])
            ->when($filtros['pneu'] ?? null, fn ($q, $n) => $q->whereHas('itens.pneu', fn ($p) => $p->where('numero_fogo', $n)))
            ->when($filtros['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
            ->when($filtros['de'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $dia($d)))
            ->when($filtros['ate'] ?? null, fn ($q, $d) => $q->where('created_at', '<', $dia($d)->addDay()))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $ids = $pagina->getCollection()->flatMap->itens->flatMap(fn ($i) => [$i->antes['veiculo_id'] ?? null, $i->depois['veiculo_id'] ?? null])->filter()->unique();
        $prefixos = $ids->isEmpty() ? collect() : Veiculo::withTrashed()->whereKey($ids)->pluck('prefixo', 'id');
        // Como nos veículos, a filial ativa não vê o nome das outras.
        $this->filiais = DB::table('obras')->where('company_id', CompanyContext::id())->when(OperationalContext::branch(), fn ($q, $f) => $q->where('id', $f))->pluck('nome_fantasia', 'id');
        $pagina->through(fn (PneuOperacao $o) => [
            'id'      => $o->id,
            'quando'  => $o->created_at->timezone(self::FUSO)->format('d/m/Y H:i'),
            'quem'    => $o->usuario?->name ?? $o->ator ?? 'Sistema',
            'origem'  => ['painel' => 'Painel', 'app' => 'Aplicativo', 'sistema' => 'Rotina do servidor'][$o->origem] ?? $o->origem,
            'acao'    => PneuOperacao::TIPOS[$o->tipo] ?? $o->tipo,
            'veiculo' => $o->veiculo?->prefixo,
            'motivo'  => $o->motivo,
            'dados'   => collect(self::DADOS)->filter(fn ($n, $c) => ($o->dados[$c] ?? null) !== null)
                ->map(fn ($n, $c) => ['nome' => $n, 'valor' => $this->valor($c, $o->dados[$c], $prefixos)])->values(),
            'pneus'   => $o->itens->map(fn ($i) => [
                'id' => $i->pneu?->deleted_at ? null : $i->pneu_id, 'numero' => $i->pneu?->numero_fogo ?? "#{$i->pneu_id}",
                'mudancas' => collect(self::CAMPOS)->filter(fn ($n, $c) => ($i->antes[$c] ?? null) !== ($i->depois[$c] ?? null))
                    ->map(fn ($n, $c) => ['campo' => $n, 'antes' => $this->valor($c, $i->antes[$c] ?? null, $prefixos), 'depois' => $this->valor($c, $i->depois[$c] ?? null, $prefixos)])->values(),
            ]),
        ]);

        return Inertia::render('Admin/Frota/Pneus/Registro', ['operacoes' => $pagina, 'filtros' => $filtros, 'tipos' => PneuOperacao::TIPOS]);
    }

    private function valor(string $campo, mixed $v, $prefixos): ?string
    {
        return match (true) {
            $campo === 'deleted_at' => $v ? 'Sim' : 'Não',
            $v === null || $v === '' => null,
            $campo === 'obra_id' => $this->filiais[$v] ?? (OperationalContext::branch() ? 'Outra filial' : "#{$v}"),
            $campo === 'veiculo_id' => $prefixos[$v] ?? (OperationalContext::branch() ? 'Veículo fora desta filial' : "#{$v}"),
            in_array($campo, ['data', 'data_compra'], true) => CarbonImmutable::parse($v)->format('d/m/Y'),
            $campo === 'vida_atual' => $v > 0 ? "{$v}ª vida" : 'Novo',
            in_array($campo, ['valor', 'valor_compra'], true) => 'R$ '.number_format((float) $v, 2, ',', '.'),
            $campo === 'medicao' && is_numeric($v) => number_format((float) $v, 0, ',', '.'),
            in_array($campo, ['sulco_mm', 'sulco_novo_mm'], true) => str_replace('.', ',', (string) (float) $v),
            in_array($campo, ['situacao', 'destino'], true) => ['estoque' => 'Estoque', 'montado' => 'Montado', 'recapadora' => 'Recapadora', 'conserto' => 'Conserto', 'sucata' => 'Sucata'][$v] ?? $v,
            default => (string) $v,
        };
    }
}
