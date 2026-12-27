<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEvento;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoManutencao;
use App\Models\Module;
use App\Models\Obra;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/** Gravidade, prazo, responsável, histórico e a ligação do defeito com a manutenção. */
class Defeitos3DTratamentoTest extends IsolamentoTestCase
{
    private const URL = '/admin/frota/defeitos-3d';

    private Company $empresa;
    private Company $outra;
    private User $gestor;
    private Veiculo $veiculo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 12:00:00');
        [$this->empresa, $this->gestor, $this->outra] = $this->duasEmpresas();
        $this->liberar($this->gestor, $this->empresa);
        $this->liberar($this->gestor, $this->empresa, self::TODAS_AS_HABILIDADES, 'frota'); // a manutenção é do módulo Frota
        $this->veiculo = $this->criarVeiculo($this->empresa);
    }

    public function test_prazo_segue_a_gravidade_e_a_regra_da_empresa(): void
    {
        $this->assertSame(['alta', '2026-12-13 12:00:00'], $this->prazo($this->novo('alta')));
        $this->assertSame(['media', '2026-12-17 12:00:00'], $this->prazo($this->novo(null)));

        $regra = ['horas_critica' => 4, 'horas_alta' => 24, 'horas_media' => 48, 'horas_baixa' => 240];
        $this->entrar()->put(self::URL.'/prazos', ['horas_alta' => 2] + $regra)->assertSessionHasErrors('prazos');
        $this->entrar()->put(self::URL.'/prazos', $regra)->assertSessionHas('success');
        $id = $this->novo('critica');
        $this->assertSame(['critica', '2026-12-10 16:00:00'], $this->prazo($id));

        // Mudar a gravidade refaz o prazo desde o registro; prazo escolhido por alguém fica.
        $this->travel(1)->hours();
        $this->mudar($id, ['gravidade' => 'media'])->assertOk();
        $this->assertSame(['media', '2026-12-12 12:00:00'], $this->prazo($id));
        $this->mudar($id, ['prazo_em' => '2026-12-20T15:00:00Z'])->assertStatus(422);
        $this->mudar($id, ['prazo_em' => '2026-12-01T15:00:00Z', 'texto' => 'Peça'])->assertStatus(422);
        $this->mudar($id, ['prazo_em' => '2026-12-20T15:00:00Z', 'texto' => 'Peça chega dia 19'])->assertOk();
        $this->mudar($id, ['gravidade' => 'baixa'])->assertOk();
        $this->assertSame(['baixa', '2026-12-20 15:00:00'], $this->prazo($id));
        $this->mudar($id, ['prazo_em' => null])->assertOk();
        $this->assertSame(['baixa', '2026-12-20 12:00:00'], $this->prazo($id));

        // A regra é de cada empresa.
        $vizinho = $this->criarUsuario($this->outra);
        $this->liberar($vizinho, $this->outra);
        $this->comContexto($vizinho, $this->outra)->get(self::URL)->assertInertia(fn ($p) => $p->where('prazos.critica', 24)->etc());
    }

    public function test_situacao_exige_motivo_e_so_muda_pelo_caminho_permitido(): void
    {
        $id = $this->novo('alta');
        $this->mudar($id, ['status' => 'resolvido'])->assertStatus(422)->assertJsonPath('message', 'Conte o que foi feito para resolver.');
        $this->mudar($id, ['status' => 'em_andamento'])->assertOk();
        $this->travel(5)->hours();
        $this->mudar($id, ['status' => 'resolvido', 'texto' => 'Trocada a mangueira'])->assertOk();
        $d = $this->ler($id);
        $this->assertSame(['resolvido', 'Trocada a mangueira', '2026-12-10 17:00:00', $this->gestor->id], [$d->status, $d->solucao, $d->encerrado_em->toDateTimeString(), $d->encerrado_por]);

        $this->mudar($id, ['status' => 'cancelado', 'texto' => 'x'])->assertStatus(422);
        $this->mudar($id, ['gravidade' => 'baixa'])->assertStatus(422)->assertJsonPath('message', 'Este defeito já foi encerrado. Reabra para alterar.');
        $this->mudar($id, ['status' => 'aberto'])->assertStatus(422);
        $this->travel(48)->hours();
        $this->mudar($id, ['status' => 'aberto', 'texto' => 'Voltou a vazar'])->assertOk();
        $d = $this->ler($id);
        $this->assertSame(['aberto', null, null, '2026-12-15 17:00:00'], [$d->status, $d->solucao, $d->encerrado_em, $d->prazo_em->toDateTimeString()]);

        $this->entrar()->postJson(self::URL."/{$id}/comentarios", ['texto' => 'Peça pedida ao fornecedor'])->assertCreated();
        $historico = $this->entrar()->getJson(self::URL."/{$id}")->assertOk()->json('eventos');
        $this->assertSame([
            ['comentario', null, null, 'Peça pedida ao fornecedor'],
            ['prazo', '2026-12-13T12:00:00+00:00', '2026-12-15T17:00:00+00:00', null],
            ['situacao', 'resolvido', 'aberto', 'Voltou a vazar'],
            ['situacao', 'em_andamento', 'resolvido', 'Trocada a mangueira'],
            ['situacao', 'aberto', 'em_andamento', null],
        ], array_map(fn ($e) => [$e['tipo'], $e['de'], $e['para'], $e['texto']], $historico));
        $this->assertSame([$this->gestor->name], array_values(array_unique(array_column($historico, 'ator'))));
        // Repetir a mesma situação não cria histórico.
        $this->mudar($id, ['status' => 'aberto', 'lido' => true])->assertOk();
        $this->assertSame(5, DefeitoEvento::withoutGlobalScopes()->count());
    }

    public function test_responsavel_precisa_poder_tratar_defeitos_na_empresa(): void
    {
        $id = $this->novo('alta');
        $mecanico = $this->criarUsuario($this->empresa);
        $leitor = $this->criarUsuario($this->empresa);
        $vizinho = $this->criarUsuario($this->outra);
        $this->liberar($mecanico, $this->empresa);
        $this->liberar($leitor, $this->empresa, ['list', 'view']);
        $this->liberar($vizinho, $this->outra);
        foreach ([$leitor, $vizinho] as $invalido) {
            $this->mudar($id, ['responsavel_id' => $invalido->id])->assertStatus(422);
        }
        $this->mudar($id, ['responsavel_id' => $mecanico->id])->assertOk();
        $this->novo('baixa');
        $ids = fn ($f) => collect($this->entrar()->getJson(self::URL.'?'.http_build_query($f))->assertOk()->json('defeitos'))->pluck('id')->all();
        $this->assertSame([$id], $ids(['responsavel' => $mecanico->id]));
        $this->assertSame([$id + 1], $ids(['responsavel' => 'ninguem']));
        $this->assertSame([], $ids(['responsavel' => 'eu']));
        $this->assertSame([$id], $ids(['gravidade' => 'alta']));
        $this->mudar($id, ['responsavel_id' => null])->assertOk();
        $this->assertNull($this->ler($id)->responsavel_id);
    }

    public function test_lista_comeca_pelo_que_vence_primeiro_e_conta_os_atrasados(): void
    {
        [$baixa, $critica, $media, $feito] = [$this->novo('baixa'), $this->novo('critica'), $this->novo('media'), $this->novo('critica')];
        $this->mudar($feito, ['status' => 'resolvido', 'texto' => 'Feito'])->assertOk();
        $this->travel(2)->days();
        $ids = fn ($q = '') => collect($this->entrar()->getJson(self::URL.$q)->json('defeitos'))->pluck('id')->all();
        $this->assertSame([$critica, $media, $baixa, $feito], $ids());
        $this->assertSame([$feito, $media, $critica, $baixa], $ids('?ordem=recentes'));
        $this->assertSame([$critica], $ids('?vencidos=1'));
        $this->entrar()->get(self::URL)->assertInertia(fn ($p) => $p->where('vencidos', 1)->where('defeitos.data.0.vencido', true)->where('defeitos.data.3.vencido', false)->etc());
    }

    public function test_defeitos_acompanham_a_manutencao(): void
    {
        [$a, $b] = [$this->novo('alta'), $this->novo('media')];
        $this->entrar()->post(self::URL."/{$a}/manutencao")->assertSessionHas('success');
        $m = VeiculoManutencao::withoutGlobalScopes()->sole();
        $this->assertSame([$m->id], array_column($this->entrar()->getJson(self::URL."/{$b}")->json('manutencoes'), 'id'));
        $this->entrar()->post(self::URL."/{$b}/manutencao/usar", ['manutencao_id' => $m->id])->assertSessionHas('success');
        $this->assertStringContainsString("Defeito 3D #{$b}", $m->fresh()->descricao);
        $this->mudar($a, ['status' => 'aberto'])->assertStatus(422);
        $situacoes = fn () => [$this->ler($a)->status, $this->ler($b)->status];
        $this->assertSame(['em_andamento', 'em_andamento'], $situacoes());

        // Concluir resolve os dois, com a data informada na manutenção.
        $this->travel(3)->days();
        $this->manutencao($m, 3, '2026-12-11');
        $this->assertSame(['resolvido', 'resolvido'], $situacoes());
        $this->assertSame(["Manutenção #{$m->id} concluída.", '2026-12-12 02:59:59'], [$this->ler($a)->solucao, $this->ler($a)->encerrado_em->toDateTimeString()]);
        // Voltar atrás na manutenção desfaz.
        $this->manutencao($m, 2);
        $this->assertSame(['em_andamento', 'em_andamento', null], [...$situacoes(), $this->ler($a)->encerrado_em]);

        // Cancelada: os defeitos voltam a aberto e podem ter outra. Retomada: volta a valer para quem ainda espera.
        $this->manutencao($m, 4);
        $this->assertSame(['aberto', 'aberto', null], [...$situacoes(), $this->ler($a)->manutencao_id]);
        $this->mudar($b, ['status' => 'cancelado', 'texto' => 'Era o mesmo defeito'])->assertOk();
        $this->manutencao($m, 1);
        $this->assertSame(['em_andamento', 'cancelado'], $situacoes());

        // Removida: não deixa o defeito preso.
        $this->entrar()->delete("/admin/frota/manutencoes/{$m->id}")->assertSessionHas('success');
        $this->assertSame(['aberto', null], [$this->ler($a)->status, $this->ler($a)->manutencao_id]);
        $this->entrar()->post(self::URL."/{$a}/manutencao")->assertSessionHas('success');
        $this->assertSame(2, DB::table('frota_defeito_manutencao')->where('defeito_id', $a)->count());
    }

    public function test_reabrir_um_defeito_resolvido_por_alguem_nao_mexe_na_manutencao(): void
    {
        $id = $this->novo('alta');
        $this->entrar()->post(self::URL."/{$id}/manutencao");
        $m = VeiculoManutencao::withoutGlobalScopes()->sole();
        $this->mudar($id, ['status' => 'resolvido', 'texto' => 'Resolvido no pátio'])->assertOk();
        $this->manutencao($m, 3);
        $this->manutencao($m, 1);
        $this->assertSame(['resolvido', 'Resolvido no pátio'], [$this->ler($id)->status, $this->ler($id)->solucao]);
        $this->mudar($id, ['status' => 'aberto', 'texto' => 'Voltou'])->assertOk();
        $this->assertNull($this->ler($id)->manutencao_id);
        $this->entrar()->post(self::URL."/{$id}/manutencao")->assertSessionHas('success');
    }

    public function test_manutencao_de_outro_veiculo_ou_empresa_nao_serve(): void
    {
        $id = $this->novo('alta');
        $doOutroVeiculo = $this->criarRegistro(VeiculoManutencao::class, $this->empresa, ['veiculo_id' => $this->criarVeiculo($this->empresa)->id, 'situacao' => 1]);
        $daVizinha = $this->criarRegistro(VeiculoManutencao::class, $this->outra, ['veiculo_id' => $this->criarVeiculo($this->outra)->id, 'situacao' => 1]);
        $concluida = $this->criarRegistro(VeiculoManutencao::class, $this->empresa, ['veiculo_id' => $this->veiculo->id, 'situacao' => 3]);
        foreach ([$doOutroVeiculo, $daVizinha, $concluida] as $m) {
            $this->entrar()->post(self::URL."/{$id}/manutencao/usar", ['manutencao_id' => $m->id])->assertSessionHas('error');
        }
        $this->assertNull($this->ler($id)->manutencao_id);
    }

    public function test_remover_a_manutencao_em_outra_filial_tambem_libera_o_defeito(): void
    {
        $filial = Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => 'Filial Norte']);
        $this->gestor->obras()->attach($filial->id);
        $id = $this->novo('alta');
        $this->entrar()->post(self::URL."/{$id}/manutencao");
        $m = VeiculoManutencao::withoutGlobalScopes()->sole();
        DB::table('veiculo_manutencaos')->where('id', $m->id)->update(['id_obra' => $filial->id]); // a manutenção ficou na filial, o veículo não
        $this->entrar()->withSession(['current_company_id' => $this->empresa->id, 'current_obra_id' => $filial->id])
            ->delete("/admin/frota/manutencoes/{$m->id}")->assertSessionHas('success');
        $this->assertSame(['aberto', null], [$this->ler($id)->status, $this->ler($id)->manutencao_id]);
    }

    public function test_quem_so_le_nao_trata_e_a_outra_empresa_nao_ve(): void
    {
        $id = $this->novo('alta');
        $leitor = $this->criarUsuario($this->empresa);
        $this->liberar($leitor, $this->empresa, ['list', 'view']);
        $this->comContexto($leitor, $this->empresa)->get(self::URL)->assertInertia(fn ($p) => $p->where('pode.tratar', false)->where('pode.registrar', false)->etc());
        $vizinho = $this->criarUsuario($this->outra);
        $this->liberar($vizinho, $this->outra);
        foreach ([[$leitor, $this->empresa, 403], [$vizinho, $this->outra, 404]] as [$quem, $onde, $codigo]) {
            $this->comContexto($quem, $onde)->patchJson(self::URL."/{$id}", ['status' => 'em_andamento'])->assertStatus($codigo);
            $this->comContexto($quem, $onde)->postJson(self::URL."/{$id}/comentarios", ['texto' => 'x'])->assertStatus($codigo);
            $this->comContexto($quem, $onde)->post(self::URL."/{$id}/manutencao/usar", ['manutencao_id' => 1])->assertStatus($codigo);
        }
        $this->comContexto($leitor, $this->empresa)->put(self::URL.'/prazos', [])->assertForbidden();
        $this->assertSame(['aberto', 0], [$this->ler($id)->status, DefeitoEvento::withoutGlobalScopes()->count()]);
    }

    public function test_app_manda_a_gravidade_e_mostra_ao_motorista_o_que_foi_feito(): void
    {
        $dados = ['veiculo_id' => $this->veiculo->id, 'tipo' => 'Vazamento', 'descricao' => 'Óleo no chão'];
        $enviar = fn ($extra) => $this->entrar()->postJson('/api/mobile/defeitos-3d', $dados + $extra + ['client_uuid' => (string) Str::uuid()]);
        $id = $enviar(['gravidade' => 'critica'])->assertCreated()->assertJsonPath('data.gravidade', 'critica')->json('data.id');
        $enviar([])->assertCreated()->assertJsonPath('data.gravidade', 'media'); // app ainda não atualizado
        $enviar(['gravidade' => 'enorme'])->assertStatus(422);
        $this->mudar($id, ['status' => 'resolvido', 'texto' => 'Trocado o retentor'])->assertOk();
        $lista = collect($this->entrar()->getJson("/api/mobile/veiculos/{$this->veiculo->id}/defeitos-3d")->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertSame(['resolvido', 'Trocado o retentor'], [$lista['status'], $lista['solucao']]);
    }

    // ---------------------------------------------------------------------

    private function entrar()
    {
        return $this->comContexto($this->gestor, $this->empresa);
    }

    private function novo(?string $gravidade): int
    {
        return $this->entrar()->postJson(self::URL, ['veiculo_id' => $this->veiculo->id, 'tipo' => 'Vazamento', 'descricao' => 'Óleo no chão', 'gravidade' => $gravidade])->assertCreated()->json('defeito.id');
    }

    private function mudar(int $id, array $dados)
    {
        return $this->entrar()->patchJson(self::URL."/{$id}", $dados);
    }

    private function manutencao(VeiculoManutencao $m, int $situacao, ?string $conclusao = null): void
    {
        $this->entrar()->put("/admin/frota/manutencoes/{$m->id}", ['situacao' => $situacao, 'data_conclusao' => $conclusao, 'descricao' => $m->fresh()->descricao])->assertSessionHas('success');
    }

    private function ler(int $id): Defeito
    {
        return Defeito::withoutGlobalScopes()->findOrFail($id);
    }

    private function prazo(int $id): array
    {
        return [$this->ler($id)->gravidade, $this->ler($id)->prazo_em->toDateTimeString()];
    }

    private function liberar(User $usuario, Company $empresa, array $habilidades = self::TODAS_AS_HABILIDADES, string $slug = 'frota.defeitos-3d'): void
    {
        $modulo = Module::firstOrCreate(['slug' => $slug], ['name' => $slug, 'route_name' => 'admin.'.$slug.'.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $empresa->id, 'module_id' => $modulo->id] + collect($habilidades)->mapWithKeys(fn ($h) => ["can_$h" => true])->all());
    }
}
