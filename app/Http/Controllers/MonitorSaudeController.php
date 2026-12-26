<?php

namespace App\Http\Controllers;

use App\Services\Saude\PainelSaude;
use Illuminate\Http\JsonResponse;

/**
 * Para um monitor de fora do servidor: 200 quando está tudo bem, 503 quando há problema crítico.
 * É o único aviso que ainda funciona com o cron parado. Diz só quais verificações falharam.
 */
class MonitorSaudeController extends Controller
{
    public function __invoke(string $token, PainelSaude $painel): JsonResponse
    {
        $segredo = (string) config('saude.token');
        abort_unless(strlen($segredo) >= 32 && hash_equals($segredo, $token), 404);

        $itens = $painel->verificar();
        $geral = PainelSaude::pior($itens);
        $criticos = array_values(array_column(array_filter($itens, fn ($i) => $i['situacao'] === PainelSaude::CRITICO), 'id'));

        return response()->json(['situacao' => $geral, 'criticos' => $criticos], $geral === PainelSaude::CRITICO ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
