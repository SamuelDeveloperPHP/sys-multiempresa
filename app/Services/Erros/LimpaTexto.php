<?php

namespace App\Services\Erros;

/** Tira dos textos de erro o que pode identificar alguém ou abrir o sistema. */
class LimpaTexto
{
    public static function mensagem(string $texto, int $limite = 500): string
    {
        $texto = mb_scrub($texto);
        // O Laravel repete o SQL com os valores gravados: fica só o motivo.
        $texto = preg_replace('/\s*\(Connection: .*$/su', '', $texto) ?? '';
        // Valores que o banco cita ("Duplicate entry '123' for key").
        $texto = preg_replace("/(entry|value:?|valor:?) '(?:[^'\\\\]|\\\\.|'')*'/iu", "$1 '…'", $texto) ?? '';
        $texto = self::comum($texto);
        // Entre aspas só ficam nomes de código (coluna, classe, chave de array).
        $texto = preg_replace_callback('/(["\'`])((?:(?!\1).)*)\1/su', fn ($m) => preg_match('/^[A-Za-z_][\w.\\\\:\[\]-]{0,79}$/', $m[2]) ? $m[0] : $m[1].'…'.$m[1], $texto) ?? '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $texto) ?? ''), 0, $limite);
    }

    /** Endereço sem parâmetros nem números de registro: "/mobile/veiculos/#/checklist". */
    public static function tela(?string $tela): ?string
    {
        if ($tela === null || trim($tela) === '') {
            return null;
        }
        $tela = preg_replace('/[?#].*$/su', '', mb_scrub($tela)) ?? '';
        $partes = array_map(
            fn ($p) => preg_match('/^\{.+\}$/', $p) || preg_match('/^[a-z]+(?:[-_.][a-z0-9]+)*$/i', $p) && strlen($p) <= 40 ? $p : ($p === '' ? '' : '#'),
            explode('/', $tela)
        );

        return mb_substr(implode('/', $partes), 0, 190);
    }

    /** @param list<string>|string $linhas */
    public static function pilha(array|string $linhas, int $maximo = 40): ?string
    {
        $linhas = is_array($linhas) ? $linhas : preg_split('/\R/u', mb_scrub($linhas));
        $linhas = array_filter(array_map(function ($linha) {
            $linha = str_replace('\\', '/', trim((string) $linha));
            $linha = str_replace(str_replace('\\', '/', base_path()).'/', '', $linha);
            // Do navegador interessa o arquivo, não o endereço completo.
            $linha = preg_replace('#https?://[^/\s)]+/([^\s?)]*?)(?:\?[^\s:)]*)?(:\d+(?::\d+)?)?(?=[\s)]|$)#u', '$1$2', $linha) ?? '';
            $linha = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[e-mail]', $linha) ?? '';

            return mb_substr($linha, 0, 300);
        }, array_slice($linhas ?: [], 0, $maximo)));

        return $linhas ? implode("\n", $linhas) : null;
    }

    /** O navegador repete a mensagem original no começo da pilha: ficam só as linhas que apontam código. */
    public static function pilhaDoNavegador(string $pilha): ?string
    {
        return self::pilha(array_values(array_filter(
            preg_split('/\R/u', mb_scrub($pilha)) ?: [],
            // Chrome: "at f (arquivo:1:2)". Firefox e Safari: "f@arquivo:1:2".
            fn ($linha) => preg_match('/^\s*at \S.*(:\d+:\d+\)?|<anonymous>\)?)$|^\S*@\S+:\d+:\d+$/u', $linha)
        )));
    }

    private static function comum(string $texto): string
    {
        foreach ([
            '#(https?://[^\s?"\']+)\?[^\s"\']*#iu' => '$1',
            '/[\w.+-]+@[\w-]+\.[\w.]+/u' => '[e-mail]',
            '/\b(bearer)\s+[^\s,;]{6,}/iu' => '$1 …',
            '/\b(token|senha|password|secret|key)(\s*[:=]\s*)[^\s,;]{4,}/iu' => '$1$2…',
            '/\b[A-Z]{3}-?\d[A-Z0-9]\d{2}\b/u' => '[placa]',
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/i' => '#',
            '/\b(?=[A-Za-z0-9+\/_-]*\d)[A-Za-z0-9+\/_-]{32,}\b/' => '…',
            '/\d[\d.\-\/() ]{4,}\d/u' => '#',
            '/\d{5,}/u' => '#',
        ] as $padrao => $troca) {
            $texto = preg_replace($padrao, $troca, $texto) ?? '';
        }

        return $texto;
    }
}
