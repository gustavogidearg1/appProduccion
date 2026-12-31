<?php
namespace Tests\Feature;

use App\Http\Controllers\TableroProduccionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class TableroPlanesPorEtapaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = ['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');$t->date('fecha_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');$t->decimal('cantidad',10,2);});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->integer('cliente_id')->nullable();$t->string('chasis');$t->string('estado');});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('plan_produccion_id')->nullable();$t->integer('unidad_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->date('fecha_inicio')->nullable();$t->date('fecha_fin')->nullable();$t->date('fecha_inicio_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();});
        Schema::create('clientes',function($t){$t->id();$t->string('nombre');$t->string('CodSistema')->nullable();$t->string('cuit')->nullable();});
        Schema::create('venta_asignacions',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('venta_detalle_id');$t->string('estado');});
        Schema::create('producto_plazos_entrega',function($t){$t->id();$t->integer('producto_id');$t->integer('etapa_id');$t->boolean('activo');$t->decimal('ue',8,4)->nullable();});
        Schema::create('calendario_no_laboral',function($t){$t->id();$t->boolean('activo');});
        Schema::create('demoras_produccion',function($t){$t->id();$t->dateTime('resuelta_at')->nullable();});
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->integer('codigo');$t->string('nombre');$t->integer('familia_id')->nullable();$t->integer('tipo_id')->nullable();});
        (require base_path('database/migrations/2026_11_26_120000_add_terceros_to_avances_plan.php'))->up();
        DB::connection('cotizador')->table('productos')->insert([['id'=>1,'codigo'=>2400,'nombre'=>'Producto A'],['id'=>2,'codigo'=>2500,'nombre'=>'Producto B']]);
        DB::table('etapas_produccion')->insert([
            ['id'=>1,'codigo'=>'PLANIFICADO','nombre'=>'Planificado','alcance'=>'plan','orden'=>1,'activo'=>true],
            ['id'=>2,'codigo'=>'CORTE','nombre'=>'Corte','alcance'=>'plan','orden'=>2,'activo'=>true],
            ['id'=>3,'codigo'=>'PINTURA','nombre'=>'Pintura','alcance'=>'unidad','orden'=>3,'activo'=>true],
        ]);
    }

    private function plan(int $numero, int $cantidad, string $estado='abierto'): int
    {
        $id=DB::table('planes_produccion')->insertGetId(['numero'=>$numero,'estado'=>$estado,'fecha_planificada'=>'2026-11-01','fecha_fin_planificada'=>'2027-01-31']);
        foreach ([1,2] as $producto) {
            $linea=DB::table('plan_productos')->insertGetId(['plan_produccion_id'=>$id,'producto_id'=>$producto,'cantidad'=>$producto===1 ? $cantidad : 0]);
            for($n=0;$producto===1 && $n<$cantidad;$n++) DB::table('unidades_produccion')->insert(['plan_producto_id'=>$linea,'chasis'=>"$numero-$n",'estado'=>'pendiente']);
        }
        DB::table('avances_produccion')->insert(['plan_produccion_id'=>$id,'etapa_id'=>2,'estado'=>'en_proceso','fecha_inicio'=>'2026-11-20']);
        return $id;
    }

    private function tablero(array $filtros=[]): array
    {
        $r=Request::create('/dashboard','GET',$filtros+['desde'=>'2026-11-01','hasta'=>'2027-01-31']);
        return app(TableroProduccionController::class)->index($r)->getData();
    }

    public function test_ue_del_mes_detalla_plan_y_chasis_que_suman_en_cada_etapa(): void
    {
        $id=$this->plan(1006,2);
        DB::table('avances_produccion')->where('plan_produccion_id',$id)->update(['estado'=>'completada','fecha_fin'=>'2026-12-10']);
        Schema::table('producto_plazos_entrega',function($t){$t->integer('dias_habiles')->default(0);$t->boolean('desde_hoy')->default(false);});
        DB::table('producto_plazos_entrega')->insert([['producto_id'=>1,'etapa_id'=>2,'activo'=>true,'ue'=>0.5],['producto_id'=>1,'etapa_id'=>3,'activo'=>true,'ue'=>0.25]]);
        foreach (DB::table('unidades_produccion')->get() as $unidad) DB::table('avances_produccion')->insert(['unidad_produccion_id'=>$unidad->id,'etapa_id'=>3,'estado'=>'completada','fecha_inicio'=>'2026-12-01','fecha_fin'=>'2026-12-12']);
        $ue=$this->tablero(['mes_ue'=>'2026-12'])['resumenUe']->keyBy('nombre');
        $this->assertEqualsWithDelta(1.0,$ue['Corte']['ue'],0.0001);
        $this->assertSame(['Plan #1006'],array_column($ue['Corte']['detalle'],'origen'));
        $this->assertEqualsWithDelta(0.5,$ue['Pintura']['ue'],0.0001);
        $this->assertEqualsCanonicalizing(['Plan #1006 · Chasis 1006-0','Plan #1006 · Chasis 1006-1'],array_column($ue['Pintura']['detalle'],'origen'));
        $this->assertEqualsWithDelta(0.25,array_values($ue['Pintura']['detalle'])[0]['ue'],0.0001);
        // La línea del producto B tiene cantidad 0: no suma unidades sin UE.
        $this->assertSame(0.0,(float)$ue['Corte']['sin_ue']);
    }

    public function test_mezanizado_no_se_muestra_en_el_gantt_pero_sigue_en_el_tablero(): void
    {
        DB::table('etapas_produccion')->insert(['id'=>4,'codigo'=>'MEZANIZADO','nombre'=>'Mezanizado','alcance'=>'plan','orden'=>4,'activo'=>true]);
        $id=$this->plan(1006,2);
        DB::table('avances_produccion')->insert(['plan_produccion_id'=>$id,'etapa_id'=>4,'estado'=>'en_proceso','fecha_inicio'=>'2026-11-20']);
        $r=$this->tablero();
        $this->assertSame(['Corte'],array_column($r['ganttEtapas'],'nombre'));
        $this->assertNotContains('MEZANIZADO',$r['sectoresGantt']->pluck('codigo')->all());
        $this->assertSame(1,collect($r['tarjetas'])->firstWhere('nombre','Mezanizado')['cantidad']);
    }

    public function test_las_tarjetas_listan_los_planes_por_cuando_arranco_la_produccion(): void
    {
        $a=$this->plan(1005,1); $b=$this->plan(1013,1); $c=$this->plan(1020,1);
        DB::table('avances_produccion')->where('plan_produccion_id',$a)->update(['fecha_inicio'=>'2026-12-10']);
        DB::table('avances_produccion')->where('plan_produccion_id',$b)->update(['fecha_inicio'=>'2026-12-02']);
        DB::table('avances_produccion')->where('plan_produccion_id',$c)->update(['fecha_inicio'=>null]);
        // Un chasis que arrancó antes que su plan adelanta el arranque del plan 1005.
        $unidad=DB::table('unidades_produccion')->where('chasis','1005-0')->value('id');
        DB::table('avances_produccion')->insert(['unidad_produccion_id'=>$unidad,'etapa_id'=>3,'estado'=>'pendiente','fecha_inicio'=>'2026-11-28']);
        $tarjeta=collect($this->tablero()['tarjetas'])->firstWhere('cantidad',3);
        $this->assertSame([1005,1013,1020],array_map(fn($p)=>(int)$p['numero'],$tarjeta['planes']));
        $this->assertSame(['2026-11-28','2026-12-02',null],array_column($tarjeta['planes'],'desde'));
        // Cada plan trae sus unidades en esa etapa y cuántas tienen venta (acá ninguna).
        $this->assertSame([1,1,1],array_column($tarjeta['planes'],'unidades'));
        $this->assertSame([0,0,0],array_map(fn($p)=>$p['asignadas']+$p['reservadas'],$tarjeta['planes']));
    }

    public function test_cinco_chasis_cuentan_un_plan_y_el_detalle_conserva_las_cinco_unidades(): void
    {
        $id=$this->plan(1006,5);
        $r=$this->tablero(['etapa'=>'Corte']);
        $this->assertSame(1,collect($r['tarjetas'])->firstWhere('nombre','Corte')['cantidad']);
        $this->assertSame(5,$r['planes']->first()->tablero['estados']['Corte']);
        $this->assertSame($id,$r['planes']->first()->id);
        $this->plan(1007,3);
        $this->assertSame(2,collect($this->tablero()['tarjetas'])->firstWhere('nombre','Corte')['cantidad']);
    }

    public function test_el_mismo_plan_puede_aparecer_una_vez_en_cada_etapa_sin_sumar_chasis(): void
    {
        $id=$this->plan(1006,5);
        $unidad=DB::table('unidades_produccion')->first();
        DB::table('avances_produccion')->insert(['unidad_produccion_id'=>$unidad->id,'etapa_id'=>3,'estado'=>'en_proceso','fecha_inicio'=>'2026-11-21']);
        $r=$this->tablero(['etapa'=>'Pintura']);
        $tarjetas=collect($r['tarjetas'])->keyBy('nombre');
        $this->assertSame(1,$tarjetas['Corte']['cantidad']);
        $this->assertSame(1,$tarjetas['Pintura']['cantidad']);
        $this->assertSame(1,$r['planes']->first()->tablero['unidades']);
        $this->assertSame($id,$r['planes']->first()->id);
        $this->assertSame(1,collect($this->tablero(['chasis'=>$unidad->chasis])['tarjetas'])->firstWhere('nombre','Pintura')['cantidad']);
    }

    public function test_anulados_y_unidades_canceladas_no_generan_tarjetas_pero_siguen_consultables(): void
    {
        $this->plan(1006,5);
        $this->plan(1007,3,'cancelado');
        $id=$this->plan(1008,2);
        DB::table('unidades_produccion')->whereIn('plan_producto_id',DB::table('plan_productos')->where('plan_produccion_id',$id)->pluck('id'))->update(['estado'=>'cancelada']);
        $r=$this->tablero(['estado'=>'']);
        $tarjetas=collect($r['tarjetas'])->keyBy('nombre');
        $this->assertSame(1,$tarjetas['Corte']['cantidad']);
        $this->assertFalse($tarjetas->has('Cancelada'));
        $this->assertFalse($tarjetas->has('Plan anulado'));
        $anulados=$this->tablero(['estado'=>'cancelado']);
        $this->assertCount(0,$anulados['tarjetas']);
        $this->assertSame(1007,$anulados['planes']->first()->numero);
    }
    public function test_filtro_en_terceros_solo_muestra_planes_con_trabajo_externo_sin_recepcion(): void
    {
        $enProveedor=$this->plan(1010,5);
        $programado=$this->plan(1011,2);
        $recibido=$this->plan(1012,2);
        $interno=$this->plan(1013,2);
        $anulado=$this->plan(1014,2,'cancelado');
        DB::table('avances_produccion')->whereIn('plan_produccion_id',[$enProveedor,$programado,$recibido,$anulado])->update(['modalidad_ejecucion'=>'tercero','proveedor_tercero'=>'Proveedor X']);
        DB::table('avances_produccion')->where('plan_produccion_id',$programado)->update(['estado'=>'pendiente']);
        DB::table('avances_produccion')->where('plan_produccion_id',$recibido)->update(['tercero_envio'=>'2026-11-20','tercero_recepcion'=>'2026-11-24']);
        $r=$this->tablero(['estado'=>'','en_terceros'=>1]);
        $this->assertSame(1,$r['planes']->total());
        $this->assertSame($enProveedor,$r['planes']->first()->id);
        $this->assertSame(1,collect($r['tarjetas'])->firstWhere('nombre','Corte')['cantidad']);
        $this->assertSame('Proveedor X',$r['planes']->first()->tablero['terceros']->first()->proveedor_tercero);
        $todos=$this->tablero(['estado'=>'']);
        $this->assertCount(1,$todos['planes']->firstWhere('id',$recibido)->tablero['terceros']);
        $this->assertCount(0,$todos['planes']->firstWhere('id',$interno)->tablero['terceros']);
    }

}
