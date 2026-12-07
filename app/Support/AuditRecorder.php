<?php

namespace App\Support;

use App\Helpers\CompanyContext;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditRecorder
{
    public static function record(string $action, array $data = [], ?Model $model = null): void
    {
        try {
            $request = request();
            AuditLog::create([
                'user_id' => $data['user_id'] ?? Auth::id(),
                'company_id' => $data['company_id'] ?? $model?->getAttribute('company_id') ?? CompanyContext::id(),
                'module' => $data['module'] ?? ($model ? $model->getTable() : null),
                'action' => $action,
                'route_name' => $data['route_name'] ?? $request->route()?->getName(),
                'model_type' => $model ? $model::class : ($data['model_type'] ?? null),
                'model_id' => $model?->getKey() ?? ($data['model_id'] ?? null),
                'description' => $data['description'] ?? null,
                'before' => isset($data['before']) ? self::sanitize($data['before']) : null,
                'after' => isset($data['after']) ? self::sanitize($data['after']) : null,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]);
        } catch (Throwable $exception) {
            Log::error('Falha ao gravar auditoria', [
                'action' => $action,
                'model_type' => $model ? $model::class : null,
                'exception_type' => $exception::class,
            ]);
        }
    }

    public static function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (preg_match('/password|senha|secret|token|recovery|credential|biometr|digital|cpf|rg$|cnh|email|telefone|celular|endereco|logradouro|bairro|cep$|data_nascimento|latitude|longitude|assinatura|api_key|private_key|^rota$|geometry|coordinates/i', (string) $key)) {
                $values[$key] = '[oculto]';
            } elseif (is_array($value)) {
                $values[$key] = self::sanitize($value);
            } elseif (is_string($value) && is_array($decoded = json_decode($value, true))) {
                $values[$key] = json_encode(self::sanitize($decoded), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            }
        }
        return $values;
    }

    public static function modelChanged(string $event, array $models): void
    {
        $model = $models[0] ?? null;
        if (! $model instanceof Model || ! str_starts_with($model::class, 'App\\Models\\')
            || in_array($model->getTable(), ['audit_logs', 'activity_logs', 'jarvis_audit_logs'], true)
            || ! Auth::check() || request()->isMethodSafe()) {
            return;
        }
        $action = match (true) {
            str_starts_with($event, 'eloquent.created:') => 'create',
            str_starts_with($event, 'eloquent.deleted:') => 'delete',
            default => 'update',
        };
        $changes = $model->getChanges();
        if ($action === 'update' && array_diff(array_keys($changes), ['updated_at', 'last_seen_at']) === []) {
            return;
        }
        self::record($action, [
            'before' => $action === 'create' ? null : ($action === 'delete' ? $model->getRawOriginal() : array_intersect_key($model->getRawOriginal(), $changes)),
            'after' => $action === 'delete' ? null : ($action === 'create' ? $model->getAttributes() : $changes),
        ], $model);
    }
}
