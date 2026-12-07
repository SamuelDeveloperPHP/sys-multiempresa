<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Apenas nomes de exibição; IDs, rotas e permissões são preservados.
        foreach (DB::table('modules')->select('id', 'name')->get() as $module) {
            if (preg_match('/mão(?: de)? obra/iu', $module->name)) continue;
            $name = preg_replace_callback('/\bobras?\b/u', fn ($m) => $m[0] === 'obras' ? 'filiais' : 'filial', $module->name);
            $name = preg_replace_callback('/\bObras?\b/u', fn ($m) => $m[0] === 'Obras' ? 'Filiais' : 'Filial', $name);
            $name = str_replace(['OBRAS', 'OBRA'], ['FILIAIS', 'FILIAL'], $name);
            if ($name !== $module->name) DB::table('modules')->where('id', $module->id)->where('name', $module->name)->update(['name' => $name]);
        }
    }

    public function down(): void
    {
        // Mudança editorial: não regride nomes que o administrador pode editar.
    }
};
