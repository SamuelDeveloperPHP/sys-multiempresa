<?php

namespace Tests\Feature\Isolamento;

use App\Http\Middleware\EnsureCompanySelected;
use App\Models\Traits\Tenantable;
use App\Models\Traits\TenantableComPadrao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Mapa do isolamento entre empresas.
 *
 * Estes testes não abrem telas: conferem a ESTRUTURA do sistema. Toda tabela, model
 * e rota precisa estar separada por empresa ou estar numa lista revisada abaixo,
 * com o motivo. Quem criar algo novo sem pensar na empresa vê o teste falhar.
 */
class MapaDeIsolamentoTest extends IsolamentoTestCase
{
    /** Tabelas que não têm company_id, uma a uma, com o motivo. */
    private const TABELAS_SEM_EMPRESA = [
        // Sistema (Laravel)
        'cache' => 'sistema',
        'cache_locks' => 'sistema',
        'failed_jobs' => 'sistema',
        'job_batches' => 'sistema',
        'jobs' => 'sistema',
        'migrations' => 'sistema',
        'password_reset_tokens' => 'sistema',
        'sessions' => 'sistema',

        // Cadastro central
        'companies' => 'é a própria empresa',
        'users' => 'o usuário pode estar em várias empresas; o vínculo fica em company_user',
        'modules' => 'lista de módulos do sistema; a permissão por empresa fica em module_permissions',
        'webauthn_credentials' => 'chave de acesso do próprio usuário',
        'obra_user' => 'vínculo usuário-filial; a filial (obras) tem company_id',

        // Catálogos globais por decisão
        'combustiveis' => 'tabela de combustíveis e fatores de emissão, igual para todos',
        'estoque_importacoes' => 'importações do catálogo global de produtos',
        'estoque_leroy_categorias_primarias' => 'catálogo Leroy Merlin, global',
        'estoque_leroy_categorias_principais' => 'catálogo Leroy Merlin, global',
        'estoque_leroy_categorias_secundarias' => 'catálogo Leroy Merlin, global',
        'estoque_leroy_produtos' => 'catálogo Leroy Merlin, global',
        'estoque_leroy_sync_runs' => 'catálogo Leroy Merlin, global',
        'estoque_produto_variacoes' => 'variações do produto do catálogo global',
        'estoque_produto_variantes' => 'variantes do produto do catálogo global',
        'tcpo_categorias' => 'tabela TCPO de referência, global',
        'tcpo_composicao_itens' => 'tabela TCPO de referência, global',
        'tcpo_composicoes' => 'tabela TCPO de referência, global',
        'tcpo_importacoes' => 'tabela TCPO de referência, global',
        'tcpo_insumos' => 'tabela TCPO de referência, global',
        'categories' => 'blog público do site',
        'tags' => 'blog público do site',
        'posts' => 'blog público do site',
        'post_images' => 'blog público do site',
        'post_tag' => 'blog público do site',

        // Filhas: a empresa vem do registro pai, que tem company_id
        'anexos_funcionarios' => 'filha de funcionarios; filtrada pela empresa do pai (config/operational_context.php)',
        'anexos_funcionarios_historico' => 'filha de funcionarios; filtrada pela empresa do pai (config/operational_context.php)',
        'funcionarios_docs' => 'filha de obras (id_obra)',
        'funcionarios_qualificacoes' => 'filha de funcionarios',
        'funcionarios_funcao_qualificacoes' => 'filha de funcoes',
        'estoque_inventario_itens' => 'filha de estoque_inventarios; filtrada pela empresa do pai (config/operational_context.php)',
        'estoque_requisicao_itens' => 'filha de estoque_requisicoes; filtrada pela empresa do pai (config/operational_context.php)',
        'jarvis_messages' => 'filha de jarvis_conversations',
    ];

    /** Models de tabela com company_id que NÃO filtram por empresa de propósito. */
    private const MODELS_GLOBAIS_POR_DECISAO = [
        \App\Models\Company::class => 'é a própria empresa',
        \App\Models\User::class => 'o usuário pode estar em várias empresas',
        \App\Models\Estoque\Produto::class => 'catálogo global de produtos (o saldo é por empresa)',
        \App\Models\Estoque\Categoria::class => 'catálogo global de categorias',
    ];

