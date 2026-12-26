<?php

namespace App\Services\Frota\Pneus;

use App\Models\Frota\PneuPolitica;
use App\Models\Frota\PneuRegraMedida;

/** Regras de uma empresa: o que ela definiu ou, na falta, o padrão de config/frota_pneus.php. */
final class RegrasPneus
{
    /** @param array<string, PneuRegraMedida> $medidas */
    private function __construct(public readonly PneuPolitica $politica, public readonly array $medidas) {}

    public static function daEmpresa(int $companyId): self
    {
        $politica = PneuPolitica::withoutGlobalScopes()->where('company_id', $companyId)->first()
            ?? new PneuPolitica(['company_id' => $companyId] + self::padrao());

        return new self($politica, PneuRegraMedida::withoutGlobalScopes()->where('company_id', $companyId)
            ->orderBy('medida')->get()->keyBy('medida_chave')->all());
    }

    public static function padrao(): array
    {
        return [
            'sulco_minimo' => (float) config('frota_pneus.sulco.minimo_legal'),
            'sulco_alerta' => (float) config('frota_pneus.sulco.alerta'),
            'emails' => [],
        ] + config('frota_pneus.regras');
    }

    /** "275/80 R22,5" e "275/80r22.5" são a mesma medida. */
    public static function chave(?string $medida): ?string
    {
        $chave = str_replace(',', '.', mb_strtoupper(preg_replace('/\s+/u', '', (string) $medida)));

        return $chave === '' ? null : mb_substr($chave, 0, 40);
    }

    public function medida(?string $medida): ?PneuRegraMedida
    {
        return $this->medidas[self::chave($medida) ?? ''] ?? null;
    }

    /** Recapagens permitidas; null = sem limite. */
    public function limiteVidas(?string $medida): ?int
    {
        return $this->medida($medida)?->vidas_max ?? $this->politica->vidas_max;
    }

    public function podeRecapar(?string $medida, int $vidaAtual): bool
    {
        $limite = $this->limiteVidas($medida);

        return $limite === null || $vidaAtual < $limite;
    }

    /** @return array{?int, ?int} mínimo e máximo em psi; o eixo dianteiro usa a faixa dele, quando houver */
    public function pressao(?string $medida, ?string $layout, ?string $posicao): array
    {
        $regra = $this->medida($medida);
        if (! $regra) {
            return [null, null];
        }
        $dianteiro = self::eixoDirecional($layout, $posicao);

        return [
            $dianteiro ? ($regra->pressao_dianteiro_min ?? $regra->pressao_min) : $regra->pressao_min,
            $dianteiro ? ($regra->pressao_dianteiro_max ?? $regra->pressao_max) : $regra->pressao_max,
        ];
    }

    private static function eixoDirecional(?string $layout, ?string $posicao): bool
    {
        // O primeiro eixo de uma carreta não é o eixo de direção.
        if (! $layout || ! $posicao || str_starts_with($layout, 'carreta')) {
            return false;
        }
        $ponto = collect(config("frota_pneus.layouts.{$layout}.posicoes", []))->firstWhere('codigo', $posicao);

        return ($ponto['eixo'] ?? null) === 1;
    }
}
