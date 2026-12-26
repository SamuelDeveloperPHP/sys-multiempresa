<?php

namespace Tests\Unit\Backup;

use App\Services\Backup\RetencaoBackup;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class RetencaoBackupTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_copias_das_ultimas_48_horas_ficam_todas(): void
    {
        Carbon::setTestNow('2026-12-26 20:00:00');
        $ids = ['2026-12-26_190000', '2026-12-26_180000', '2026-12-24_200000', '2026-12-24_195959'];

        $this->assertSame(array_slice($ids, 0, 3), RetencaoBackup::manter($ids, 1, 0, 0));
    }

    public function test_guarda_a_ultima_de_cada_dia_semana_e_mes(): void
    {
        Carbon::setTestNow('2027-01-10 12:00:00');
        $ids = [];
        for ($dia = Carbon::parse('2026-01-01 02:30:00'); $dia->lte('2026-12-26 23:59:59'); $dia->addDay()) {
            $ids[] = $dia->format('Y-m-d_His');
        }
        $ids[] = '2026-12-25_180000'; // segunda cópia do mesmo dia
        $manter = RetencaoBackup::manter($ids, 7, 4, 6);

        $this->assertSame('2026-12-26_023000', $manter[0]);
        $this->assertContains('2026-12-25_180000', $manter);
        $this->assertNotContains('2026-12-25_023000', $manter);
        $this->assertContains('2026-12-20_023000', $manter);  // 7º dia, e domingo da semana anterior
        $this->assertNotContains('2026-12-19_023000', $manter);
        $this->assertContains('2026-12-06_023000', $manter);  // 4ª semana
        $this->assertContains('2026-07-31_023000', $manter);  // 6º mês
        $this->assertNotContains('2026-06-30_023000', $manter);
    }

    public function test_copias_antigas_ficam_quando_o_backup_para(): void
    {
        $ids = ['2025-01-01_023000', '2025-01-02_023000', '2025-01-03_023000'];

        $this->assertEqualsCanonicalizing($ids, RetencaoBackup::manter($ids, 7, 4, 6));
        $this->assertSame(['2025-01-03_023000'], RetencaoBackup::manter($ids, 0, 0, 0));
        $this->assertSame([], RetencaoBackup::manter([], 7, 4, 6));
    }
}
