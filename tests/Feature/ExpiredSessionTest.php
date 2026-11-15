<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\{Auth, Route};
use Tests\TestCase;

class EnforceCsrfForExpiredSessionTest extends ValidateCsrfToken
{
    protected function runningUnitTests() { return false; }
}

class ExpiredSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array', 'cache.default'=>'array']);
        Route::middleware(['web', EnforceCsrfForExpiredSessionTest::class])->post('/_test/session-form', fn () => response('operacion-ejecutada'));
    }

    public function test_formulario_vencido_redirige_a_login_sin_ejecutar_operacion(): void
    {
        $response=$this->withSession(['_token'=>'vigente','dato_anterior'=>'descartar'])
            ->post('/_test/session-form', ['_token'=>'vencido','password'=>'no-conservar']);
        $response->assertStatus(303)->assertRedirect(route('login'))->assertSessionHas('session_expired')
            ->assertSessionMissing('dato_anterior')->assertSessionMissing('_old_input')->assertDontSee('operacion-ejecutada');
        $this->assertNotSame('vigente', session()->token());
        $this->get(route('login'))->assertOk()->assertSee('La sesión o el formulario venció.');
    }

    public function test_csrf_vencido_cierra_sesion_para_evitar_rebote_desde_login(): void
    {
        $user=new User; $user->forceFill(['id'=>14,'name'=>'Prueba']);
        $this->actingAs($user);
        $this->withSession(['_token'=>'vigente'])->post('/_test/session-form',['_token'=>'vencido'])
            ->assertStatus(303)->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get(route('login'))->assertOk();
    }

    public function test_formulario_valido_continua_sin_redireccion(): void
    {
        $this->withSession(['_token'=>'vigente'])->post('/_test/session-form',['_token'=>'vigente'])
            ->assertOk()->assertSee('operacion-ejecutada')->assertSessionMissing('session_expired');
    }

    public function test_solicitud_json_conserva_419_en_lugar_de_devolver_html(): void
    {
        $this->withSession(['_token'=>'vigente'])->postJson('/_test/session-form',['_token'=>'vencido'])
            ->assertStatus(419)->assertJsonStructure(['message'])->assertSessionMissing('session_expired');
    }
}