    /** Brechas conhecidas: models com company_id que ainda não filtram. */
    private const MODELS_PENDENTES = [
        \App\Models\Frota\TipoVeiculo::class => 'tem company_id mas não filtra: decidir se é global ou por empresa',
    ];

    /** Prefixos de endereço que só existem dentro de uma empresa. */
    private const PREFIXOS_COM_EMPRESA = ['admin/', 'mobile/', 'api/mobile/', 'evidencias-frota/'];

    /** Rotas fora do contexto de empresa que recebem parâmetro, revisadas uma a uma. */
    private const ROTAS_PUBLICAS_COM_PARAMETRO = [
        'blog.show' => 'blog público',
        'ficha-epi.verificar' => 'verificação da ficha de EPI por código não sequencial',
        'password.reset' => 'recuperação de senha por token',
        'verification.verify' => 'link assinado de verificação de e-mail',
        'storage.local' => 'arquivo do disco local por URL assinada temporária',
        'storage.local.upload' => 'envio ao disco local por URL assinada temporária',
        'stancl.tenancy.asset' => 'arquivos estáticos do pacote de tenancy',
        '_inertia/devtools/entries/{id}' => 'ferramenta de desenvolvimento do Inertia',
    ];

    /** Rotas públicas com brecha conhecida. */
    private const ROTAS_PUBLICAS_PENDENTES = [
        'admin.env.deletebackup' => 'editor do .env (brotzka/laravel-dotenv-editor) registrado sem login; hoje só falha porque o middleware "admin" não existe',
        'admin.env.download' => 'editor do .env (brotzka/laravel-dotenv-editor) registrado sem login; hoje só falha porque o middleware "admin" não existe',
        'admin.env.getdetails' => 'editor do .env (brotzka/laravel-dotenv-editor) registrado sem login; hoje só falha porque o middleware "admin" não existe',
        'admin.env.restore' => 'editor do .env (brotzka/laravel-dotenv-editor) registrado sem login; hoje só falha porque o middleware "admin" não existe',
    ];

    /**
     * Models sem filtro por empresa que aparecem como parâmetro de rota dentro da empresa.
     * Cada um tem o motivo; os de risco têm teste de acesso em PontosSensiveisEntreEmpresasTest.
     */
    private const PARAMETROS_SEM_FILTRO_REVISADOS = [
        \App\Models\Company::class => 'gestão de empresas, restrita ao Master',
        \App\Models\User::class => 'gestão de usuários: o controller confere o vínculo (UserManagementTest)',
        \App\Models\Module::class => 'cadastro de módulos do sistema',
        \App\Models\Post::class => 'blog público',
        \App\Models\PostImage::class => 'blog público',
        \App\Models\Tag::class => 'blog público',
        \App\Models\Category::class => 'blog público',
        \App\Models\Estoque\Produto::class => 'catálogo global',
        \App\Models\Estoque\Categoria::class => 'catálogo global',
        \App\Models\Frota\Combustivel::class => 'tabela global de combustíveis',
        \App\Models\Tcpo\TcpoComposicao::class => 'tabela TCPO global',
        \App\Models\AnexoFuncionario::class => 'filtrada pela empresa do pai (config/operational_context.php); teste em PontosSensiveisEntreEmpresasTest',
        \App\Models\Estoque\InventarioItem::class => 'filtrada pela empresa do pai (config/operational_context.php); teste em PontosSensiveisEntreEmpresasTest',
    ];

    public function test_toda_tabela_tem_company_id_ou_foi_revisada(): void
    {
        // Sem o prefixo do banco ("main." no sqlite, "frota_qa." no MySQL).
        $tabelas = collect(Schema::getTableListing(schemaQualified: false))
            ->reject(fn (string $t) => Str::startsWith($t, 'sqlite_'));

        $semEmpresa = $tabelas->reject(fn (string $t) => Schema::hasColumn($t, 'company_id'));

        $naoRevisadas = $semEmpresa->reject(fn (string $t) => array_key_exists($t, self::TABELAS_SEM_EMPRESA))->values()->all();
        $this->assertSame([], $naoRevisadas,
            "Tabelas sem company_id que ninguém revisou. Adicione company_id ou explique em TABELAS_SEM_EMPRESA:\n- "
            .implode("\n- ", $naoRevisadas));

        $listaDesatualizada = collect(array_keys(self::TABELAS_SEM_EMPRESA))
            ->reject(fn (string $t) => $semEmpresa->contains($t))->values()->all();
        $this->assertSame([], $listaDesatualizada,
            "Estas tabelas não existem mais ou já ganharam company_id. Tire de TABELAS_SEM_EMPRESA:\n- "
            .implode("\n- ", $listaDesatualizada));
    }

