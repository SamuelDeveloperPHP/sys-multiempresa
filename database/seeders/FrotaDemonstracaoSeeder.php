<?php

namespace Database\Seeders;

use App\Helpers\FileUploadHelper;
use App\Models\Estoque\Movimentacao;
use App\Models\Frota\Pneu;
use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorDepreciacao;
use App\Services\Frota\ChecklistSubmission;
use App\Services\Frota\PneuOperationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Cenário aditivo: não apaga nem reinicia registros existentes. */
class FrotaDemonstracaoSeeder extends Seeder
{
    private int $company;

    private array $columns = [];

    private const AUDIT = 'demo-frota@example.invalid';

    public function seedForCompany(int $companyId): array
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Mock permitido somente em ambiente local/teste.');
        }
        $this->company = $companyId;
        $branches = DB::table('obras')->where('company_id', $companyId)->where('code', 'like', 'DEMO-FIL-%')->whereNull('deleted_at')->orderBy('id')->get();
        if ($branches->count() !== 3) {
            throw new RuntimeException('São necessárias as três filiais demonstrativas.');
        }
        foreach ($branches as $branch) {
            if (! DB::table('funcionarios')->where('company_id', $companyId)->where('id_obra', $branch->id)->where('matricula', 'like', 'DEMO-%')->whereNull('deleted_at')->exists()) {
                throw new RuntimeException('Filial sem funcionário demonstrativo.');
            }
        }

        return DB::transaction(function () use ($branches) {
            DB::table('companies')->where('id', $this->company)->lockForUpdate()->firstOrFail();
            $existing = DB::table('veiculos')->where('company_id', $this->company)->where('user_create', self::AUDIT)->pluck('id');
            if ($existing->isNotEmpty()) {
                if ($existing->count() !== 7) {
                    throw new RuntimeException('Cenário parcial encontrado; não será sobrescrito.');
                }
                foreach (['veiculos_locacaos' => 'veiculo_id', 'veiculo_manutencaos' => 'veiculo_id', 'veiculo_quilometragems' => 'veiculo_id', 'veiculo_depreciacoes' => 'veiculo_id', 'veiculo_preventivas_itens_realizadas' => 'id_veiculo', 'veiculo_checklist_itens_servicos' => 'id_veiculo'] as $table => $key) {
                    foreach ($existing as $id) {
                        if (DB::table($table)->where($key, $id)->count() !== 3) {
                            throw new RuntimeException('Histórico demonstrativo alterado ou parcial; preservado sem sobrescrever.');
                        }
                    }
                }

                return ['veiculos' => 7, 'criados' => 0];
            }
            $supplier = $this->add('fornecedores', ['nome_fantasia' => 'Fornecedor fictício de frota', 'razao_social' => 'Oficina e Insumos Demonstração', 'cnpj' => '00.000.000/0000-00', 'email' => 'oficina@example.invalid', 'endereco' => 'Rua Fictícia', 'numero' => '100', 'cidade' => 'Cidade Demonstração', 'estado' => 'SP', 'status' => 'Ativo']);
            $fuel = DB::table('combustiveis')->where('nome', 'Diesel demonstrativo')->value('id') ?: $this->add('combustiveis', ['nome' => 'Diesel demonstrativo', 'ativo' => true, 'ordem' => 1, 'fator_fossil' => 2.603, 'fator_biogenico' => 2.431, 'perc_biogenico' => .15, 'perfil_emissao' => 'diesel', 'fonte_fatores' => config('frota_emissoes.fonte_fatores'), 'referencia_fatores' => config('frota_emissoes.referencia_fatores')]);
            $stockCategory = $this->add('estoque_categorias', ['nome' => 'Pneus e insumos demonstrativos', 'slug' => 'demo-frota-'.$this->company, 'ativo' => true]);
            $catalogue = [];
            foreach (['Caminhão', 'Van'] as $name) {
                $type = $this->add('tipos_veiculos', ['nome' => $name, 'codigo' => 'DEMO-'.($name === 'Van' ? 'VAN' : 'CAM')]);
                $category = $this->add('veiculo_categorias', ['nome_categoria' => $name.' demonstrativo', 'status_categoria' => 'Ativo']);
                $subcategory = $this->add('veiculo_subcategorias', ['id_categoria' => $category, 'nome_subcategoria' => 'Transporte de cargas', 'status_subcategoria' => 'Ativo']);
                $catalogue[$name] = [$type, $category, $subcategory];
            }
            // Nomes comerciais servem somente à apresentação; custos e especificações são fictícios.
            $fleet = [
                ['Ford', '608', 1986, 'Caminhão', 'caminhao_toco', 85000],
                ['Mercedes-Benz', 'Accelo', 2025, 'Caminhão', 'caminhao_toco', 320000],
                ['Volvo', 'VM', 2025, 'Caminhão', 'caminhao_truck', 560000],
                ['Mercedes-Benz', 'Atego', 2025, 'Caminhão', 'caminhao_truck', 490000],
                ['Renault', 'Master', 2025, 'Van', 'passeio_4x2', 255000],
                ['Fiat', 'Ducato', 2025, 'Van', 'passeio_4x2', 270000],
                ['Renault', 'Master Furgão', 2025, 'Van', 'passeio_4x2', 260000],
            ];
            foreach ($fleet as $index => [$brand, $model, $year, $kind, $layout, $price]) {
                $number = $index + 1;
                $branch = $branches[$index % 3];
                $driver = DB::table('funcionarios')->where('company_id', $this->company)->where('id_obra', $branch->id)->where('matricula', 'like', 'DEMO-%')->whereNull('deleted_at')->orderBy('id')->first();
                [$type, $category, $subcategory] = $catalogue[$kind];
                $brandId = DB::table('marca_maquinas')->where('company_id', $this->company)->where('marca', $brand)->value('id') ?: $this->add('marca_maquinas', ['marca' => $brand]);
                $this->add('modelo_maquinas', ['marca_id' => $brandId, 'modelo' => $model]);
                $v = Veiculo::create(['company_id' => $this->company, 'obra_id' => $branch->id, 'prefixo' => sprintf('DEMO-%02d', $number), 'placa' => sprintf('DEMO-%02d', $number), 'tipo' => (string) $type, 'id_categoria' => $category, 'id_subcategoria' => $subcategory, 'marca' => $brand, 'modelo' => $model, 'ano' => $year, 'tipo_km' => true, 'tipo_hr' => false, 'tipo_tempo' => true, 'id_combustivel_padrao' => $fuel, 'situacao' => 'Ativo', 'config_pneus' => $layout, 'valor_aquisicao' => $price, 'valor_residual' => $price * .1, 'vida_util_anos' => 5, 'metodo_depreciacao' => 'linear', 'data_aquisicao' => Carbon::today()->subMonthsNoOverflow(12)->toDateString(), 'quilometragem_inicial' => 10000, 'horimetro_inicial' => 300, 'nun_serie_chassi' => sprintf('DEMO-CHASSI-%02d', $number), 'renavam' => sprintf('DEMO-%02d', $number), 'observacao' => 'DADOS FICTÍCIOS. Veículo, valores, documentos e identificadores exclusivos para demonstração.', 'user_create' => self::AUDIT]);
                $pdf = FileUploadHelper::storeContents($this->pdf($v->prefixo), 'veiculos/'.$v->id.'/demonstracao', 'pdf');
                $image = FileUploadHelper::storeContents($this->image($v->prefixo, $kind), 'veiculos/'.$v->id.'/imagens', 'png');
                $v->update(['imagem' => $image]);
                $this->add('veiculo_imagens', ['veiculo_id' => $v->id, 'arquivo' => $image, 'descricao' => 'Ilustração demonstrativa — '.$kind, 'ordem' => 1]);
                $plan = $this->add('veiculo_preventivas', ['id_veiculo' => $v->id, 'nome_preventiva' => 'Plano preventivo '.$v->prefixo, 'tipo_veiculo' => (string) $type, 'situacao' => 'Ativo', 'tipo' => 'km', 'periodo' => 10000, 'alerta_venci' => 1500]);
                $v->update(['id_preventiva' => $plan]);
                $planItems = [];
                foreach (['Óleo e filtros', 'Freios e suspensão', 'Transmissão e arrefecimento'] as $item => $name) {
                    $planItems[] = $this->add('veiculo_preventivas_itens', ['id_preventiva' => $plan, 'id_veiculo' => $v->id, 'nome_servico' => $name, 'periodo_maq_vei' => ($item + 1) * 10000, 'periodo_mes' => ($item + 1) * 6, 'tipo_itens' => 'km', 'situacao' => 'Ativo', 'alerta_venci' => 1500, 'alert_venc_mes' => 1]);
                }
                $template = $this->add('veiculo_checklist', ['id_veiculo' => $v->id, 'nome_checklist' => 'Inspeção de saída '.$v->prefixo, 'situacao' => 'Ativo', 'versao' => 1]);
                $checkItems = [];
                foreach (['Freios e direção', 'Pneus e pressão', 'Luzes e sinalização', 'Níveis e vazamentos', 'Documentação e equipamentos'] as $item => $name) {
                    $checkItems[] = $this->add('veiculo_checklist_itens', ['id_checklist' => $template, 'id_veiculo' => $v->id, 'nome_servico' => $name, 'obrigatorio' => true, 'critico' => $item === 0, 'situacao' => 'Ativo', 'tipo_itens' => 'visual']);
                }
                for ($cycle = 0; $cycle < 3; $cycle++) {
                    $date = Carbon::today()->subDays(90 - $cycle * 30);
                    $km = 10000 + ($cycle + 1) * 10000;
                    $common = ['veiculo_id' => $v->id, 'id_obra' => $branch->id];
                    $this->add('veiculos_locacaos', $common + ['id_obraDestino' => $branch->id, 'id_funcionario' => $driver->id, 'id_funcionario_destino' => $driver->id, 'tipo_veiculo' => (string) $type, 'data_inicio' => $date->copy()->subDays(20)->toDateString(), 'data_prevista' => $date->copy()->subDays(2)->toDateString(), 'data_fim' => $date->copy()->subDays(2)->toDateString()]);
                    $reading = $this->add('veiculo_quilometragems', $common + ['id_funcionario' => $driver->id, 'quilometragem_atual' => $km - 10000, 'quilometragem_nova' => $km, 'data_quilometragem' => $date->copy()->subDay()->setTime(18, 0)->toDateTimeString()]);
                    $this->add('veiculo_horimetro', $common + ['id_funcionario' => $driver->id, 'horimetro_atual' => 300 + $cycle * 200, 'horimetro_novo' => 500 + $cycle * 200, 'data_horimetro' => $date->copy()->subDay()->toDateTimeString()]);
                    $diaryDate = $date->copy()->subDays(3);
                    $this->add('veiculos_diario_bordo', ['id_veiculo' => $v->id, 'id_obra' => $branch->id, 'id_local' => $v->prefixo.'-DIARIO-'.$cycle, 'ciclo_status' => 'FECHADO', 'data_cadastro' => $diaryDate->setTime(8, 0)->toDateTimeString(), 'horario_inicial' => $diaryDate->copy()->setTime(8, 0)->toDateTimeString(), 'horario_final' => $diaryDate->copy()->setTime(17, 0)->toDateTimeString(), 'horas_trabalhadas_minutos' => 540, 'km_anterior' => $km - 260, 'km_atual' => $km - 20, 'hr_anterior' => 490 + $cycle * 200, 'hr_atual' => 499 + $cycle * 200, 'responsavel' => $driver->nome, 'descricao_atividade' => 'Rota fictícia entre base e centro de distribuição. Entrega e coleta demonstrativas.', 'descricao_encerramento' => 'Retorno à filial, conferência concluída.']);
                    $litres = $kind === 'Van' ? 62 : 180;
                    $this->add('veiculo_abastecimentos', $common + ['id_funcionario' => $driver->id, 'id_combustivel' => $fuel, 'combustivel' => 'Diesel demonstrativo', 'fornecedor' => 'Fornecedor fictício de frota', 'data_abastecimento' => $date->copy()->subDays(5)->toDateTimeString(), 'km_anterior' => $km - ($kind === 'Van' ? 1150 : 980), 'km_atual' => $km - 500, 'tipo' => 'Completo', 'quantidade' => $litres, 'valor_do_litro' => 6.15, 'valor_total' => $litres * 6.15, 'arquivo_servidor' => $pdf]);
                    $this->add('veiculo_manutencaos', $common + ['id_usuario' => $driver->id, 'fornecedor_id' => $supplier, 'tipo' => 'Corretiva', 'valor_do_servico' => 450 + $cycle * 320 + $number * 25, 'quilometragem_atual' => $km, 'quilometragem_nova' => $km + 10000, 'data_de_execucao' => $date->toDateString(), 'data_previsao_termino' => $date->toDateString(), 'data_conclusao' => $date->toDateString(), 'data_de_vencimento' => $date->copy()->addDays(30)->toDateString(), 'descricao' => ['Substituição de lâmpadas e ajuste elétrico.', 'Reparo de vazamento no arrefecimento.', 'Troca de componente da suspensão.'][$cycle].' Registro fictício.', 'situacao' => 3, 'status' => 3, 'arquivo' => $pdf]);
                    $preventive = $this->add('veiculo_preventivas_itens_realizadas', ['id_veiculo' => $v->id, 'id_obra' => $branch->id, 'id_motorista' => $driver->id, 'id_preventiva' => $plan, 'fornecedor_id' => $supplier, 'tipo' => 'km', 'quilometragem_atual' => $km, 'quilometragem_nova' => $km + 10000, 'campo_calc_km' => ($cycle + 1) * 10000, 'campo_cal_mes' => ($cycle + 1) * 6, 'valor_do_servico' => 800 + $cycle * 200, 'valor_da_mao_obra' => 300, 'total_valor_servico' => 1100 + $cycle * 200, 'data_de_execucao' => $date->copy()->addDay()->toDateString(), 'data_previsao_termino' => $date->copy()->addDay()->toDateString(), 'data_conclusao' => $date->copy()->addDay()->toDateString(), 'data_de_vencimento' => $date->copy()->addMonths(6)->toDateString(), 'status_realizado' => '3', 'descricao' => 'Revisão programada demonstrativa com itens do plano verificados.', 'arquivo' => $pdf]);
                    foreach (array_slice($planItems, 0, $cycle + 1) as $itemId) {
                        $this->add('veiculo_preventivas_itens_servicos', ['id_manutencao' => $preventive, 'id_servico_preventiva' => $itemId, 'id_preventiva' => $plan, 'id_veiculo' => $v->id, 'nome_servico' => DB::table('veiculo_preventivas_itens')->where('id', $itemId)->value('nome_servico'), 'status' => 'sim', 'observacao' => 'Conferido em revisão fictícia.']);
                    }
                    $responses = array_map(fn ($id) => ['item_id' => $id, 'ok' => true, 'observacao' => 'Conferido — demonstração.'], $checkItems);
                    $submission = app(ChecklistSubmission::class)->prepareForTemplate($template, $v->id, $responses);
                    $local = $v->prefixo.'-CHECK-'.$cycle;
                    $this->add('veiculo_checklist_itens_servicos', ['id_veiculo' => $v->id, 'id_obra' => $branch->id, 'id_checklist' => $template, 'id_local' => $local, 'data_cadastro' => $diaryDate->toDateTimeString(), 'data_execucao' => $diaryDate->toDateTimeString(), 'status' => 'CONCLUIDO', 'status_ciclo' => 'FECHADO', 'tipo_checklist' => 'SAIDA', 'km_atual' => $km - 260, 'id_quilometragem' => $reading, 'responsavel' => $driver->nome, 'observacao_geral' => 'Inspeção demonstrativa antes da rota.'] + $submission);
                    foreach ($checkItems as $itemId) {
                        $this->add('veiculo_checklist_itens_realizados', ['id_veiculo' => $v->id, 'id_obra' => $branch->id, 'id_checklist' => $template, 'id_checklist_itens' => $itemId, 'id_checklist_realizado' => $local, 'id_local' => $local.'-'.$itemId, 'data_cadastro' => $diaryDate->toDateTimeString(), 'status' => 'sim', 'observacao' => 'Item conferido.']);
                    }
                    $calc = app(CalculadorDepreciacao::class);
                    $reference = Carbon::today()->startOfMonth()->subMonths(2 - $cycle);
                    $valuationDate = $reference->isSameMonth(Carbon::today()) ? Carbon::today() : $reference->copy()->endOfMonth();
                    $result = $calc->calcular($v, $valuationDate);
                    $this->add('veiculo_depreciacoes', ['veiculo_id' => $v->id, 'referencia_mes' => $calc->referenciaMes($reference), 'referencia_ano' => (string) $reference->year, 'origem' => 'calculado', 'metodo' => $result['metodo'], 'valor_base' => $result['valor_base'], 'valor_atual' => $result['valor_atual'], 'depreciacao_acumulada' => $result['depreciacao_acumulada'], 'memoria_calculo' => $result['memoria']]);
                }
                $this->documents($v, $type, $pdf, $number);
                $this->tyres($v, $supplier, $stockCategory, $kind);
            }

            return ['veiculos' => 7, 'criados' => 7];
        });
    }

    private function documents(Veiculo $v, int $type, string $pdf, int $number): void
    {
        $due = Carbon::today()->addDays([12, 28, 70, 120, 180, 240, 300][$number - 1]);
        $this->add('veiculo_ipvas', ['veiculo_id' => $v->id, 'referencia_ano' => (string) now()->year, 'valor' => 2200 + $number * 300, 'data_de_vencimento' => Carbon::today()->subMonths(2)->toDateString(), 'data_de_pagamento' => Carbon::today()->subMonths(2)->subDay()->toDateString(), 'nome_anexo_ipva' => $pdf, 'extensao' => 'pdf']);
        $this->add('veiculo_seguros', ['veiculo_id' => $v->id, 'nome_seguradora' => 'Seguradora Fictícia — Demonstração', 'carencia_inicial' => $due->copy()->subYear()->toDateString(), 'carencia_final' => $due->toDateString(), 'valor' => 3600 + $number * 240, 'arquivo' => $pdf]);
        foreach (['veiculos_docs_legais' => 'Licenciamento demonstrativo', 'veiculos_docs_tecnicos' => 'Laudo de inspeção demonstrativo'] as $table => $name) {
            $this->add($table, ['id_veiculo' => $v->id, 'id_tipo_veiculo' => $type, 'nome_documento' => $name, 'arquivo' => $pdf, 'data_documento' => $due->copy()->subYear()->toDateString(), 'data_validade' => $due->toDateString(), 'validade' => 365, 'status' => 'Ativo', 'obsoleto' => false]);
        }
        $this->add('veiculo_tacografos', ['veiculo_id' => $v->id, 'descricao' => 'Aferição fictícia — sem validade legal', 'data_da_emissao' => $due->copy()->subYear()->toDateString(), 'data_do_vencimento' => $due->toDateString(), 'observacao' => 'Exemplo de agenda de aferições.']);
    }

    private function tyres(Veiculo $v, int $supplier, int $category, string $kind): void
    {
        $positions = config('frota_pneus.layouts.'.$v->config_pneus.'.posicoes');
        $cost = $kind === 'Van' ? 720 : 1850;
        $measure = $kind === 'Van' ? '225/75 R16' : '275/80 R22.5';
        $product = $this->add('estoque_produtos', ['categoria_id' => $category, 'sku' => 'DEMO-C'.$this->company.'-'.$v->prefixo.'-PNEU', 'nome' => 'Pneu reserva '.$v->prefixo.' — '.$measure, 'marca' => 'Marca Fictícia', 'descricao' => 'Pneu fictício vinculado à frota demonstrativa.', 'unidade' => 'UN', 'tipo_item' => 'material', 'ativo' => true, 'fornecedor_padrao_id' => $supplier, 'valor_unitario' => $cost, 'valor_referencia' => $cost, 'valor_ultima_entrada' => $cost, 'estoque_minimo' => 2, 'estoque_maximo' => 12, 'origem' => 'manual']);
        $mountDate = Carbon::today()->subDays(115)->toDateString();
        $move = ['company_id' => $this->company, 'produto_id' => $product, 'obra_id' => $v->obra_id, 'fornecedor_id' => $supplier, 'valor_unitario' => $cost, 'data_movimento' => $mountDate, 'user_create' => self::AUDIT];
        Movimentacao::create($move + ['tipo' => 'ENTRADA', 'quantidade' => count($positions) + 3, 'valor_total' => (count($positions) + 3) * $cost, 'observacao' => 'Compra fictícia: pneus de montagem e três reservas.']);
        Movimentacao::create($move + ['tipo' => 'SAIDA', 'quantidade' => count($positions), 'valor_total' => count($positions) * $cost, 'observacao' => 'Montagem inicial no veículo '.$v->prefixo, 'retirante_funcionario_id' => DB::table('funcionarios')->where('company_id', $this->company)->where('id_obra', $v->obra_id)->where('matricula', 'like', 'DEMO-%')->value('id')]);
        foreach (array_merge(array_column($positions, 'codigo'), ['RES1', 'RES2', 'RES3']) as $index => $position) {
            $pneu = Pneu::create(['company_id' => $this->company, 'numero_fogo' => $v->prefixo.'-P'.sprintf('%02d', $index + 1), 'marca' => 'Marca Fictícia', 'modelo' => 'Rodoviário demonstrativo', 'medida' => $measure, 'desenho' => 'Misto', 'tipo' => 'novo', 'vida_atual' => 1, 'valor_compra' => $cost, 'data_compra' => $mountDate, 'fornecedor_id' => $supplier, 'situacao' => 'estoque', 'sulco_novo_mm' => 16, 'nota_fiscal' => 'DEMO-SEM-VALOR', 'user_create' => self::AUDIT]);
            $this->add('pneu_movimentacoes', ['pneu_id' => $pneu->id, 'tipo' => 'compra', 'data' => $mountDate, 'fornecedor_id' => $supplier, 'valor' => $cost, 'observacao' => 'Entrada fictícia; reserva vinculada ao prefixo '.$v->prefixo]);
            if (str_starts_with($position, 'RES')) {
                continue;
            }
            app(PneuOperationService::class)->montar($v, $pneu->id, $position, $mountDate, 10000, self::AUDIT);
            for ($cycle = 0; $cycle < 3; $cycle++) {
                app(PneuOperationService::class)->inspecionar($pneu, ['data' => Carbon::today()->subDays(90 - $cycle * 30)->toDateString(), 'sulco_mm' => 14 - $cycle * 1.5, 'pressao_psi' => $kind === 'Van' ? 65 : 110, 'medicao' => 20000 + $cycle * 10000, 'observacao' => 'Inspeção fictícia de pressão e desgaste.'], self::AUDIT);
            }
        }
    }

    private function add(string $table, array $data): int
    {
        $columns = $this->columns[$table] ??= Schema::getColumnListing($table);
        if (in_array('company_id', $columns)) {
            $data['company_id'] = $this->company;
        }
        if (in_array('user_create', $columns)) {
            $data['user_create'] ??= self::AUDIT;
        }
        foreach (['created_at', 'updated_at'] as $column) {
            if (in_array($column, $columns)) {
                $data[$column] = now()->toDateTimeString();
            }
        }
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            }
        }

        return DB::table($table)->insertGetId($data);
    }

    private function image(string $prefix, string $kind): string
    {
        $im = imagecreatetruecolor(960, 540);
        imagefill($im, 0, 0, imagecolorallocate($im, 241, 247, 254));
        $blue = imagecolorallocate($im, 21, 84, 190);
        $navy = imagecolorallocate($im, 23, 50, 77);
        imagestring($im, 5, 42, 35, $prefix.' | '.($kind === 'Van' ? 'VAN' : 'CAMINHAO').' FICTICIO', $navy);
        imagestring($im, 5, 42, 480, 'ILUSTRACAO DEMONSTRATIVA - SEM VINCULO COM VEICULO REAL', $navy);
        imagefilledrectangle($im, 160, 165, 590, 345, $blue);
        imagefilledpolygon($im, [600, 220, 720, 220, 800, 290, 800, 345, 600, 345], $blue);
        imagefilledpolygon($im, [620, 235, 710, 235, 765, 285, 620, 285], imagecolorallocate($im, 183, 220, 241));
        foreach ([260, 540, 725] as $x) {
            imagefilledellipse($im, $x, 350, 70, 70, $navy);
            imagefilledellipse($im, $x, 350, 34, 34, imagecolorallocate($im, 200, 211, 226));
        }
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);

        return $png;
    }

    private function pdf(string $prefix): string
    {
        $text = "BT /F1 22 Tf 50 750 Td (DEMONSTRACAO - SEM VALIDADE) Tj 0 -50 Td /F1 14 Tf (Veiculo ficticio: {$prefix}) Tj 0 -35 Td (Anexo de exemplo para apresentacao do sistema.) Tj 0 -30 Td (Nao e documento fiscal, apolice ou certificado real.) Tj ET";
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Length '.strlen($text)." >>\nstream\n".$text."\nendstream"];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
