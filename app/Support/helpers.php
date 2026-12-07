<?php

use App\Support\AuditRecorder;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('log_activity')) {
    function log_activity(string $action, array $data = [], ?Model $model = null): void
    {
        AuditRecorder::record($action, $data, $model);
    }
}
