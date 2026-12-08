<?php

namespace Tests\Feature\Isolamento;

use App\Http\Middleware\EnsureCompanySelected;
use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Varredura de todas as rotas do painel e do app que carregam um registro pelo id.
 *
 * Para cada rota: cria os registros na empresa B, dá ao usuário da empresa A todas as
 * permissões daquela tela e tenta abrir, alterar ou excluir o registro da empresa B.
 * A resposta tem de ser 403 ou 404, e o registro da empresa B tem de continuar intacto.
 * Rotas novas entram na varredura sozinhas.
 */
class VarreduraEntreEmpresasTest extends IsolamentoTestCase
{
    /** Respostas aceitas: o registro não foi encontrado ou o acesso foi negado. */
    private const RESPOSTAS_SEGURAS = [403, 404];

    public function test_nenhuma_rota_abre_altera_ou_exclui_registro_de_outra_empresa(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();

        $rotas = $this->rotasQueCarregamRegistroDaEmpresa();
        $this->assertGreaterThan(100, count($rotas), 'A varredura deveria cobrir mais de 100 rotas; algo mudou na descoberta.');

        $falhas = [];
        $naoTestadas = [];
        $controle = [];
        $abriramNaPropriaEmpresa = 0;
        foreach ($rotas as [$rota, $models]) {
            $this->concederPermissao($usuarioA, $empresaA, $rota->getName(), self::TODAS_AS_HABILIDADES);

            $parametros = [];
            $registrosB = [];
            try {
                foreach ($rota->parameterNames() as $nome) {
                    if (isset($models[$nome])) {
                        $registro = $this->criarRegistro($models[$nome], $empresaB);
                        $registrosB[] = $registro;
                        $parametros[$nome] = $registro->getRouteKey();
                    } else {
                        $parametros[$nome] = '1';
                    }
                }
            } catch (\Throwable $e) {
                $naoTestadas[] = "[{$rota->getName()}] não deu para criar o registro: ".strtok($e->getMessage(), "\n");
                continue;
            }

            $metodo = collect($rota->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            $status = $this->comContexto($usuarioA, $empresaA)
                ->json($metodo, $this->urlDaRota($rota, $parametros))
                ->status();

            if (! in_array($status, self::RESPOSTAS_SEGURAS, true)) {
                $falhas[] = "{$metodo} /{$rota->uri()} [{$rota->getName()}] respondeu {$status}";
            }

            foreach ($registrosB as $registro) {
                if ($problema = $this->registroFoiMexido($registro)) {
                    $falhas[] = "{$metodo} /{$rota->uri()} [{$rota->getName()}] {$problema} da empresa B";
                }
            }

            // Prova contrária: com registros da própria empresa A a rota não pode ser barrada.
            // Se fosse, o 404 da empresa B não provaria nada.
            $parametrosA = [];
            foreach ($rota->parameterNames() as $nome) {
                $parametrosA[$nome] = isset($models[$nome])
                    ? $this->criarRegistro($models[$nome], $empresaA)->getRouteKey()
                    : '1';
            }
            $statusA = $this->comContexto($usuarioA, $empresaA)
                ->json($metodo, $this->urlDaRota($rota, $parametrosA))
                ->status();
            $controle[$statusA] = ($controle[$statusA] ?? 0) + 1;
            if (! in_array($statusA, self::RESPOSTAS_SEGURAS, true)) {
                $abriramNaPropriaEmpresa++;
            }
        }
        ksort($controle);

        // Hoje ~77% das rotas abrem com registro da própria empresa; o resto é barrado por
        // regra de autoria, perfil ou vínculo pai/filho. Se cair muito, a varredura perdeu o sentido.
        $this->assertGreaterThanOrEqual((int) floor(count($rotas) * 0.6), $abriramNaPropriaEmpresa,
            'Prova contrária falhou: rotas barradas até com registro da própria empresa. Respostas: '.json_encode($controle));

        $this->assertSame([], $falhas,
            'Rotas que abriram, alteraram ou excluíram dados de outra empresa ('.count($rotas)." rotas testadas):\n- "
            .implode("\n- ", $falhas));

        $this->assertSame([], $naoTestadas,
            "Rotas que a varredura não conseguiu testar (ajuste criarRegistro):\n- ".implode("\n- ", $naoTestadas));
    }

    /**
     * Rotas com middleware 'company' e nome, em que pelo menos um parâmetro é
     * um model que filtra por empresa (Tenantable).
     *
     * @return array<int, array{0: Route, 1: array<string, class-string<Model>>}>
     */
    private function rotasQueCarregamRegistroDaEmpresa(): array
    {
        $resultado = [];

        foreach (app('router')->getRoutes()->getRoutes() as $rota) {
            $middlewares = $rota->gatherMiddleware();
            if (! $rota->getName() || (! in_array('company', $middlewares, true) && ! in_array(EnsureCompanySelected::class, $middlewares, true))) {
                continue;
            }

            $models = $this->modelsDaEmpresaNosParametros($rota);
            if ($models !== []) {
                $resultado[] = [$rota, $models];
            }
        }

        return $resultado;
    }

    /** @return array<string, class-string<Model>> */
    private function modelsDaEmpresaNosParametros(Route $rota): array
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
            if ($tipo instanceof ReflectionNamedType
                && in_array($p->getName(), $rota->parameterNames(), true)
                && is_subclass_of($tipo->getName(), Model::class)
                && in_array(Tenantable::class, class_uses_recursive($tipo->getName()), true)) {
                $models[$p->getName()] = $tipo->getName();
            }
        }

        return $models;
    }

    /** Diz o que aconteceu com o registro da empresa B, ou null se continua igual. */
    private function registroFoiMexido(Model $registro): ?string
    {
        $atual = DB::table($registro->getTable())->where($registro->getKeyName(), $registro->getKey())->first();
        if (! $atual) {
            return 'apagou o registro '.class_basename($registro)." #{$registro->getKey()}";
        }

        $original = $registro->getRawOriginal();
        foreach ((array) $atual as $coluna => $valor) {
            if ($coluna === 'updated_at' || ! array_key_exists($coluna, $original)) {
                continue;
            }
            if ((string) $valor !== (string) $original[$coluna]) {
                return 'alterou '.class_basename($registro)." #{$registro->getKey()} (coluna {$coluna})";
            }
        }

        return null;
    }
}
