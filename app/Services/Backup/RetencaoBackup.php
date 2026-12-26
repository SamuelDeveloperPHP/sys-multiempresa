<?php

namespace App\Services\Backup;

use Illuminate\Support\Carbon;

/** Decide quais cópias ficam: todas as das últimas 48 horas e a última de cada dia, semana e mês. */
class RetencaoBackup
{
    /**
     * Conta períodos que têm cópia, e não dias do calendário: se o backup parar,
     * as cópias antigas não vão sendo apagadas.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function manter(array $ids, int $dias, int $semanas, int $meses): array
    {
        rsort($ids);
        // A mais nova fica sempre. As recentes também: quem copia antes de atualizar o sistema
        // e copia de novo depois não pode perder a de antes.
        $recente = Carbon::now()->subHours(48)->format('Y-m-d_His');
        $manter = array_values(array_filter($ids, fn ($id, $i) => $i === 0 || $id >= $recente, ARRAY_FILTER_USE_BOTH));
        foreach (['Y-m-d' => $dias, 'o-W' => $semanas, 'Y-m' => $meses] as $formato => $quantos) {
            $periodos = [];
            foreach ($ids as $id) {
                $periodo = Carbon::createFromFormat('Y-m-d_His', $id)->format($formato);
                $periodos[$periodo] ??= $id;
            }
            array_push($manter, ...array_slice(array_values($periodos), 0, max(0, $quantos)));
        }

        return array_values(array_unique($manter));
    }
}
