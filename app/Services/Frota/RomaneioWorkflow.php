<?php

namespace App\Services\Frota;

use App\Helpers\CompanyContext;
use App\Models\Frota\{Romaneio, RomaneioEvento, RomaneioRecebimento, RomaneioVersao};
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RomaneioWorkflow
{
    public function create(array $input, User $actor): Romaneio
    {
        app(RomaneioAccess::class)->manager($actor, 'create');
        $draft = app(RomaneioPayload::class)->make($input);
        return DB::transaction(function () use ($draft, $actor) {
            $record = Romaneio::create(['company_id' => CompanyContext::id(), 'movimentacao_id' => $draft['movimentacao_id'], 'created_by' => $actor->id, 'numero' => Str::uuid(), 'rascunho' => $draft]);
            $record->update(['numero' => 'ROM-'.str_pad((string)$record->id, 8, '0', STR_PAD_LEFT)]);
            $this->event($record, 'rascunho_criado', $actor);
            return $record;
        });
    }

    public function action(Romaneio $reference, string $action, array $input, User $actor): Romaneio
    {
        $approval = in_array($action, ['aprovar', 'devolver'], true);
        app(RomaneioAccess::class)->manager($actor, $action === 'cancelar' ? 'delete' : 'edit', $reference, $approval);
        return DB::transaction(function () use ($reference, $action, $input, $actor) {
            $record = Romaneio::lockForUpdate()->findOrFail($reference->id);
            abort_unless((int)($input['lock_version'] ?? 0) === $record->lock_version, 409, 'O romaneio foi alterado. Atualize a página antes de continuar.');
            $version = $record->versoes()->where('version', $record->current_version)->first();
            $reason = trim((string)($input['motivo'] ?? ''));
            if (in_array($action, ['devolver', 'cancelar'], true) && ($reason === '' || mb_strlen($reason) > 2000)) {
                throw ValidationException::withMessages(['motivo' => 'Informe um motivo de até 2.000 caracteres.']);
            }
            switch ($action) {
                case 'salvar':
                    $this->state($record, ['rascunho', 'devolvido']);
                    $draft = app(RomaneioPayload::class)->make($input);
                    $record->rascunho = $draft; $record->movimentacao_id = $draft['movimentacao_id'];
                    break;
                case 'submeter':
                    $this->state($record, ['rascunho', 'devolvido']);
                    $draft = app(RomaneioPayload::class)->make($record->rascunho);
                    \Illuminate\Support\Facades\Validator::make($draft, [...MovementAddress::rules('origem_endereco'), ...MovementAddress::rules('destino_endereco')])->validate();
                    $record->rascunho = $draft; $record->current_version++;
                    RomaneioVersao::create(['company_id' => $record->company_id, 'romaneio_id' => $record->id, 'version' => $record->current_version, 'snapshot' => $draft, 'hash' => RomaneioSnapshot::hash($draft), 'submitted_by' => $actor->id]);
                    $record->status = 'em_aprovacao';
                    break;
                case 'aprovar':
                case 'devolver':
                    $this->state($record, ['em_aprovacao']);
                    abort_unless($version && ($input['version_id'] ?? null) == $version->id && hash_equals($version->hash, (string)($input['version_hash'] ?? '')), 409, 'Confira a versão atual antes de decidir a aprovação.');
                    abort_if($record->created_by === $actor->id || $version->submitted_by === $actor->id, 403, 'Solicitantes não podem aprovar ou devolver a própria submissão.');
                    DB::table('romaneio_aprovacoes')->insert(['company_id' => $record->company_id, 'version_id' => $version->id, 'user_id' => $actor->id, 'decision' => $action, 'motivo' => $reason ?: null, 'created_at' => now(), 'updated_at' => now()]);
                    $record->status = $action === 'aprovar' ? 'aprovado' : 'devolvido';
                    if ($action === 'aprovar') DB::table('romaneio_outbox')->insert(['company_id' => $record->company_id, 'romaneio_id' => $record->id, 'version_id' => $version->id, 'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    break;
                case 'revisar':
                    $this->state($record, ['em_aprovacao', 'aprovado', 'disponibilizado', 'recebido']);
                    $record->status = 'rascunho';
                    break;
                case 'cancelar':
                    $this->state($record, ['rascunho', 'devolvido', 'em_aprovacao', 'aprovado', 'disponibilizado', 'recebido', 'em_execucao']);
                    $record->status = 'cancelado';
                    break;
                default: abort(422);
            }
            $record->lock_version++; $record->save();
            $this->event($record, $action, $actor, $reason ?: null);
            return $record;
        }, 3);
    }

    public function receive(RomaneioVersao $version, array $input, User $actor): RomaneioRecebimento
    {
        return DB::transaction(function () use ($version, $input, $actor) {
            $root = Romaneio::lockForUpdate()->findOrFail($version->romaneio_id);
            $this->recipient($version, $actor);
            abort_unless(hash_equals($version->hash, $input['hash']), 409, 'A versão do documento mudou. Atualize os romaneios.');
            $existing = RomaneioRecebimento::where('client_uuid', $input['client_uuid'])->first();
            if ($existing) {
                abort_unless($existing->version_id === $version->id && $existing->user_id === $actor->id, 409, 'Identificador de operação já utilizado.');
                return $existing;
            }
            $existing = RomaneioRecebimento::where('version_id', $version->id)->where('user_id', $actor->id)->first();
            if ($existing) return $existing;
            $this->current($root, $version, $actor);
            $this->state($root, ['disponibilizado']);
            $receipt = RomaneioRecebimento::create(['company_id' => $root->company_id, 'version_id' => $version->id, 'user_id' => $actor->id, 'client_uuid' => $input['client_uuid'], 'hash' => $version->hash, 'recebido_em' => now(), 'ip' => request()->ip()]);
            $root->update(['status' => 'recebido', 'lock_version' => $root->lock_version + 1]);
            $this->event($root, 'recebimento_confirmado', $actor);
            return $receipt;
        }, 3);
    }

    public function driverAction(RomaneioVersao $version, string $action, User $actor, string $uuid, ?string $reason = null): void
    {
        DB::transaction(function () use ($version, $action, $actor, $uuid, $reason) {
            $root = Romaneio::lockForUpdate()->findOrFail($version->romaneio_id);
            $this->recipient($version, $actor);
            $previous = RomaneioEvento::where('client_uuid', $uuid)->first();
            if ($previous) {
                abort_unless($previous->romaneio_id === $root->id && $previous->version === $version->version && $previous->user_id === $actor->id && $previous->tipo === ($action === 'visualizar' ? 'visualizado' : $action), 409, 'Identificador de operação já utilizado.');
                return;
            }
            if ($action === 'visualizar') {
                $updated = DB::table('romaneio_destinatarios')->where('version_id', $version->id)->where('user_id', $actor->id)->whereNull('visualizado_em')->update(['visualizado_em' => now(), 'updated_at' => now()]);
                if ($updated) $this->event($root, 'visualizado', $actor, null, ['version_id' => $version->id], $uuid, $version->version);
                return;
            }
            $this->current($root, $version, $actor);
            abort_unless(RomaneioRecebimento::where('version_id', $version->id)->where('user_id', $actor->id)->exists(), 409, 'Confirme o recebimento antes de iniciar a operação.');
            if ($action === 'iniciar') { $this->state($root, ['recebido']); $root->status = 'em_execucao'; }
            elseif ($action === 'concluir') { $this->state($root, ['em_execucao']); $root->status = 'concluido'; }
            elseif ($action === 'conferir') { $this->state($root, ['em_execucao']); abort_unless($reason && mb_strlen($reason) <= 2000, 422, 'Registre o resultado da conferência e eventuais ressalvas.'); }
            else abort(422);
            $root->lock_version++; $root->save(); $this->event($root, $action, $actor, $reason, null, $uuid);
        }, 3);
    }

    public function recipient(RomaneioVersao $version, User $actor): void
    {
        abort_unless($actor->is_active && $version->company_id === CompanyContext::id() && $actor->companies()->whereKey($version->company_id)->exists(), 404);
        abort_unless(DB::table('romaneio_destinatarios')->where('version_id', $version->id)->where('user_id', $actor->id)->where('company_id', $version->company_id)->exists(), 404);
    }

    public function current(Romaneio $root, RomaneioVersao $version, User $actor): void
    {
        $movement = \App\Models\Frota\VeiculoLocacao::withTrashed()->lockForUpdate()->find($root->movimentacao_id);
        abort_unless($root->current_version === $version->version && !in_array($root->status, ['cancelado', 'rascunho', 'devolvido', 'em_aprovacao'], true), 409, 'Esta versão foi substituída ou cancelada. Atualize os romaneios.');
        abort_unless($movement && !$movement->trashed() && app(RomaneioAccess::class)->driver($actor, $movement)
            && $version->snapshot['motorista_user_id'] == $actor->id
            && $version->snapshot['veiculo']['id'] == $movement->veiculo_id
            && $version->snapshot['origem_endereco'] == $movement->origem_endereco
            && $version->snapshot['destino_endereco'] == $movement->destino_endereco, 409, 'A movimentação ou o motorista mudou. Solicite uma nova revisão.');
    }

    private function state(Romaneio $root, array $allowed): void { abort_unless(in_array($root->status, $allowed, true), 409, 'A ação não está disponível no estado atual. Atualize a página.'); }
    public function event(Romaneio $root, string $type, ?User $actor = null, ?string $reason = null, ?array $data = null, ?string $uuid = null, ?int $version = null): void
    {
        RomaneioEvento::create(['company_id' => $root->company_id, 'romaneio_id' => $root->id, 'user_id' => $actor?->id, 'version' => $version ?? $root->current_version, 'tipo' => $type, 'motivo' => $reason, 'dados' => $data, 'client_uuid' => $uuid]);
    }
}
