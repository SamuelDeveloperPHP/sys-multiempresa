<?php

namespace App\Http\Controllers;

use App\Services\Erros\RegistroErros;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Recebe os erros do navegador (painel e app do motorista), inclusive os guardados sem rede. */
class RegistrarErroController extends Controller
{
    public function __invoke(Request $request, RegistroErros $registro): Response
    {
        $dados = $request->validate([
            'erros'               => ['required', 'array', 'min:1', 'max:20'],
            'erros.*.id'          => ['required', 'uuid'],
            'erros.*.origem'      => ['required', Rule::in(['painel', 'mobile'])],
            'erros.*.tipo'        => ['required', 'string', 'max:150'],
            'erros.*.mensagem'    => ['required', 'string', 'max:2000'],
            'erros.*.tela'        => ['nullable', 'string', 'max:500'],
            'erros.*.pilha'       => ['nullable', 'string', 'max:10000'],
            'erros.*.ocorrido_em' => ['required', 'date'],
            'erros.*.usuario'     => ['nullable', 'integer'],
            'erros.*.empresa'     => ['nullable', 'integer'],
            'erros.*.sem_rede'    => ['nullable', 'boolean'],
            'erros.*.versao'      => ['nullable', 'string', 'max:60'],
        ]);
        foreach ($dados['erros'] as $erro) {
            $registro->navegador($erro, $request->user(), $request->userAgent());
        }

        return response()->noContent();
    }
}