    public function test_todo_model_de_tabela_com_empresa_filtra_pela_empresa(): void
    {
        $semFiltro = $this->models()
            ->filter(fn (string $classe) => Schema::hasColumn((new $classe)->getTable(), 'company_id'))
            ->reject(fn (string $classe) => $this->filtraPorEmpresa($classe));

        $naoRevisados = $semFiltro
            ->reject(fn (string $c) => isset(self::MODELS_GLOBAIS_POR_DECISAO[$c]) || isset(self::MODELS_PENDENTES[$c]))
            ->values()->all();
        $this->assertSame([], $naoRevisados,
            "Models com company_id na tabela que não filtram por empresa (Tenantable, TenantableComPadrao ou config/operational_context.php):\n- "
            .implode("\n- ", $naoRevisados));

        $this->pendente('models com company_id sem filtro por empresa', function () use ($semFiltro) {
            $pendentes = $semFiltro->filter(fn (string $c) => isset(self::MODELS_PENDENTES[$c]))
                ->map(fn (string $c) => "{$c}: ".self::MODELS_PENDENTES[$c])->values()->all();
            $this->assertSame([], $pendentes, "- ".implode("\n- ", $pendentes));
        });
    }

    public function test_todo_model_que_filtra_tem_company_id_na_tabela(): void
    {
        $semColuna = $this->models()
            ->filter(fn (string $classe) => $this->usaTraitDeEmpresa($classe))
            ->reject(fn (string $classe) => Schema::hasColumn((new $classe)->getTable(), 'company_id'))
            ->values()->all();

        $this->assertSame([], $semColuna,
            "Models com Tenantable ou TenantableComPadrao cuja tabela não tem company_id (a consulta quebra):\n- ".implode("\n- ", $semColuna));
    }

    public function test_telas_do_painel_e_do_app_exigem_empresa_selecionada(): void
    {
        $semEmpresa = $this->rotas()
            ->filter(fn (Route $r) => Str::startsWith($r->uri(), self::PREFIXOS_COM_EMPRESA))
            ->reject(fn (Route $r) => $this->exigeEmpresa($r));

        $naoRevisadas = $semEmpresa
            ->reject(fn (Route $r) => Str::startsWith($r->uri(), 'admin/env'))
            ->map(fn (Route $r) => $this->descrever($r))->values()->all();
        $this->assertSame([], $naoRevisadas,
            "Rotas do painel ou do app que não passam pelo middleware 'company':\n- ".implode("\n- ", $naoRevisadas));

        $this->pendente('rotas do editor do .env registradas sem login e sem empresa (hoje só falham porque o middleware "admin" não existe)', function () use ($semEmpresa) {
            $env = $semEmpresa->filter(fn (Route $r) => Str::startsWith($r->uri(), 'admin/env'))
                ->map(fn (Route $r) => $this->descrever($r))->values()->all();
            $this->assertSame([], $env, "Remova o pacote brotzka/laravel-dotenv-editor ou proteja as rotas:\n- ".implode("\n- ", $env));
        });
    }

