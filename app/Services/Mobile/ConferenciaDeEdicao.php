<?php

namespace App\Services\Mobile;

/**
 * Compara a edição feita no app com o que mudou no servidor nesse meio-tempo.
 *
 * O app manda `_base`: o registro como ele o tinha recebido antes de editar.
 *  - só o motorista mudou o campo: vale o do motorista;
 *  - só o servidor mudou: o valor do servidor fica (o formulário manda o registro inteiro);
 *  - os dois mudaram, para valores diferentes: conflito, e uma pessoa decide.
 *
 * Sem `_base` (app antigo ou fila anterior a esta versão) nada é comparado.
 */
final class ConferenciaDeEdicao
{
    /**
     * campo na resposta da API => [rótulo, tipo, chaves no envio, grupo].
     * Campos do mesmo grupo dependem um do outro e são decididos juntos.
     */
    private const CAMPOS = [
        'abastecimento' => [
            'data' => ['Data e hora', 'data', ['data']],
            'fornecedor' => ['Fornecedor', 'texto', ['fornecedor']],
            'combustivel' => ['Combustível', 'texto', ['combustivel']],
            'quantidade' => ['Quantidade', 'numero', ['quantidade'], 'valor'],
            'valor_do_litro' => ['Preço por litro', 'dinheiro', ['valor_do_litro'], 'valor'],
            'valor_total' => ['Valor total', 'dinheiro', ['valor_total'], 'valor'],
            'km_atual' => ['Hodômetro', 'numero', ['km_atual']],
            'hr_atual' => ['Horímetro', 'numero', ['hr_atual']],
            'comprovante_url' => ['Foto do comprovante', 'foto', ['arquivo_app_data_url']],
        ],
        'diario' => [
            'data' => ['Data e hora', 'data', ['data']],
            'descricao' => ['Descrição da atividade', 'texto', ['descricao', 'descricao_atividade']],
            'km_inicial' => ['Hodômetro inicial', 'numero', ['km_inicial']],
            'km_final' => ['Hodômetro final', 'numero', ['km_final']],
            'hr_inicial' => ['Horímetro inicial', 'numero', ['hr_inicial']],
            'hr_final' => ['Horímetro final', 'numero', ['hr_final']],
            'horario_final' => ['Encerramento', 'data', ['horario_final'], 'encerramento'],
            'horas_trabalhadas_minutos' => ['Minutos trabalhados', 'numero', ['horas_trabalhadas_minutos'], 'encerramento'],
            'observacao_fechamento' => ['Observação', 'texto', ['observacao_fechamento']],
            'ciclo_status' => ['Situação do diário', 'situacao', ['ciclo_status']],
            'foto_url' => ['Foto da abertura', 'foto', ['arquivo_app_data_url']],
            'foto_fechamento_url' => ['Foto do encerramento', 'foto', ['arquivo_fechamento_data_url']],
        ],
        'checklist' => [
            'data' => ['Data e hora', 'data', ['data']],
            'responsavel' => ['Responsável', 'texto', ['responsavel']],
            'km_atual' => ['Hodômetro', 'numero', ['km_atual']],
            'hr_atual' => ['Horímetro', 'numero', ['hr_atual']],
            'observacao_geral' => ['Observação geral', 'texto', ['observacao_geral']],
        ],
    ];

    /** Só o checklist grava campo apagado; nos outros o servidor ignora nulo. */
    private const NULO_APAGA = ['checklist'];

    /**
     * @param  array  $dados  envio já validado
     * @param  array  $atual  registro como está agora, no formato da API
     * @param  array  $base  registro como o app o tinha antes da edição
     * @return array{dados: array, conflitos: array, mudados: array}
     */
    public static function edicao(string $tipo, array $dados, array $atual, array $base): array
    {
        $campos = [];
        foreach (self::CAMPOS[$tipo] as $campo => $definicao) {
            [$rotulo, $formato, $chaves] = $definicao;
            $enviadas = array_values(array_intersect($chaves, array_keys($dados)));
            $meu = null;
            foreach ($enviadas as $chave) {
                $meu ??= $dados[$chave];
            }
            $enviou = $enviadas !== [] && ($meu !== null || in_array($tipo, self::NULO_APAGA, true));
            $servidor = $atual[$campo] ?? null;
            $antes = $base[$campo] ?? null;
            $foto = $formato === 'foto';
            $campos[$campo] = [
                'campo' => $campo, 'grupo' => $definicao[3] ?? $campo, 'rotulo' => $rotulo, 'tipo' => $formato, 'chaves' => $chaves,
                'meu' => $foto ? null : $meu, 'servidor' => $servidor,
                'servidorMudou' => array_key_exists($campo, $base) && ! self::iguais($servidor, $antes, $formato),
                // Foto só vai no envio quando é nova.
                'euMudei' => $enviou && ($foto || ! self::iguais($meu, $antes, $formato)),
                'difere' => $enviou && ($foto || ! self::iguais($meu, $servidor, $formato)),
            ];
        }

        $conflitos = [];
        foreach (collect($campos)->groupBy('grupo') as $grupo) {
            if (! $grupo->contains('servidorMudou', true)) {
                continue;
            }
            if ($grupo->contains('euMudei', true)) {
                $conflitos = [...$conflitos, ...$grupo->where('difere', true)->all()];

                continue;
            }
            foreach ($grupo as $campo) {
                $dados = array_diff_key($dados, array_flip($campo['chaves']));
            }
        }

        if (isset($dados['respostas']) && is_array($dados['respostas'])) {
            [$dados['respostas'], $itens] = self::respostas($dados['respostas'], $atual['respostas'] ?? [], $base['respostas'] ?? []);
            $conflitos = [...$conflitos, ...$itens];
        }

        return [
            'dados' => $dados,
            'conflitos' => self::apresentar($conflitos),
            'mudados' => array_keys(array_filter($campos, fn ($campo) => $campo['euMudei'])),
        ];
    }

