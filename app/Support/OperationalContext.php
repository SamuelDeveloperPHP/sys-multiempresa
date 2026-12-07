<?php

namespace App\Support;

use App\Helpers\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OperationalContext
{
    public static function enabled(): bool { return request()->attributes->get('operational_context', false); }
    public static function branch(): ?int { return request()->attributes->get('active_branch_id'); }
    public static function key(): string { return auth()->id().':'.CompanyContext::id().':'.(session('current_obra_id') ?: 'company'); }

    public static function flashChange(string $previousKey): void
    {
        if ($previousKey === self::key()) return;
        session()->flash('context_changed', [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'company' => \App\Models\Company::find(CompanyContext::id())?->name,
            'branch' => \App\Helpers\ObraContext::current()?->nome_fantasia,
        ]);
    }

    public static function apply($query, string $table, ?int $branch = null): void
    {
        $rule = config('operational_context.'.$table);
        if (!$rule) return;
        if ($rule['company']) $query->where($table.'.company_id', CompanyContext::id());
        if ($branch === null && $rule['company']) return;
        if (isset($rule['branch'])) {
            if ($branch !== null) $query->where($table.'.'.$rule['branch'], $branch);
        } else {
            $parent = $rule['parent'];
            $sub = DB::table($parent)->select($parent.'.id');
            self::apply($sub, $parent, $branch);
            $query->whereIn($table.'.'.$rule['foreign'], $sub);
        }
    }

    public static function guard(Model $model, bool $deleting = false): void
    {
        if (!self::enabled()) return;
        $rule = config('operational_context.'.$model->getTable());
        if (!$rule) return;
        $fail = fn () => throw ValidationException::withMessages(['contexto' => 'Este registro pertence a outra empresa ou filial. Troque o contexto para continuar.']);
        if ($rule['company']) {
            if (!$model->exists && !$model->company_id) $model->company_id = CompanyContext::id();
            if ((int)$model->company_id !== CompanyContext::id()) $fail();
            if ($model->exists && $model->isDirty('company_id')) $fail();
        }
        $branch = self::branch();
        if (!$deleting) {
            foreach (['obra_id','id_obra','id_obraDestino','obra_origem_id','obra_destino_id','obra_contraparte_id'] as $field) {
                $id = $model->getAttribute($field);
                if ($id && !DB::table('obras')->where('id',$id)->where('company_id',CompanyContext::id())->whereNull('deleted_at')->exists()) $fail();
            }
        }
        if ($branch === null && $rule['company']) {
            if (!$deleting) self::references($model, null, $fail);
            return;
        }
        if ($model->exists) {
            $original = DB::table($model->getTable())->where('id', $model->getKey());
            self::apply($original, $model->getTable(), $branch);
            if (!$original->exists()) $fail();
        }
        if ($deleting) return;
        if (isset($rule['branch'])) {
            $column = $rule['branch'];
            if (!$model->exists && !$model->getAttribute($column)) $model->setAttribute($column, $branch);
            if ((int)$model->getAttribute($column) !== $branch) $fail();
        } else {
            $parent = DB::table($rule['parent'])->where('id', $model->getAttribute($rule['foreign']));
            self::apply($parent, $rule['parent'], $branch);
            if (!$parent->exists()) $fail();
        }
        self::references($model, $branch, $fail);
    }

    private static function references(Model $model, ?int $branch, \Closure $fail): void
    {
        foreach (['veiculo_id' => 'veiculos', 'id_veiculo' => 'veiculos', 'funcionario_id' => 'funcionarios', 'id_funcionario' => 'funcionarios'] as $foreign => $table) {
            if (!$model->getAttribute($foreign)) continue;
            $reference = DB::table($table)->where('id', $model->getAttribute($foreign));
            self::apply($reference, $table, $model->getTable() === 'veiculos_locacaos' ? null : $branch);
            if (!$reference->exists()) $fail();
        }
    }
}
