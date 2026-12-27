<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\LeitorDot;
use App\Services\Frota\Pneus\RegrasPneus;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Catalogo de pneus (ativo individual por numero de fogo) + ficha com ledger,
 * inspecoes e CPK. Montagem/rodizio/desmontagem sao feitos na aba do veiculo
 * (VeiculoController); aqui ficam recapagem/conserto/sucateamento/inspecao.
 */
class PneuController extends Controller
{
    public function index(Request $request, CalculadorCpkPneu $cpk): InertiaResponse
    {
        $query = Pneu::query();
        if ($s = $request->input('situacao')) $query->where('situacao', $s);
        if ($m = $request->string('medida')->trim()->value()) {
            // A mesma medida pode estar cadastrada com grafias diferentes.
            $iguais = Pneu::query()->distinct()->pluck('medida')->filter(fn ($x) => RegrasPneus::chave($x) === RegrasPneus::chave($m));
            $query->whereIn('medida', $iguais->values());
        }
        if ($q = $request->string('q')->trim()->value()) {
            $query->where(fn ($w) => $w->where('numero_fogo', 'like', "%{$q}%")
                ->orWhere('marca', 'like', "%{$q}%")->orWhere('medida', 'like', "%{$q}%"));
        }

        $pagina = $query->with('montagemAtiva.veiculo:id,prefixo')->orderBy('numero_fogo')->paginate(20)->withQueryString();

        // Posicao atual + CPK por linha, sem consultas por pneu.
        $calculos = $cpk->emLote($pagina->getCollection());
        $pagina->getCollection()->transform(function (Pneu $p) use ($calculos) {
            $montagem = $p->montagemAtiva;
            $c = $calculos[$p->id];
            return [
                'id'            => $p->id,
                'numero_fogo'   => $p->numero_fogo,
                'marca'         => $p->marca,
                'medida'        => $p->medida,
                'desenho'       => $p->desenho,
                'vida_atual'    => $p->vida_atual,
                'situacao'      => $p->situacao,
                'veiculo'       => optional($montagem?->veiculo)->prefixo,
                'posicao'       => $montagem?->posicao,
                'rodado'        => $c['rodado'],
                'unidade'       => $c['unidade'],
                'cpk'           => $c['cpk'],
                'cpk_label'     => $c['cpk_label'],
                'custo_total'   => $c['custo_total'],
                'parcial'       => $c['parcial'],
            ];
        });

        $porSituacao = Pneu::query()->groupBy('situacao')->selectRaw('situacao, count(*) as total')->toBase()->pluck('total', 'situacao');

        return Inertia::render('Admin/Frota/Pneus/Index', [
            'pneus'   => $pagina,
            'filtros' => $request->only(['situacao', 'q', 'medida']),
            'resumo'  => [
                'total'     => (int) $porSituacao->sum(),
                'montados'  => (int) ($porSituacao['montado'] ?? 0),
                'estoque'   => (int) ($porSituacao['estoque'] ?? 0),
                'sucata'    => (int) ($porSituacao['sucata'] ?? 0),
                'alertas'   => PneuAlerta::whereNull('resolvido_em')->whereNull('reconhecido_em')->where('severidade', '!=', 'informativo')->count(),
            ],
        ]);
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Admin/Frota/Pneus/Form', ['pneu' => null]);
    }

    public function store(Request $request, PneuOperationService $operacoes): RedirectResponse
    {
        $operacoes->cadastrar(CompanyContext::id(), $this->validar($request), Auth::user()?->email);
        return redirect()->route('admin.frota.pneus.index')->with('success', 'Pneu cadastrado.');
    }

    public function show(Request $request, Pneu $pneu, CalculadorCpkPneu $cpk): InertiaResponse
    {
        $regras = RegrasPneus::daEmpresa($pneu->company_id);
        $limite = $regras->limiteVidas($pneu->medida);

        return Inertia::render('Admin/Frota/Pneus/Show', [
            'pneu'          => $pneu,
            'fabricacao'    => LeitorDot::ler($pneu->dot)['data']?->format('m/Y'),
            'vidas'         => ['limite' => $limite, 'pode_recapar' => $regras->podeRecapar($pneu->medida, $pneu->vida_atual)],
            'alertas'       => PneuAlerta::where('pneu_id', $pneu->id)->whereNull('resolvido_em')
                ->orderByRaw("CASE severidade WHEN 'critico' THEN 1 WHEN 'atencao' THEN 2 ELSE 3 END")->get(['id', 'tipo', 'severidade', 'mensagem', 'reconhecido_em']),
            'cpk'           => $cpk->calcular($pneu),
            'pode_editar'   => $request->user() !== null && PneuAlertaController::podeEditar($request->user()),
            'movimentacoes' => $pneu->movimentacoes()->with('veiculo:id,prefixo')
                ->orderByDesc('data')->orderByDesc('id')->get(),
            'inspecoes'     => $pneu->inspecoes()->with('veiculo:id,prefixo')
                ->orderByDesc('data')->orderByDesc('id')->get(),
        ]);
    }