    /** Excluir um registro que mudou depois que o motorista o viu também é conflito. */
    public static function exclusao(string $tipo, array $atual, array $base): array
    {
        $mudou = [];
        foreach (self::CAMPOS[$tipo] as $campo => $definicao) {
            if (array_key_exists($campo, $base) && ! self::iguais($atual[$campo] ?? null, $base[$campo], $definicao[1])) {
                $mudou[] = ['campo' => $campo, 'grupo' => $definicao[3] ?? $campo, 'rotulo' => $definicao[0], 'tipo' => $definicao[1],
                    'chaves' => [], 'meu' => $base[$campo], 'servidor' => $atual[$campo] ?? null];
            }
        }
        if (is_array($base['respostas'] ?? null)) {
            $antes = self::porItem($base['respostas']);
            foreach (self::porItem($atual['respostas'] ?? []) as $id => $item) {
                if (self::assinatura($item) !== self::assinatura($antes[$id] ?? [])) {
                    $mudou[] = self::conflitoDeItem($id, $antes[$id] ?? [], $item);
                }
            }
        }

        return self::apresentar($mudou);
    }

    private static function respostas(array $minhas, array $atuais, array $antes): array
    {
        $atuais = self::porItem($atuais);
        $antes = self::porItem($antes);
        $conflitos = [];
        foreach ($minhas as $i => $minha) {
            $id = (int) ($minha['item_id'] ?? 0);
            if (! isset($atuais[$id], $antes[$id])) {
                continue;
            }
            $servidorMudou = self::assinatura($atuais[$id]) !== self::assinatura($antes[$id]);
            if (! $servidorMudou) {
                continue;
            }
            $euMudei = ! empty($minha['foto_data_url']) || self::assinatura($minha) !== self::assinatura($antes[$id]);
            if (! $euMudei) {
                $minhas[$i] = array_diff_key($atuais[$id], ['foto_url' => 1]);
            } elseif (! empty($minha['foto_data_url']) || self::assinatura($minha) !== self::assinatura($atuais[$id])) {
                $conflitos[] = self::conflitoDeItem($id, $minha, $atuais[$id]);
            }
        }
        // Resposta escolhida pelo motorista depois do conflito: a foto trocada no servidor é a que vale.
        foreach ($minhas as $i => $minha) {
            $foto = $atuais[(int) ($minha['item_id'] ?? 0)]['foto_path'] ?? null;
            if ($foto && ! empty($minha['foto_path']) && $minha['foto_path'] !== $foto) {
                $minhas[$i]['foto_path'] = $foto;
            }
        }

        return [$minhas, $conflitos];
    }

    private static function conflitoDeItem(int $id, array $meu, array $servidor): array
    {
        $resumo = fn (array $r) => ['ok' => $r['ok'] ?? null, 'obs' => $r['obs'] ?? null,
            'foto' => ! empty($r['foto_data_url']) || ! empty($r['foto_path']) || ! empty($r['foto_url'])];

        return ['campo' => 'respostas.'.$id, 'grupo' => 'respostas.'.$id, 'tipo' => 'resposta', 'chaves' => [],
            'rotulo' => $servidor['item_nome'] ?? 'Item do checklist', 'meu' => $resumo($meu), 'servidor' => $resumo($servidor)];
    }

    private static function porItem(array $respostas): array
    {
        $itens = [];
        foreach ($respostas as $resposta) {
            if (is_array($resposta) && isset($resposta['item_id'])) {
                $itens[(int) $resposta['item_id']] = $resposta;
            }
        }

        return $itens;
    }

    private static function assinatura(array $r): array
    {
        return [
            filter_var($r['ok'] ?? null, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            self::texto($r['obs'] ?? null),
            self::texto($r['foto_path'] ?? null),
        ];
    }

    private static function apresentar(array $conflitos): array
    {
        return array_values(array_map(
            fn (array $c) => array_diff_key($c, ['servidorMudou' => 1, 'euMudei' => 1, 'difere' => 1]),
            $conflitos
        ));
    }

    private static function iguais(mixed $a, mixed $b, string $formato): bool
    {
        if (in_array($formato, ['numero', 'dinheiro'], true)) {
            $a = is_numeric($a) ? (float) $a : null;
            $b = is_numeric($b) ? (float) $b : null;

            return $a === null || $b === null ? $a === $b : abs($a - $b) < 0.00005;
        }
        if ($formato === 'data') {
            // Datas de negócio são lidas pelos dígitos, sem fuso, e o formulário não manda os segundos.
            $minuto = fn ($v) => preg_match('/(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/', self::texto($v), $m) ? $m[1].' '.$m[2] : self::texto($v);

            return $minuto($a) === $minuto($b);
        }
        if ($formato === 'situacao') {
            // O painel grava ENCERRADO; o app, FECHADO.
            $situacao = fn ($v) => str_replace('ENCERRADO', 'FECHADO', strtoupper(self::texto($v)));

            return $situacao($a) === $situacao($b);
        }

        return self::texto($a) === self::texto($b);
    }

    private static function texto(mixed $valor): string
    {
        return is_scalar($valor) ? trim(str_replace("\r\n", "\n", (string) $valor)) : '';
    }
}
