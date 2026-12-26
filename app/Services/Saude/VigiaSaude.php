<?php

namespace App\Services\Saude;

use App\Support\AvisoOperacao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Guarda desde quando cada verificação está como está e avisa por e-mail o que é crítico. */
class VigiaSaude
{
    /** O backup tem os próprios avisos (AvisoBackup); repetir aqui daria dois e-mails do mesmo problema. */
    private const SEM_EMAIL = ['backup'];

    public function __construct(private readonly PainelSaude $painel, private readonly AvisoOperacao $aviso)
    {
    }

    /** @return list<array{id: string, titulo: string, situacao: string, resumo: string, detalhes: list<string>, acao: ?string}> */
    public function vigiar(bool $avisar = true): array
    {
        $agora = Carbon::now();
        $itens = $this->painel->verificar();
        $anteriores = DB::table('sistema_saude')->get()->keyBy('verificacao');
        $novos = $resolvidos = [];

        foreach ($itens as $item) {
            $antes = $anteriores->get($item['id']);
            $mudou = ! $antes || $antes->situacao !== $item['situacao'];
            $desde = $mudou ? $agora : Carbon::parse($antes->desde);
            DB::table('sistema_saude')->updateOrInsert(['verificacao' => $item['id']], ['situacao' => $item['situacao'], 'desde' => $desde]);

            if (in_array($item['id'], self::SEM_EMAIL, true)) {
                continue;
            }
            $avisadoEm = $antes?->avisado_em ? Carbon::parse($antes->avisado_em) : null;
            if ($item['situacao'] === PainelSaude::CRITICO) {
                $confirmado = $desde->lte($agora->copy()->subMinutes((int) config('saude.confirmar_min')));
                $repetir = ! $avisadoEm || $avisadoEm->lte($agora->copy()->subHours((int) config('saude.lembrete_horas')));
                if ($confirmado && $repetir) {
                    $novos[$item['id']] = $item;
                }
            } elseif ($avisadoEm) {
                $resolvidos[$item['id']] = $item;
            }
        }

        if ($avisar) {
            $this->enviar('Problema crítico no sistema', $novos, $agora, 'critical');
            $this->enviar('Problema resolvido no sistema', $resolvidos, null, 'notice');
        }

        return $itens;
    }

    /** @param array<string, array> $itens */
    private function enviar(string $titulo, array $itens, ?Carbon $avisadoEm, string $nivel): void
    {
        if (! $itens) {
            return;
        }
        $linhas = [];
        foreach ($itens as $item) {
            $linhas[] = "{$item['titulo']}: {$item['resumo']}".($item['acao'] ? " {$item['acao']}" : '');
        }
        // Só marca como avisado o que saiu; se o e-mail falhar, tenta de novo na próxima vez.
        if ($this->aviso->enviar('Saúde', $titulo, $linhas, 'O painel está em Configurações do Sistema > Saúde do sistema.', $nivel)) {
            DB::table('sistema_saude')->whereIn('verificacao', array_keys($itens))->update(['avisado_em' => $avisadoEm]);
        }
    }
}
