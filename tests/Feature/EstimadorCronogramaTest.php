<?php
namespace Tests\Feature;

use App\Models\{UnidadProduccion, User};
use App\Services\EstimadorEntrega;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class EstimadorCronogramaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');$t->date('fecha_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();$t->integer('prioridad')->default(0);$t->text('observaciones')->nullable();$t->timestamps();});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');$t->decimal('cantidad',10,2)->default(1);$t->text('observaciones')->nullable();$t->timestamps();});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->string('estado');$t->string('chasis')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('unidad_produccion_id')->nullable();$t->integer('plan_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->date('fecha_inicio')->nullable();$t->date('fecha_fin')->nullable();$t->date('fecha_inicio_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();$t->timestamps();});
        Schema::create('producto_plazos_entrega',function($t){$t->id();$t->integer('producto_id');$t->integer('etapa_id');$t->integer('dias_habiles');$t->boolean('desde_hoy')->default(false);$t->boolean('activo')->default(true);});
        Schema::create('calendario_no_laboral',function($t){$t->id();$t->date('desde');$t->date('hasta');$t->string('motivo')->nullable();$t->boolean('activo')->default(true);});
        Schema::create('demoras_produccion',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('unidad_produccion_id')->nullable();$t->integer('dias_habiles');$t->string('motivo');$t->dateTime('resuelta_at')->nullable();});
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->string('nombre');});
        DB::connection('cotizador')->table('productos')->insert(['id'=>7,'nombre'=>'ATF 26000']);
        DB::table('etapas_produccion')->insert([
            ['id'=>1,'codigo'=>'PLANIFICADO','nombre'=>'Planificado','alcance'=>'plan','orden'=>1,'activo'=>true],
            ['id'=>3,'codigo'=>'CORTE','nombre'=>'Corte','alcance'=>'plan','orden'=>3,'activo'=>true],
            ['id'=>8,'codigo'=>'PREPINTURA','nombre'=>'Prepintura','alcance'=>'plan','orden'=>8,'activo'=>true],
            ['id'=>10,'codigo'=>'SELLADO','nombre'=>'Sellado','alcance'=>'unidad','orden'=>10,'activo'=>true],
            ['id'=>11,'codigo'=>'FONDO','nombre'=>'Fondo','alcance'=>'unidad','orden'=>11,'activo'=>true],
        ]);
        foreach ([1=>35,3=>30,8=>5,10=>5,11=>4] as $etapa=>$dias) DB::table('producto_plazos_entrega')->insert(['producto_id'=>7,'etapa_id'=>$etapa,'dias_habiles'=>$dias,'desde_hoy'=>$etapa===11]);
        DB::table('planes_produccion')->insert(['id'=>471,'numero'=>1010,'estado'=>'abierto','fecha_planificada'=>'2027-02-15','fecha_fin_planificada'=>'2027-03-22']);
        DB::table('plan_productos')->insert(['id'=>511,'plan_produccion_id'=>471,'producto_id'=>7]);
        DB::table('unidades_produccion')->insert(['id'=>1,'plan_producto_id'=>511,'estado'=>'planificada','chasis'=>'20587']);
        foreach ([1=>['2027-02-15','2027-02-15'],3=>['2027-02-15','2027-02-26'],8=>['2027-03-22','2027-03-22']] as $etapa=>[$i,$f])
            DB::table('avances_produccion')->insert(['plan_produccion_id'=>471,'etapa_id'=>$etapa,'estado'=>'pendiente','fecha_inicio_planificada'=>$i,'fecha_fin_planificada'=>$f]);
    }

    private function estimar(): array {return (new EstimadorEntrega)->calcular(UnidadProduccion::find(1));}

    public function test_sin_avances_usa_el_cronograma_del_plan_y_el_plazo_de_prepintura(): void
    {
        $this->travelTo('2026-12-28 10:00:00');
        $e=$this->estimar();
        $this->assertSame('2027-03-29',$e['fecha']);
        $this->assertContains('Cronograma del plan: Prepintura planificada hasta 22/03/2027.',$e['explicacion']);
        $this->assertContains('Plazo desde Prepintura: 5 días hábiles restantes.',$e['explicacion']);
    }

    public function test_una_etapa_terminada_tarde_corre_la_entrega_por_el_atraso(): void
    {
        $this->travelTo('2027-03-04 10:00:00');
        DB::table('avances_produccion')->where('etapa_id',3)->update(['estado'=>'completada','fecha_inicio'=>'2027-02-15','fecha_fin'=>'2027-03-03']);
        $e=$this->estimar();
        // Corte planificado hasta el viernes 26/02 y terminado el miércoles 03/03: 3 días hábiles de atraso.
        $this->assertSame('2027-04-01',$e['fecha']);
        $this->assertTrue(collect($e['explicacion'])->contains(fn($l)=>str_starts_with($l,'Atraso real: 3 días hábiles (Corte terminó el 03/03/2027')));
    }

    public function test_etapas_pendientes_vencidas_no_cuentan_como_atraso_pero_en_proceso_si(): void
    {
        $this->travelTo('2027-03-01 10:00:00');
        $this->assertSame('2027-03-29',$this->estimar()['fecha']);
        DB::table('avances_produccion')->where('etapa_id',3)->update(['estado'=>'en_proceso','fecha_inicio'=>'2027-02-15']);
        // Corte sigue en proceso el lunes 01/03 y estaba planificado hasta el 26/02: 1 día hábil de atraso.
        $this->assertSame('2027-03-30',$this->estimar()['fecha']);
    }

    public function test_en_etapas_del_chasis_usa_el_plazo_y_respeta_desde_hoy(): void
    {
        $this->travelTo('2027-03-24 10:00:00');
        DB::table('avances_produccion')->insert(['unidad_produccion_id'=>1,'etapa_id'=>10,'estado'=>'completada','fecha_inicio'=>'2027-03-23','fecha_fin'=>'2027-03-23']);
        $this->assertSame('2027-03-30',$this->estimar()['fecha']);
        DB::table('avances_produccion')->insert(['unidad_produccion_id'=>1,'etapa_id'=>11,'estado'=>'en_proceso','fecha_inicio'=>'2027-03-24']);
        $e=$this->estimar();
        $this->assertSame('2027-03-30',$e['fecha']);
        $this->assertTrue(collect($e['explicacion'])->contains(fn($l)=>str_starts_with($l,'Modo desde hoy: 24/03/2027 + 4')));
        $this->travelTo('2027-03-26 10:00:00');
        $this->assertSame('2027-04-01',$this->estimar()['fecha']);
    }

    public function test_sin_cronograma_sigue_usando_la_tabla_de_plazos(): void
    {
        $this->travelTo('2026-12-28 10:00:00');
        DB::table('avances_produccion')->whereNull('unidad_produccion_id')->delete();
        $this->assertSame('2027-04-05',$this->estimar()['fecha']);
    }

    public function test_informe_del_plan_muestra_cronograma_unidades_entrega_y_calidad(): void
    {
        $this->travelTo('2027-03-04 10:00:00');
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Planificacion','activo'=>true]);$this->actingAs($this->conSectores($user));
        Schema::table('unidades_produccion',function($t){$t->integer('numero_unidad')->nullable();$t->integer('cliente_id')->nullable();$t->string('serie')->nullable();$t->string('color')->nullable();$t->integer('calidad_revision_id')->nullable();});
        Schema::table('avances_produccion',function($t){$t->string('modalidad_ejecucion')->nullable();});
        Schema::create('clientes',function($t){$t->id();$t->string('nombre');});
        Schema::create('venta_asignacions',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('venta_detalle_id');$t->string('estado');});
        Schema::create('controles_calidad',function($t){$t->id();$t->string('nombre');});
        Schema::create('unidad_controles_calidad',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_calidad_id');$t->integer('etapa_produccion_id');$t->text('definicion')->nullable();$t->string('resultado');$t->text('valor')->nullable();$t->text('observaciones')->nullable();$t->string('operario')->nullable();$t->dateTime('fecha_control')->nullable();$t->timestamps();});
        Schema::create('calidad_documentos',function($t){$t->id();$t->integer('familia_id');$t->string('codigo');$t->string('nombre');});
        Schema::create('calidad_revisiones',function($t){$t->id();$t->integer('documento_id');$t->string('estado');$t->string('revision')->nullable();$t->text('contenido')->nullable();});
        DB::table('etapas_produccion')->insert(['id'=>12,'codigo'=>'OK_CALIDAD','nombre'=>'OK Calidad','alcance'=>'unidad','orden'=>12,'activo'=>true]);
        DB::table('unidades_produccion')->where('id',1)->update(['numero_unidad'=>1]);
        DB::table('unidades_produccion')->insert(['id'=>2,'plan_producto_id'=>511,'estado'=>'planificada','chasis'=>'20588','numero_unidad'=>2]);
        DB::table('avances_produccion')->where('etapa_id',3)->update(['estado'=>'completada','fecha_inicio'=>'2027-02-15','fecha_fin'=>'2027-03-03']);
        DB::table('controles_calidad')->insert([['id'=>1,'nombre'=>'Soldadura'],['id'=>2,'nombre'=>'Medida']]);
        DB::table('unidad_controles_calidad')->insert([
            ['unidad_produccion_id'=>1,'control_calidad_id'=>1,'etapa_produccion_id'=>10,'resultado'=>'aprobado','fecha_control'=>'2027-03-03','operario'=>'Legajo 5','observaciones'=>null,'definicion'=>json_encode(['nombre'=>'Soldadura en el tubo','obligatorio'=>true])],
            ['unidad_produccion_id'=>1,'control_calidad_id'=>2,'etapa_produccion_id'=>10,'resultado'=>'observado','fecha_control'=>'2027-03-03','operario'=>null,'observaciones'=>'Largueros fuera de medida','definicion'=>json_encode(['nombre'=>'Medida de largueros','obligatorio'=>true])],
        ]);
        $this->get(route('planes.informe',471))->assertOk()
            ->assertSee('Informe del plan #1010')->assertSee('Imprimir / guardar PDF')
            ->assertSee('+3 días')                      // Corte: fin planificado 26/02, real 03/03
            ->assertSee('01/04/2027')                   // entrega estimada con el atraso
            ->assertSee('1 de 2 registrados',false)->assertSee('Largueros fuera de medida')
            ->assertSee('Sin controles asignados todavía')
            ->assertSee('Cronograma del plan: Prepintura planificada hasta 22/03/2027.')
            ->assertSee('23/03/2027')                   // Fondo: 22/03 + (5 - 4)
            ->assertSee('29/03/2027');                  // OK Calidad: fin previsto = fin de Prepintura 22/03 + 5 días hábiles
        $this->get(route('planes.informe',[471,'detalle'=>1]))->assertOk()->assertSee('Legajo 5')->assertSee('Ocultar detalle de controles');
    }

    public function test_editar_fechas_del_plan_corre_las_etapas_que_no_empezaron(): void
    {
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Planificacion','activo'=>true]);$this->actingAs($this->conSectores($user));
        DB::table('avances_produccion')->where('etapa_id',3)->update(['estado'=>'en_proceso','fecha_inicio'=>'2027-02-15']);
        $this->from('/planes/471/productos/511/unidades')->put(route('planes.fechas',471),['fecha_planificada'=>'2027-02-17','fecha_fin_planificada'=>'2027-03-24','correr_etapas'=>1])
            ->assertRedirect('/planes/471/productos/511/unidades')->assertSessionHas('success',fn($m)=>str_contains($m,'Se corrieron 2 etapas'));
        $plan=DB::table('planes_produccion')->find(471);
        $this->assertSame(['2027-02-17','2027-03-24'],[substr($plan->fecha_planificada,0,10),substr($plan->fecha_fin_planificada,0,10)]);
        $fechas=fn($etapa)=>array_map(fn($v)=>substr($v,0,10),(array)DB::table('avances_produccion')->where('etapa_id',$etapa)->first(['fecha_inicio_planificada','fecha_fin_planificada']));
        $this->assertSame(['fecha_inicio_planificada'=>'2027-02-17','fecha_fin_planificada'=>'2027-02-17'],$fechas(1));
        $this->assertSame(['fecha_inicio_planificada'=>'2027-03-24','fecha_fin_planificada'=>'2027-03-24'],$fechas(8));
        $this->assertSame(['fecha_inicio_planificada'=>'2027-02-15','fecha_fin_planificada'=>'2027-02-26'],$fechas(3));
        // Hacia atrás y sin correr etapas.
        $this->put(route('planes.fechas',471),['fecha_planificada'=>'2027-02-12','fecha_fin_planificada'=>'2027-03-19','correr_etapas'=>1]);
        $this->assertSame(['fecha_inicio_planificada'=>'2027-03-19','fecha_fin_planificada'=>'2027-03-19'],$fechas(8));
        $this->put(route('planes.fechas',471),['fecha_planificada'=>'2027-02-22','fecha_fin_planificada'=>'2027-03-29']);
        $this->assertSame(['fecha_inicio_planificada'=>'2027-03-19','fecha_fin_planificada'=>'2027-03-19'],$fechas(8));
        $this->put(route('planes.fechas',471),['fecha_planificada'=>'2027-03-01','fecha_fin_planificada'=>'2027-02-01'])->assertSessionHasErrors('fecha_fin_planificada');
        DB::table('planes_produccion')->where('id',471)->update(['estado'=>'cancelado']);
        $this->put(route('planes.fechas',471),['fecha_planificada'=>'2027-03-01'])->assertSessionHasErrors('fecha_planificada');
    }
}
