<?php

namespace Tests\Unit;

use App\Services\Frota\Pneus\LeitorDot;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LeitorDotTest extends TestCase
{
    #[DataProvider('codigos')]
    public function test_le_a_data_ou_explica_o_problema(?string $dot, ?string $data, ?string $motivo): void
    {
        $lido = LeitorDot::ler($dot, CarbonImmutable::parse('2026-12-26', 'America/Sao_Paulo'));

        $this->assertSame($data, $lido['data']?->toDateString());
        $motivo === null ? $this->assertNull($lido['motivo']) : $this->assertStringContainsString($motivo, $lido['motivo']);
    }

    public static function codigos(): array
    {
        return [
            'só o final' => ['2319', '2019-06-03', null],
            'código inteiro' => ['DOT 4B9L XYZ 5120', '2020-12-14', null],
            'minúsculas e espaços' => [' dot lmlr 0125 ', '2024-12-30', null],
            'com barra' => ['23/19', '2019-06-03', null],
            'com barra e ano inteiro' => ['23/2020', '2020-06-01', null],
            'semana desta quinzena' => ['5226', '2026-12-21', null],
            'vazio' => ['  ', null, 'ausente'],
            'nulo' => [null, null, 'ausente'],
            'semana que não existe' => ['5419', null, 'semana 54'],
            'semana zero' => ['0019', null, 'semana 00'],
            'futuro' => ['1027', null, 'ainda não chegou'],
            'três dígitos, anterior a 2000' => ['DOT XX 239', null, 'não termina'],
            'sem número' => ['ILEGIVEL', null, 'não termina'],
        ];
    }
}
