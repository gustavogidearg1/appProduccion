<?php

namespace Tests\Feature;

use App\Models\{AvanceProduccion, PlanProduccion, User};
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class PlanificacionMultipleTest extends TestCase
{
    private User $usuario;
    private PlanProduccion $plan;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver'=>'sqlite', 'database'=>':memory:', 'foreign_key_constraints'=>true]]);
        DB::purge('sqlite');
        Schema::create('planes_produccion', function ($t) { $t->id(); $t->integer('numero'); $t->string('estado'); $t->timestamps(); });
        Schema::create('etapas_produccion', function ($t) { $t->id(); $t->string('codigo'); $t->string('nombre'); $t->integer('orden'); $t->string('alcance'); $t->boolean('activo'); });
        Schema::create('avances_produccion', function ($t) {
            $t->id(); $t->integer('plan_produccion_id')->nullable(); $t->integer('unidad_produccion_id')->nullable(); $t->integer('etapa_id');
            $t->string('estado'); $t->dateTime('fecha_inicio_planificada')->nullable(); $t->dateTime('fecha_fin_planificada')->nullable();
            $t->dateTime('fecha_inicio')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->integer('iniciado_por')->nullable(); $t->integer('finalizado_por')->nullable();
            $t->text('observaciones')->nullable(); $t->timestamps();
        });
        Schema::create('avances_plan_correcciones', function ($t) { $t->id(); $t->integer('plan_produccion_id'); $t->integer('etapa_id'); $t->timestamps(); });
        $this->usuario = \Mockery::mock(User::class)->makePartial();
        $this->usuario->setRawAttributes(['id'=>1, 'activo'=>true, 'name'=>'Planificador']);
        $this->usuario->shouldReceive('administraAvancesGlobales')->andReturn(true)->byDefault();
        $this->usuario->shouldReceive('puedeOperarEtapaGlobal')->andReturn(true)->byDefault();
        $this->actingAs($this->usuario);
        $this->plan = PlanProduccion::create(['numero'=>1005, 'estado'=>'abierto']);
        DB::table('etapas_produccion')->insert([
            ['id'=>1, 'codigo'=>'CORTE', 'nombre'=>'Corte', 'orden'=>1, 'alcance'=>'plan', 'activo'=>true],
            ['id'=>2, 'codigo'=>'PLEGADO', 'nombre'=>'Plegado', 'orden'=>2, 'alcance'=>'plan', 'activo'=>true],
            ['id'=>3, 'codigo'=>'PINTURA', 'nombre'=>'Pintura', 'orden'=>3, 'alcance'=>'unidad', 'activo'=>true],
            ['id'=>4, 'codigo'=>'PRUEBA', 'nombre'=>'Inactiva', 'orden'=>4, 'alcance'=>'plan', 'activo'=>false],
        ]);
    }

    private function fila(?string $inicio, ?string $fin, ?string $originalInicio=null, ?string $originalFin=null): array
    {
        return ['fecha_inicio_planificada'=>$inicio, 'fecha_fin_planificada'=>$fin, 'inicio_original'=>$originalInicio, 'fin_original'=>$originalFin];
    }

    private function guardar(array $filas)
    {
        return $this->from(route('planes.avances', $this->plan).'?etapas=todas')->put(route('planes.avances.planificacion', $this->plan), ['etapas'=>$filas]);
    }

    public function test_guarda_varias_etapas_sin_cambiar_reales_estado_ni_otros_planes_o_unidades(): void
    {
        $avance = AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id, 'etapa_id'=>1, 'estado'=>'en_proceso', 'fecha_inicio'=>'2026-11-20', 'iniciado_por'=>7, 'observaciones'=>'Conservar']);
        $otro = AvanceProduccion::create(['plan_produccion_id'=>99, 'etapa_id'=>1, 'estado'=>'pendiente']);
        $unidad = AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id, 'unidad_produccion_id'=>8, 'etapa_id'=>1, 'estado'=>'pendiente']);
        $this->guardar([1=>$this->fila('2026-12-01','2026-12-10'), 2=>$this->fila('2026-12-10','2026-12-20')])->assertRedirect(route('planes.avances', $this->plan).'?etapas=todas')->assertSessionHas('success');
        $avance->refresh();
        $this->assertSame('2026-12-01', $avance->fecha_inicio_planificada->format('Y-m-d'));
        $this->assertSame('2026-12-10', $avance->fecha_fin_planificada->format('Y-m-d'));
        $this->assertSame('en_proceso', $avance->estado);
        $this->assertSame('2026-11-20', $avance->fecha_inicio->format('Y-m-d'));
        $this->assertSame(7, $avance->iniciado_por);
        $this->assertSame('Conservar', $avance->observaciones);
        $nuevo = AvanceProduccion::where('etapa_id',2)->firstOrFail();
        $this->assertSame('pendiente', $nuevo->estado);
        $this->assertNull($nuevo->fecha_inicio);
        $this->assertSame('2026-12-20', $nuevo->fecha_fin_planificada->format('Y-m-d'));
        $this->assertNull($otro->fresh()->fecha_inicio_planificada);
        $this->assertNull($unidad->fresh()->fecha_inicio_planificada);
    }

    public function test_una_fecha_invalida_no_guarda_ninguna_y_recupera_los_datos(): void
    {
        $this->guardar([1=>$this->fila('2026-12-01','2026-12-10'), 2=>$this->fila('2026-12-20','2026-12-10')])
            ->assertSessionHasErrors('etapas.2.fecha_fin_planificada')->assertSessionHasInput('etapas.1.fecha_inicio_planificada','2026-12-01');
        $this->assertSame(0, AvanceProduccion::count());
        $this->guardar([1=>$this->fila('2026-02-30',null)])->assertSessionHasErrors('etapas.1.fecha_inicio_planificada');
        $this->assertSame(0, AvanceProduccion::count());
    }

    public function test_conflicto_con_otro_usuario_cancela_el_grupo_completo(): void
    {
        AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id,'etapa_id'=>2,'estado'=>'pendiente','fecha_inicio_planificada'=>'2026-12-15']);
        $this->guardar([1=>$this->fila('2026-12-01','2026-12-10'), 2=>$this->fila('2026-12-20','2026-12-25')])->assertSessionHasErrors('etapas');
        $this->assertSame(1, AvanceProduccion::count());
        $this->assertSame('2026-12-15', AvanceProduccion::first()->fecha_inicio_planificada->format('Y-m-d'));
    }

    public function test_ignora_filas_sin_cambios_y_etapas_no_enviadas_incluso_si_otro_usuario_las_cambio(): void
    {
        $a = AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id,'etapa_id'=>2,'estado'=>'completada','fecha_inicio_planificada'=>'2026-12-15']);
        $fechaActualizacion = $a->getRawOriginal('updated_at');
        $this->guardar([1=>$this->fila(null,null),2=>$this->fila(null,null)])->assertSessionHasNoErrors();
        $this->assertSame(1, AvanceProduccion::count());
        $this->assertSame($fechaActualizacion, $a->fresh()->getRawOriginal('updated_at'));
        $this->guardar([1=>$this->fila('2026-12-01',null)])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-15', $a->fresh()->fecha_inicio_planificada->format('Y-m-d'));
    }

    public function test_permite_borrar_fechas_y_reenviar_no_duplica(): void
    {
        $a = AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id,'etapa_id'=>1,'estado'=>'completada','fecha_inicio_planificada'=>'2026-12-01','fecha_fin_planificada'=>'2026-12-10']);
        $this->guardar([1=>$this->fila(null,null,'2026-12-01','2026-12-10')])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->fecha_inicio_planificada);
        $this->assertSame('completada',$a->fresh()->estado);
        $this->guardar([1=>$this->fila(null,null,'2026-12-01','2026-12-10')])->assertSessionHasErrors('etapas');
        $this->assertSame(1,AvanceProduccion::count());
    }

    public function test_rechaza_etapas_de_unidad_inactivas_o_inexistentes_y_claves_invalidas(): void
    {
        foreach ([3,4,999,'incorrecta'] as $id) {
            $this->guardar([$id=>$this->fila('2026-12-01',null)])->assertSessionHasErrors('etapas');
        }
        $this->assertSame(0,AvanceProduccion::count());
    }

    public function test_respeta_permiso_y_plan_anulado(): void
    {
        $this->usuario->shouldReceive('administraAvancesGlobales')->andReturn(false, true);
        $this->guardar([1=>$this->fila('2026-12-01',null)])->assertForbidden();
        $this->plan->update(['estado'=>'cancelado']);
        $this->guardar([1=>$this->fila('2026-12-01',null)])->assertStatus(422);
        $this->assertSame(0, AvanceProduccion::count());
    }

    public function test_duplicados_no_se_sobrescriben_y_los_invitados_deben_iniciar_sesion(): void
    {
        foreach ([1,2] as $n) AvanceProduccion::create(['plan_produccion_id'=>$this->plan->id,'etapa_id'=>1,'estado'=>'pendiente']);
        $this->guardar([1=>$this->fila('2026-12-01',null),2=>$this->fila('2026-12-10',null)])->assertSessionHasErrors('etapas');
        $this->assertSame(2,AvanceProduccion::count());
        $this->assertSame(0,AvanceProduccion::whereNotNull('fecha_inicio_planificada')->count());
        auth()->forgetGuards();
        $this->put(route('planes.avances.planificacion',$this->plan), ['etapas'=>[1=>$this->fila('2026-12-01',null)]])->assertRedirect(route('login'));
    }

    public function test_pantalla_muestra_un_boton_y_recupera_fechas_de_todas_las_filas(): void
    {
        $this->withSession(['_old_input'=>['etapas'=>[1=>$this->fila('2026-12-01','2026-12-10')]]])
            ->get(route('planes.avances', $this->plan))->assertOk()->assertSee('Guardar toda la planificacion')
            ->assertSee('value="2026-12-01"', false)->assertSee('name="etapas[2][fecha_fin_planificada]"', false)
            ->assertSee('Guardar fechas reales')->assertDontSee('Guardar planificación');
    }
}