    public function edit(Pneu $pneu): InertiaResponse
    {
        return Inertia::render('Admin/Frota/Pneus/Form', ['pneu' => $pneu]);
    }

    public function update(Request $request, Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $this->validar($request, $pneu);
        $versao = $request->validate(['versao' => 'nullable|string|max:40'])['versao'] ?? null;
        try {
            $operacoes->editar($pneu, $data, $versao, Auth::user()?->email);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return redirect()->route('admin.frota.pneus.index')->with('success', 'Pneu atualizado.');
    }

    public function destroy(Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        try {
            $operacoes->excluir($pneu, Auth::user()?->email);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return redirect()->route('admin.frota.pneus.index')->with('success', 'Pneu removido.');
    }

    /** Recapagem: registra custo, incrementa a vida e devolve o pneu ao estoque. */
    public function recapar(Request $request, Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $request->validate([
            'data'          => 'required|date',
            'valor'         => 'nullable|numeric|min:0',
            'fornecedor_id' => [
                'nullable',
                'integer',
                Rule::exists('fornecedores', 'id')->where(fn ($query) => $query->where('company_id', CompanyContext::id())),
            ],
            'observacao'    => 'nullable|string',
        ]);
        try {
            $novaVida = $operacoes->recapar($pneu, $data, Auth::user()?->email, self::chave($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', "Recapagem registrada (agora {$novaVida}ª vida).");
    }

    /** Conserto: registra custo; mantém a situação. */
    public function consertar(Request $request, Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $request->validate([
            'data'          => 'required|date',
            'valor'         => 'nullable|numeric|min:0',
            'fornecedor_id' => [
                'nullable',
                'integer',
                Rule::exists('fornecedores', 'id')->where(fn ($query) => $query->where('company_id', CompanyContext::id())),
            ],
            'observacao'    => 'nullable|string',
        ]);
        try {
            $operacoes->consertar($pneu, $data, Auth::user()?->email, self::chave($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Conserto registrado.');
    }

    /** Sucateamento: fim de vida da carcaça. */
    public function sucatear(Request $request, Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $request->validate([
            'data'       => 'required|date',
            'observacao' => 'nullable|string',
        ]);
        try {
            $operacoes->sucatear($pneu, $data, Auth::user()?->email, self::chave($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Pneu sucateado.');
    }

    /** Corrige a medição errada de uma montagem, desmontagem ou rodízio. */
    public function corrigirMedicao(Request $request, Pneu $pneu, int $movimentacao, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $request->validate([
            'medicao'      => 'required|integer|min:0|max:99999999',
            'medicao_tipo' => 'required|in:km,hr',
            'motivo'       => 'required|string|min:5|max:255',
        ]);
        try {
            $operacoes->corrigirMedicao($pneu, $movimentacao, (int) $data['medicao'], $data['medicao_tipo'], $data['motivo'], Auth::user()?->email, self::chave($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Medição corrigida. O CPK já foi recalculado.');
    }

    /** Inspeção: mede sulco/pressão. */
    public function inspecionar(Request $request, Pneu $pneu, PneuOperationService $operacoes): RedirectResponse
    {
        $data = $request->validate([
            'data'        => 'required|date',
            'sulco_mm'    => 'nullable|numeric|min:0|max:100',
            'pressao_psi' => 'nullable|numeric|min:0|max:300',
            'medicao'     => 'nullable|integer|min:0',
            'observacao'  => 'nullable|string',
        ]);
        try {
            $operacoes->inspecionar($pneu, $data, Auth::user()?->email, self::chave($request));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }
        return back()->with('success', 'Inspeção registrada.');
    }

    /** Gerada pela tela a cada formulário aberto: o reenvio da mesma solicitação não registra de novo. */
    public static function chave(Request $request): ?string
    {
        return $request->validate(['chave' => 'nullable|uuid'])['chave'] ?? null;
    }

    protected function validar(Request $request, ?Pneu $pneu = null): array
    {
        return $request->validate([
            'numero_fogo'   => [
                'required',
                'string',
                'max:60',
                Rule::unique('pneus', 'numero_fogo')
                    ->where(fn ($query) => $query->where('company_id', CompanyContext::id()))
                    ->ignore($pneu?->id),
            ],
            'dot'           => 'nullable|string|max:20',
            'marca'         => 'nullable|string|max:80',
            'modelo'        => 'nullable|string|max:80',
            'medida'        => 'nullable|string|max:40',
            'desenho'       => 'nullable|string|max:40',
            'tipo'          => 'nullable|string|max:20',
            'vida_atual'    => 'nullable|integer|min:0|max:20',
            'valor_compra'  => 'nullable|numeric|min:0',
            'data_compra'   => 'nullable|date',
            'nota_fiscal'   => 'nullable|string|max:60',
            'fornecedor_id' => [
                'nullable',
                'integer',
                Rule::exists('fornecedores', 'id')->where(fn ($query) => $query->where('company_id', CompanyContext::id())),
            ],
            'sulco_novo_mm' => 'nullable|numeric|min:0|max:100',
        ]);
    }
}