    public function test_rotas_publicas_com_parametro_foram_revisadas(): void
    {
        $publicas = $this->rotas()
            ->reject(fn (Route $r) => $this->exigeEmpresa($r))
            ->filter(fn (Route $r) => $r->parameterNames() !== []);

        $naoRevisadas = $publicas
            ->reject(fn (Route $r) => isset(self::ROTAS_PUBLICAS_COM_PARAMETRO[$this->chave($r)])
                || isset(self::ROTAS_PUBLICAS_PENDENTES[$this->chave($r)]))
            ->map(fn (Route $r) => $this->descrever($r))->values()->all();
        $this->assertSame([], $naoRevisadas,
            "Rotas sem empresa que recebem parâmetro e ninguém revisou:\n- ".implode("\n- ", $naoRevisadas));

        $this->pendente('rotas públicas que expõem dados', function () use ($publicas) {
            $abertas = $publicas->filter(fn (Route $r) => isset(self::ROTAS_PUBLICAS_PENDENTES[$this->chave($r)]))
                ->map(fn (Route $r) => $this->descrever($r).': '.self::ROTAS_PUBLICAS_PENDENTES[$this->chave($r)])
                ->values()->all();
            $this->assertSame([], $abertas, "- ".implode("\n- ", $abertas));
        });
    }

    public function test_parametros_de_rota_sem_filtro_foram_revisados(): void
    {
        $naoRevisados = [];

        foreach ($this->rotas()->filter(fn (Route $r) => $this->exigeEmpresa($r)) as $rota) {
            foreach ($this->modelsDosParametros($rota) as $parametro => $classe) {
                if (! $this->filtraPorEmpresa($classe) && ! isset(self::PARAMETROS_SEM_FILTRO_REVISADOS[$classe])) {
                    $naoRevisados[] = $this->descrever($rota)." {{$parametro}}: {$classe}";
                }
            }
        }

        $this->assertSame([], $naoRevisados,
            "Rotas que carregam pelo id um model que não filtra por empresa:\n- ".implode("\n- ", $naoRevisados));
    }

    // ---------------------------------------------------------------------

    /** @return \Illuminate\Support\Collection<int, class-string<Model>> */
    private function models()
    {
        return collect(\Illuminate\Support\Facades\File::allFiles(app_path('Models')))
            ->map(fn ($arquivo) => 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], $arquivo->getRelativePathname()))
            ->filter(fn (string $c) => class_exists($c) && is_subclass_of($c, Model::class) && ! (new ReflectionClass($c))->isAbstract())
            ->values();
    }

    /** Usa um dos traits que filtram pela empresa atual. */
    private function usaTraitDeEmpresa(string $classe): bool
    {
        $traits = class_uses_recursive($classe);

        return in_array(Tenantable::class, $traits, true) || in_array(TenantableComPadrao::class, $traits, true);
    }

    /**
     * Filtra pela empresa por um dos traits ou pela regra de contexto operacional
     * (config/operational_context.php com 'company' => true), aplicada nas telas pelo OperationalScope.
     */
    private function filtraPorEmpresa(string $classe): bool
    {
        return $this->usaTraitDeEmpresa($classe)
            || config('operational_context.'.(new $classe)->getTable().'.company') === true;
    }

    /** @return \Illuminate\Support\Collection<int, Route> */
    private function rotas()
    {
        return collect(app('router')->getRoutes()->getRoutes());
    }

    private function exigeEmpresa(Route $rota): bool
    {
        $middlewares = $rota->gatherMiddleware();

        return in_array('company', $middlewares, true) || in_array(EnsureCompanySelected::class, $middlewares, true);
    }

    /** @return array<string, class-string<Model>> parâmetro => model carregado pelo Laravel */
    private function modelsDosParametros(Route $rota): array
    {
        $acao = $rota->getAction('uses');
        if (! is_string($acao) || ! str_contains($acao, '@')) {
            return [];
        }
        [$controller, $metodo] = explode('@', $acao);
        if (! method_exists($controller, $metodo)) {
            return [];
        }

        $models = [];
        foreach ((new ReflectionMethod($controller, $metodo))->getParameters() as $p) {
            $tipo = $p->getType();
            if ($tipo instanceof ReflectionNamedType && in_array($p->getName(), $rota->parameterNames(), true)
                && is_subclass_of($tipo->getName(), Model::class)) {
                $models[$p->getName()] = $tipo->getName();
            }
        }

        return $models;
    }

    private function chave(Route $rota): string
    {
        return $rota->getName() ?: $rota->uri();
    }

    private function descrever(Route $rota): string
    {
        $metodos = implode('|', array_diff($rota->methods(), ['HEAD']));

        return "{$metodos} /{$rota->uri()}".($rota->getName() ? " [{$rota->getName()}]" : '');
    }
}
