<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FuncionariosDemonstracaoSeeder extends Seeder
{
    /** Chamado pelo comando de preparação, após salvar backup e limpar os vínculos. */
    public function seedForCompany(int $companyId, bool $freshBranchIds = false): array
    {
        Company::findOrFail($companyId);
        $now = now()->toDateTimeString();
        $branches = [];
        for ($i = 1; $i <= 3; $i++) {
            $code = 'DEMO-FIL-'.$i;
            $branch = DB::table('obras')->where('company_id', $companyId)->where('code', $code)->first();
            $data = [
                'company_id' => $companyId, 'id_empresa' => $companyId, 'code' => $code, 'codigo_obra' => $code,
                'nome_fantasia' => 'Filial '.$i, 'razao_social' => 'Filial Fictícia '.$i,
                'cnpj' => '00.000.000/000'.$i.'-00', 'cep' => '00000-00'.$i,
                'endereco' => 'Avenida Fictícia '.$i, 'numero' => (string) ($i * 100),
                'bairro' => 'Bairro Demonstração '.$i, 'cidade' => 'Cidade Fictícia '.$i,
                'estado' => 'SP', 'email' => 'obra'.$i.'@example.invalid', 'celular' => '(00) 00000-000'.$i,
                'status' => 'Ativa', 'deleted_at' => null, 'updated_at' => $now,
            ];
            if ($branch) {
                DB::table('obras')->where('id', $branch->id)->update($data);
                $branches[] = $branch->id;
            } else {
                $branches[] = DB::table('obras')->insertGetId($data + ['created_at' => $now] + ($freshBranchIds ? ['id' => $i] : []));
            }
        }
        $sector = DB::table('funcionarios_setor')->where('company_id', $companyId)->where('nome_setor', 'Operação demonstrativa')->value('id');
        if (!$sector) $sector = DB::table('funcionarios_setor')->insertGetId(['company_id' => $companyId, 'nome_setor' => 'Operação demonstrativa', 'created_at' => $now, 'updated_at' => $now] + ($freshBranchIds ? ['id' => 1] : []));
        $roles = [];
        $roleRequiresCode = Schema::hasColumn('funcao_funcionarios', 'codigo');
        foreach (['Motorista de caminhão', 'Motorista de van', 'Motorista de ônibus', 'Mecânico', 'Auxiliar de manutenção', 'Analista de frota', 'Gestor de filial'] as $role) {
            $id = DB::table('funcao_funcionarios')->where('company_id', $companyId)->where('funcao', $role)->whereNull('deleted_at')->value('id');
            if (!$id) $id = DB::table('funcao_funcionarios')->insertGetId(['company_id' => $companyId, 'funcao' => $role, 'created_at' => $now, 'updated_at' => $now] + ($freshBranchIds ? ['id' => count($roles) + 1] : []) + ($roleRequiresCode ? ['codigo' => sprintf('DEMO-%02d', count($roles) + 1)] : []));
            $roles[] = $id;
        }
        for ($i = 1; $i <= 21; $i++) {
            $branch = intdiv($i - 1, 7);
            DB::table('funcionarios')->insert([
                'id' => $i, 'company_id' => $companyId, 'id_obra' => $branches[$branch],
                'id_funcao' => $roles[($i - 1) % 7], 'id_setor' => $sector,
                'nome' => 'Funcionário '.$i, 'matricula' => sprintf('DEMO-%03d', $i),
                // Identificadores deliberadamente inválidos, exclusivos para apresentação.
                'cpf' => sprintf('000.000.%03d-00', $i), 'rg' => sprintf('DEMO-%04d', $i),
                'pis' => sprintf('0000000%04d', $i), 'nome_mae' => 'Responsável fictícia '.$i,
                'genero' => 'NI', 'estado_civil' => 'Não informado', 'dependentes' => 0,
                'data_nascimento' => sprintf('1990-01-%02d', $i), 'data_adminssao' => '2026-01-05',
                'situacao' => 'Ativo', 'status' => 'Ativo', 'afastado' => 0,
                'email' => 'funcionario'.$i.'@example.invalid', 'celular' => sprintf('(00) 00000-%04d', $i),
                'cep' => '00000-000', 'endereco' => 'Rua Fictícia '.$i, 'numero' => (string) $i,
                'bairro' => 'Bairro Demonstração '.($branch + 1), 'cidade' => 'Cidade Fictícia '.($branch + 1), 'estado' => 'SP',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        return $branches;
    }

    public function run(): void
    {
        throw new \RuntimeException('Use demo:reiniciar-funcionarios --company=ID, que prepara backup e vínculos antes do mock.');
    }
}
