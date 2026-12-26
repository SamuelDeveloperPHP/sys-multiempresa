<?php

namespace App\Services\Frota\Pneus;

use Carbon\CarbonImmutable;

/**
 * Data de fabricação pelo código DOT: os quatro últimos dígitos são semana e ano (2319 = semana 23 de 2019).
 * Aceita o código inteiro, só o final, ou "23/19" e "23/2019".
 */
class LeitorDot
{
    /** @return array{data: ?CarbonImmutable, motivo: ?string} motivo: 'ausente' ou o texto do problema */
    public static function ler(?string $dot, ?CarbonImmutable $hoje = null): array
    {
        $texto = strtoupper(trim((string) $dot));
        if ($texto === '') {
            return ['data' => null, 'motivo' => 'ausente'];
        }
        $hoje ??= CarbonImmutable::now('America/Sao_Paulo');

        if (! preg_match('~(?<!\d)(\d{2})\s*[/.-]\s*(?:20)?(\d{2})$~', $texto, $m)
            && ! preg_match('~(\d{2})(\d{2})$~', $texto, $m)) {
            return ['data' => null, 'motivo' => 'o código não termina com semana e ano'];
        }
        [$semana, $ano] = [(int) $m[1], 2000 + (int) $m[2]];
        // A semana 53 só existe em alguns anos; os fabricantes gravam mesmo assim.
        if ($semana < 1 || $semana > 53) {
            return ['data' => null, 'motivo' => "a semana {$m[1]} não existe"];
        }
        $data = CarbonImmutable::create($ano, 1, 1, 0, 0, 0, 'America/Sao_Paulo')->setISODate($ano, $semana);
        if ($data->greaterThan($hoje)) {
            return ['data' => null, 'motivo' => "a semana {$m[1]} de {$ano} ainda não chegou"];
        }

        return ['data' => $data, 'motivo' => null];
    }
}
