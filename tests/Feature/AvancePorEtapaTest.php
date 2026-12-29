<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class AvancePorEtapaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('users',fn($t)=>$t->id());
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');$t->date('fecha_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');$t->decimal('cantidad',10,2)->default(1);});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->string('estado');$t->string('chasis')->nullable();$t->integer('numero_unidad')->nullable();$t->integer('calidad_revision_id')->nullable();$t->dateTime('calidad_fijada_at')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('unidad_produccion_id')->nullable();$t->integer('plan_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->integer('iniciado_por')->nullable();$t->date('fecha_inicio')->nullable();$t->date('fecha_fin')->nullable();$t->integer('finalizado_por')->nullable();$t->timestamps();});
        Schema::create('entregas_unidad',function($t){$t->id();$t->integer('unidad_produccion_id');});
        (require base_path('database/migrations/2026_10_27_180000_create_avances_correcciones_table.php'))->up();
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->string('nombre');$t->integer('familia_id')->nullable();});
        DB::connection('cotizador')->table('productos')->insert([['id'=>1,'nombre'=>'Batea BV-7,5'],['id'=>2,'nombre'=>'ATF 26000']]);
        DB::table('etapas_produccion')->insert([
            ['id'=>1,'codigo'=>'PREPINTURA','nombre'=>'Prepintura','alcance'=>'unidad','orden'=>1,'activo'=>true],
            ['id'=>2,'codigo'=>'ESCORIADO','nombre'=>'Escoriado','alcance'=>'unidad','orden'=>2,'activo'=>true],
            ['id'=>3,'codigo'=>'LAVADO','nombre'=>'Lavado','alcance'=>'unidad','orden'=>3,'activo'=>true],
            ['id'=>9,'codigo'=>'CORTE','nombre'=>'Corte','alcance'=>'plan','orden'=>0,'activo'=>true],
        ]);
        DB::table('planes_produccion')->insert([['id'=>11,'numero'=>996,'estado'=>'abierto'],['id'=>12,'numero'=>1009,'estado'=>'abierto']]);
        DB::table('plan_productos')->insert([['id'=>14,'plan_produccion_id'=>11,'producto_id'=>1],['id'=>15,'plan_produccion_id'=>12,'producto_id'=>2]]);
        // 1: Prepintura completa -> listo. 2: sin Prepintura -> bloqueado. 3: Escoriado completo -> no aparece.
        // 4: entregada -> no aparece. 5: Escoriado en proceso -> listo, conserva su inicio. 6: otro plan, listo.
        foreach ([1=>'20501',2=>'20502',3=>'20503',4=>'20504',5=>'20505'] as $id=>$chasis) DB::table('unidades_produccion')->insert(['id'=>$id,'plan_producto_id'=>14,'estado'=>$id===4 ? 'entregada' : 'en_produccion','chasis'=>$chasis]);
        DB::table('unidades_produccion')->insert(['id'=>6,'plan_producto_id'=>15,'estado'=>'en_produccion','chasis'=>'20465']);
        foreach ([1,3,4,5,6] as $id) $this->avance($id,1,'completada','2026-12-08','2026-12-10');
        $this->avance(3,2,'completada','2026-12-11','2026-12-11');
        $this->avance(5,2,'en_proceso','2026-12-12',null);
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Carga de planta','activo'=>true]);$this->actingAs($this->conSectores($user));
    }

    private function avance(int $unidad,int $etapa,string $estado,?string $inicio,?string $fin): void
    {
        DB::table('avances_produccion')->insert(['unidad_produccion_id'=>$unidad,'etapa_id'=>$etapa,'estado'=>$estado,'fecha_inicio'=>$inicio,'fecha_fin'=>$fin]);
    }
    private function estado(int $unidad,int $etapa) {$a=DB::table('avances_produccion')->where('unidad_produccion_id',$unidad)->where('etapa_id',$etapa)->first();if($a){$a->fecha_inicio=$a->fecha_inicio ? substr($a->fecha_inicio,0,10) : null;$a->fecha_fin=$a->fecha_fin ? substr($a->fecha_fin,0,10) : null;}return $a;}
    private function guardar(array $datos) {return $this->from(route('avances.etapa',['etapa'=>2]))->post(route('avances.etapa.guardar'),$datos+['etapa_id'=>2]);}

    public function test_lista_listos_y_bloqueados_y_figura_en_el_menu(): void
    {
        $r=$this->get(route('avances.etapa',['etapa'=>2]))->assertOk()->assertSee('Avance por etapa')->assertSee('listos para cargar (3)');
        foreach (['20501','20505','20465'] as $chasis) $r->assertSee('value="'.DB::table('unidades_produccion')->where('chasis',$chasis)->value('id').'"',false);
        $r->assertSee('Todavía no se pueden cargar (1)')->assertSee('20502')->assertDontSee('20503')->assertDontSee('20504');
        $r->assertSee('En proceso desde 12/12/2026');
        $this->get(route('avances.etapa',['etapa'=>2,'numero_plan'=>1009]))->assertSee('listos para cargar (1)')->assertSee('20465')->assertDontSee('20501');
        $this->get(route('avances.etapa',['etapa_nombre'=>'Escoriado']))->assertSee('listos para cargar (3)');
        $this->get(route('avances.etapa',['etapa'=>9]))->assertSee('Elegí una etapa');
    }

    public function test_guarda_la_misma_fecha_en_varios_y_respeta_el_inicio_en_proceso(): void
    {
        $this->guardar(['fecha_inicio'=>'2026-12-15','fecha_fin'=>'2026-12-15','unidades'=>[1,5,6]])
            ->assertRedirect(route('avances.etapa',['etapa'=>2]))->assertSessionHas('success','Escoriado: 3 completados.');
        $this->assertSame(['completada','2026-12-15','2026-12-15'],array_values((array)collect($this->estado(1,2))->only(['estado','fecha_inicio','fecha_fin'])->all()));
        $this->assertSame('2026-12-12',$this->estado(5,2)->fecha_inicio);
        $this->assertSame('2026-12-15',$this->estado(5,2)->fecha_fin);
        $this->assertSame(3,DB::table('avances_correcciones')->where('motivo','Carga por etapa en grupo')->count());
        $this->get(route('avances.etapa',['etapa'=>3]))->assertSee('listos para cargar (4)');
    }

    public function test_solo_inicio_deja_en_proceso(): void
    {
        $this->guardar(['fecha_inicio'=>'2026-12-15','unidades'=>[1,5]])->assertSessionHas('success',fn($m)=>str_contains($m,'1 en proceso') && str_contains($m,'1 sin cambios'));
        $this->assertSame('en_proceso',$this->estado(1,2)->estado);
        $this->assertNull($this->estado(5,2)->fecha_fin);
    }

    public function test_si_un_chasis_no_cumple_no_se_guarda_ninguno(): void
    {
        $this->guardar(['fecha_inicio'=>'2026-12-15','fecha_fin'=>'2026-12-15','unidades'=>[1,2]])
            ->assertSessionHasErrors(['unidades'=>'Chasis 20502 (plan #996): Completa Prepintura antes de Escoriado. Puedes cargar ambas en este mismo formulario.']);
        $this->assertNull($this->estado(1,2));
        $this->guardar(['fecha_inicio'=>'2026-12-09','fecha_fin'=>'2026-12-09','unidades'=>[1,6]])->assertSessionHasErrors('unidades');
        $this->assertNull($this->estado(1,2));
        $this->guardar(['fecha_fin'=>'2026-12-15','unidades'=>[1]])->assertSessionHasErrors('fecha_inicio');
        $this->guardar(['fecha_inicio'=>'2026-12-15','unidades'=>[]])->assertSessionHasErrors('unidades');
        $this->guardar(['fecha_inicio'=>'2026-12-15','unidades'=>[3]])->assertSessionHasErrors('unidades');
        $this->guardar(['fecha_inicio'=>today()->addDays(3)->format('Y-m-d'),'unidades'=>[1]])->assertSessionHasErrors('fecha_inicio');
        $this->assertSame(0,DB::table('avances_correcciones')->count());
    }
}
