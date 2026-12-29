<?php
namespace Tests\Feature;

use App\Models\{UnidadControlCalidad, User};
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class CalidadCompletarRevisionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->string('estado');$t->string('chasis');$t->integer('calidad_revision_id')->nullable();$t->dateTime('calidad_fijada_at')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('unidad_produccion_id')->nullable();$t->integer('plan_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->dateTime('fecha_inicio')->nullable();$t->dateTime('fecha_fin')->nullable();$t->timestamps();});
        Schema::create('controles_calidad',function($t){$t->id();$t->string('nombre');});
        Schema::create('unidad_controles_calidad',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_calidad_id');$t->integer('etapa_produccion_id');$t->text('definicion')->nullable();$t->string('resultado');$t->text('valor')->nullable();$t->text('observaciones')->nullable();$t->string('operario')->nullable();$t->string('instrumento')->nullable();$t->string('criterio_medicion')->nullable();$t->string('evidencia_path')->nullable();$t->integer('user_id')->nullable();$t->dateTime('fecha_control')->nullable();$t->timestamps();});
        Schema::create('calidad_respuestas_historial',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_unidad_id')->nullable();$t->string('responsable');$t->text('motivo');$t->text('anterior');$t->text('nuevo');$t->timestamps();});
        Schema::create('calidad_documentos',function($t){$t->id();$t->integer('familia_id');$t->string('codigo');$t->string('nombre');});
        Schema::create('calidad_revisiones',function($t){$t->id();$t->integer('documento_id');$t->string('estado');$t->string('revision')->nullable();$t->text('contenido');$t->string('aprobado_por')->nullable();$t->date('vigente_desde')->nullable();$t->timestamps();});
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->string('nombre');$t->integer('familia_id');});
        DB::connection('cotizador')->table('productos')->insert(['id'=>7,'nombre'=>'ATF 26000','familia_id'=>2]);
        DB::table('planes_produccion')->insert(['id'=>8,'numero'=>1009,'estado'=>'abierto']);
        DB::table('plan_productos')->insert(['id'=>9,'plan_produccion_id'=>8,'producto_id'=>7]);
        DB::table('unidades_produccion')->insert(['id'=>27,'plan_producto_id'=>9,'estado'=>'planificada','chasis'=>'20465','calidad_fijada_at'=>'2026-10-30 23:08:19']);
        DB::table('etapas_produccion')->insert([['id'=>1,'codigo'=>'ARMADO','nombre'=>'Armado','alcance'=>'unidad','orden'=>1,'activo'=>true],['id'=>2,'codigo'=>'PINTURA','nombre'=>'Pintura','alcance'=>'unidad','orden'=>2,'activo'=>true]]);
        foreach ([1,2,3,4] as $id) DB::table('controles_calidad')->insert(['id'=>$id,'nombre'=>'Control '.$id]);
        // Configuración anterior: control 1 ya registrado, control 2 pendiente vacío que la revisión nueva ya no incluye.
        UnidadControlCalidad::create(['unidad_produccion_id'=>27,'control_calidad_id'=>1,'etapa_produccion_id'=>1,'resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 5','definicion'=>json_encode(['nombre'=>'Soldadura vieja','obligatorio'=>true,'seccion'=>''])]);
        UnidadControlCalidad::create(['unidad_produccion_id'=>27,'control_calidad_id'=>2,'etapa_produccion_id'=>1,'resultado'=>'pendiente','definicion'=>json_encode(['nombre'=>'Control retirado','obligatorio'=>true,'seccion'=>''])]);
        $items=[
            ['control_id'=>1,'etapa_id'=>1,'nombre'=>'Soldadura nueva','obligatorio'=>true,'seccion'=>'Chasis'],
            ['control_id'=>3,'etapa_id'=>1,'nombre'=>'Medida largueros','obligatorio'=>true,'seccion'=>'Chasis'],
            ['control_id'=>4,'etapa_id'=>2,'nombre'=>'Espesor pintura','obligatorio'=>true,'seccion'=>'Pintura','activo'=>false],
        ];
        DB::table('calidad_documentos')->insert(['id'=>1,'familia_id'=>2,'codigo'=>'R.07.00.76','nombre'=>'Planilla de autocontrol Fertilizante']);
        DB::table('calidad_revisiones')->insert(['id'=>3,'documento_id'=>1,'estado'=>'vigente','revision'=>'R.07.00.76','contenido'=>json_encode(['imagenes'=>[],'items'=>$items]),'aprobado_por'=>'Calidad','vigente_desde'=>'2026-10-30']);
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Usuario de calidad','activo'=>true]);$this->actingAs($this->conSectores($user));
    }

    private function pantalla(): string {return route('planes.productos.unidades.calidad',[8,9,27]);}
    private function completar(array $datos=['confirmar'=>1]) {return $this->from($this->pantalla())->post(route('calidad.documentos.adoptar',27),$datos);}

    public function test_pantalla_ofrece_completar_cuando_hay_controles_registrados(): void
    {
        $this->get($this->pantalla())->assertOk()->assertSee('Completar con la revisión vigente')->assertSee('Tiene 1 control registrado');
    }

    public function test_completa_conservando_registrados_y_agrega_los_faltantes(): void
    {
        $this->completar()->assertRedirect($this->pantalla())->assertSessionHas('success',fn($m)=>str_contains($m,'1 controles agregados') && str_contains($m,'1 registrados conservados'));
        $filas=UnidadControlCalidad::where('unidad_produccion_id',27)->get()->keyBy('control_calidad_id');
        $this->assertEqualsCanonicalizing([1,3],$filas->keys()->all());
        $this->assertSame('aprobado',$filas[1]->resultado);
        $this->assertSame('Soldadura vieja',json_decode($filas[1]->definicion,true)['nombre']);
        $this->assertSame('pendiente',$filas[3]->resultado);
        $this->assertSame('Medida largueros',json_decode($filas[3]->definicion,true)['nombre']);
        $u=DB::table('unidades_produccion')->find(27);
        $this->assertSame(3,(int)$u->calidad_revision_id);
        $this->assertSame(1,DB::table('calidad_respuestas_historial')->where('unidad_produccion_id',27)->count());
        $this->get($this->pantalla())->assertOk()->assertDontSee('Completar con la revisión vigente')->assertSee('Revisión R.07.00.76');
    }

    public function test_sin_registros_actualiza_pendientes_a_la_definicion_vigente(): void
    {
        UnidadControlCalidad::where('control_calidad_id',1)->update(['resultado'=>'pendiente','fecha_control'=>null,'operario'=>null]);
        $this->get($this->pantalla())->assertSee('Aplicar revisión vigente');
        $this->completar()->assertSessionHas('success');
        $this->assertSame('Soldadura nueva',json_decode(UnidadControlCalidad::where('control_calidad_id',1)->value('definicion'),true)['nombre']);
    }

    public function test_rechazos_vuelven_con_mensaje_y_sin_cambios(): void
    {
        $this->completar([])->assertRedirect($this->pantalla())->assertSessionHasErrors('confirmar');
        DB::table('unidades_produccion')->where('id',27)->update(['estado'=>'entregada']);
        $this->completar()->assertRedirect($this->pantalla())->assertSessionHas('error');
        $this->assertSame(2,UnidadControlCalidad::where('unidad_produccion_id',27)->count());
        $this->assertNull(DB::table('unidades_produccion')->find(27)->calidad_revision_id);
    }
}
