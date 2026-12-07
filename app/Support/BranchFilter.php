<?php

namespace App\Support;

use App\Helpers\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BranchFilter
{
    public static function value(Request $request, string $key): int|string|null
    {
        if ($request->input($key) === 'sem_filial') return 'sem_filial';
        $data = $request->validate([$key => ['nullable', 'integer', Rule::exists('obras', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')]]);
        return isset($data[$key]) ? (int)$data[$key] : null;
    }

    public static function apply(Builder $query, string $column, int|string|null $value): Builder
    {
        return $value === 'sem_filial' ? $query->whereNull($column) : ($value === null ? $query : $query->where($column, $value));
    }
}
