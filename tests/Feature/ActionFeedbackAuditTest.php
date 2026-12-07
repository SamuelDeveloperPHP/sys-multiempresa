<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Frota\TiposVeiculo;
use App\Support\AuditRecorder;
use App\Support\RenderApplicationError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Frota\AdminFrotaTestCase;

class ActionFeedbackAuditTest extends AdminFrotaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Route::middleware('web')->group(function () {
            Route::get('/_test/feedback', fn () => \Inertia\Inertia::render('Admin/Frota/Tipos/Index', ['tipos' => ['data' => []], 'filtros' => []]));
            Route::post('/_test/tipos', function (Request $request) {
                TiposVeiculo::create($request->validate(['nome' => 'required|string']));
                return redirect('/_test/feedback')->with('success', 'Tipo cadastrado.');
            })->name('test.tipos.store');
            Route::put('/_test/tipos/{id}', function (Request $request, $id) {
                TiposVeiculo::findOrFail($id)->update($request->validate(['nome' => 'required|string']));
                return back()->with('success', 'Tipo atualizado.');
            })->name('test.tipos.update');
            Route::delete('/_test/tipos/{id}', function ($id) {
                TiposVeiculo::findOrFail($id)->delete();
                return back()->with('success', 'Tipo removido.');
            });
            Route::post('/_test/falha', fn () => throw new \RuntimeException('SQLSTATE senha=interna'));
            Route::get('/_test/proibido', fn () => abort(403));
        });
    }

    private function authenticate(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company, 'super_admin');
        $this->comContexto($user, $company);
    }

    public function test_create_update_delete_and_success_are_audited_with_correct_before_and_after(): void
    {
        $this->authenticate();
        $this->post('/_test/tipos', ['nome' => 'Van'])->assertRedirect('/_test/feedback')->assertSessionHas('success', 'Tipo cadastrado.');
        $model = TiposVeiculo::firstOrFail();
        $log = AuditLog::where('action', 'create')->where('model_type', TiposVeiculo::class)->firstOrFail();
        $this->assertSame($model->id, (int) $log->model_id);
        $this->assertSame('Van', $log->after['nome']);
        $this->assertSame($model->company_id, $log->company_id);
        $this->assertSame(auth()->id(), $log->user_id);
        $this->assertSame('test.tipos.store', $log->route_name);
        $this->put('/_test/tipos/'.$model->id, ['nome' => 'Caminhão'])->assertSessionHas('success', 'Tipo atualizado.');
        $log = AuditLog::where('action', 'update')->where('model_type', TiposVeiculo::class)->firstOrFail();
        $this->assertSame('Van', $log->before['nome']);
        $this->assertSame('Caminhão', $log->after['nome']);
        $this->delete('/_test/tipos/'.$model->id)->assertSessionHas('success', 'Tipo removido.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'delete', 'model_type' => TiposVeiculo::class, 'model_id' => $model->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'request_completed', 'route_name' => 'test.tipos.store']);
    }

    public function test_invalid_form_preserves_input_and_logs_failure_without_a_create_event(): void
    {
        $this->authenticate();
        $this->from('/_test/feedback')->post('/_test/tipos', ['nome' => '', 'outro' => 'preservado', 'user_password' => 'privado'])
            ->assertRedirect('/_test/feedback')->assertSessionHasErrors('nome')->assertSessionHasInput('outro', 'preservado')
            ->assertSessionMissing('_old_input.user_password');
        $this->assertDatabaseCount('tipos_veiculos', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'request_failed', 'route_name' => 'test.tipos.store']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'create', 'model_type' => TiposVeiculo::class]);
    }

    public function test_audit_storage_failure_is_logged_without_breaking_the_save(): void
    {
        $this->authenticate();
        Log::spy();
        AuditLog::creating(fn () => throw new \RuntimeException('audit unavailable'));
        $this->post('/_test/tipos', ['nome' => 'Van'])->assertRedirect('/_test/feedback');
        $this->assertDatabaseHas('tipos_veiculos', ['nome' => 'Van']);
        Log::shouldHaveReceived('error')->with('Falha ao gravar auditoria', \Mockery::type('array'))->atLeast()->once();
    }

    public function test_sensitive_values_are_recursively_redacted_and_model_argument_is_supported(): void
    {
        $this->authenticate();
        $model = TiposVeiculo::create(['nome' => 'Van']);
        log_activity('custom', ['after' => ['password' => 'abc', 'nome' => 'Van', 'config' => '{"api_key":"private","enabled":true}', 'nested' => ['token' => 'abc', 'cpf' => '123']]], $model);
        $log = AuditLog::where('action', 'custom')->firstOrFail();
        $this->assertSame($model->id, (int) $log->model_id);
        $this->assertSame('[oculto]', $log->after['password']);
        $this->assertSame('[oculto]', $log->after['nested']['token']);
        $this->assertSame('[oculto]', $log->after['nested']['cpf']);
        $this->assertSame('Van', $log->after['nome']);
        $this->assertSame(['api_key' => '[oculto]', 'enabled' => true], json_decode($log->after['config'], true));
    }

    public function test_audited_model_change_rolls_back_with_the_business_transaction(): void
    {
        $this->authenticate();
        request()->setMethod('POST');
        try {
            DB::transaction(function () {
                TiposVeiculo::create(['nome' => 'Rollback']);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }
        $this->assertDatabaseMissing('tipos_veiculos', ['nome' => 'Rollback']);
        $this->assertDatabaseMissing('audit_logs', ['model_type' => TiposVeiculo::class]);
    }

    public function test_error_pages_keep_status_and_do_not_expose_exception_details(): void
    {
        $this->get('/_test/proibido')->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 403));
        $this->get('/_test/inexistente')->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('Error')->where('status', 404));
        $this->post('/_test/falha', [], ['X-Inertia' => 'true', 'Referer' => url('/_test/feedback')])
            ->assertRedirect('/_test/feedback')->assertSessionHas('error');
        $this->postJson('/_test/falha')->assertStatus(500)->assertJsonPath('message', 'Não foi possível concluir a solicitação. Tente novamente em instantes.')->assertDontSee('SQLSTATE');
    }

    public function test_session_expiration_keeps_json_contract_and_displays_warning_for_web(): void
    {
        $renderer = new RenderApplicationError;
        $response = $renderer(response('', 419), new \RuntimeException, Request::create('/salvar', 'POST', server: ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(419, $response->getStatusCode());
        $this->assertStringContainsString('message', $response->getContent());
        $this->authenticate();
        Route::post('/_test/expirou', fn () => abort(419))->middleware('web');
        $this->from('/_test/feedback')->post('/_test/expirou')->assertRedirect('/_test/feedback')->assertSessionHas('warning');
    }

    public function test_flash_success_error_warning_and_info_are_shared(): void
    {
        $this->authenticate();
        $this->withSession(['success' => 'Salvo', 'error' => 'Falhou', 'warning' => 'Atenção', 'info' => 'Aviso'])
            ->get('/_test/feedback')->assertInertia(fn (Assert $page) => $page
                ->where('flash.success', 'Salvo')->where('flash.error', 'Falhou')->where('flash.warning', 'Atenção')->where('flash.info', 'Aviso'));
    }
}
