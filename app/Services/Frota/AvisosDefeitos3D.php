<?php

namespace App\Services\Frota;

use App\Helpers\CompanyContext;
use App\Models\Frota\Defeito;
use App\Models\Frota\Modelo3D;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Avisos de defeito 3D novo no painel (sino do topo e contador no menu).
 *
 * Só quem tem o módulo Defeitos 3D (listar) na empresa ativa recebe o aviso, e
 * só dos defeitos da empresa e da filial ativas (o filtro do contexto operacional
 * vale para frota_defeitos pelo veículo). "Novo" é o defeito que ninguém abriu
 * ainda (lido = false); o defeito que o próprio usuário registrou não conta.
 */
final class AvisosDefeitos3D
{
    public const MODULO = 'frota.defeitos-3d';

    public static function podeVer(?User $usuario): bool
    {
        $empresa = CompanyContext::id();

        return $usuario && $empresa && $usuario->hasModulePermission($empresa, self::MODULO, 'list');
    }

    /** Quantos defeitos novos o usuário tem para ver; null quando ele não tem o módulo. */
    public static function contar(?User $usuario): ?int
    {
        return self::podeVer($usuario) ? self::novos($usuario)->count() : null;
    }

    /**
     * Resumo para o sino: total e os mais recentes.
     *
     * @return array{nao_lidos: int, meus_vencidos: int, ultimos: array<int, array>}|null
     */
    public static function resumo(?User $usuario, int $limite = 5): ?array
    {
        if (! self::podeVer($usuario)) {
            return null;
        }

        $ultimos = self::novos($usuario)
            ->with('veiculo:id,prefixo,placa')
            ->latest('id')
            ->limit($limite)
            ->get();

        $nomes = Modelo3D::query()->withTrashed()
            ->whereIn('id', $ultimos->pluck('modelo_3d_id')->filter()->unique())
            ->get()
            ->mapWithKeys(fn (Modelo3D $m) => [$m->id => $m->nomesDasPecas()]);

        return [
            'nao_lidos' => self::novos($usuario)->count(),
            'meus_vencidos' => Defeito::query()->where('responsavel_id', $usuario->id)->whereIn('status', [Defeito::STATUS_ABERTO, Defeito::STATUS_EM_ANDAMENTO])
                ->where('prazo_em', '<', now())->count(),
            'ultimos'   => $ultimos->map(fn (Defeito $d) => [
                'id'            => $d->id,
                'tipo'          => $d->tipo,
                'peca'          => $d->parte_nome
                    ? ($nomes[$d->modelo_3d_id][$d->parte_nome]['rotulo'] ?? str_replace('_', ' ', $d->parte_nome))
                    : null,
                'veiculo'       => $d->veiculo?->prefixo ?? $d->veiculo?->placa,
                'registrado_em' => ($d->registrado_em ?? $d->created_at)?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    private static function novos(User $usuario): Builder
    {
        return Defeito::query()
            ->where('frota_defeitos.company_id', CompanyContext::id())
            ->where('lido', false)
            ->whereIn('status', [Defeito::STATUS_ABERTO, Defeito::STATUS_EM_ANDAMENTO])
            ->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $usuario->id));
    }
}
