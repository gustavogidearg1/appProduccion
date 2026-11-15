<?php
namespace Tests\Feature;

use App\Models\{Producto,Familia};
use App\Services\PlanificacionSemanal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

class PlanificacionSemanalTest extends TestCase
{
    private $catalogo;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);DB::purge('sqlite');
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');$t->decimal('cantidad',12,2);});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('alcance');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('plan_produccion_id')->nullable();$t->integer('unidad_produccion_id')->nullable();$t->integer('etapa_id');$t->dateTime('fecha_inicio_planificada')->nullable();$t->dateTime('fecha_fin_planificada')->nullable();});
        DB::table('etapas_produccion')->insert([['id'=>1,'codigo'=>'CORTE','alcance'=>'plan'],['id'=>2,'codigo'=>'PREPINTURA','alcance'=>'plan']]);
        $familia=new Familia;$familia->setRawAttributes(['id'=>1,'nombre'=>'Autodescargable']);
        $this->catalogo=collect();
        foreach([1=>'1.09',2=>'1.12',3=>null,4=>'0.00'] as $id=>$ue){$p=new Producto;$p->setRawAttributes(['id'=>$id,'codigo'=>2200+$id,'nombre'=>'Producto '.$id,'familia_id'=>1,'ue_produccion'=>$ue], true);$p->setRelation('familia',$familia);$this->catalogo->push($p);}
    }
    private function plan($numero,$estado='abierto',$producto=1,$cantidad=2,$corte='2027-01-18',$prep='2027-02-08'): int
    {
        $id=DB::table('planes_produccion')->insertGetId(['numero'=>$numero,'estado'=>$estado]);
        DB::table('plan_productos')->insert(['plan_produccion_id'=>$id,'producto_id'=>$producto,'cantidad'=>$cantidad]);
        DB::table('avances_produccion')->insert([
            ['plan_produccion_id'=>$id,'unidad_produccion_id'=>null,'etapa_id'=>1,'fecha_inicio_planificada'=>$corte,'fecha_fin_planificada'=>'2027-01-30'],
            ['plan_produccion_id'=>$id,'unidad_produccion_id'=>null,'etapa_id'=>2,'fecha_inicio_planificada'=>'2027-01-05','fecha_fin_planificada'=>$prep],
        ]);return $id;
    }
    private function matriz(array $extra=[]): array {return app(PlanificacionSemanal::class)->consultar($extra+['semanal_anio'=>2027,'semanal_etapa'=>'corte','semanal_estado'=>'abierto'],$this->catalogo);}
    public function test_semanas_coinciden_con_excel_y_no_con_iso(): void
    {
        foreach(['2027-01-01'=>1,'2027-01-11'=>3,'2027-01-18'=>4,'2027-02-08'=>7,'2027-02-21'=>8,'2027-02-22'=>9,'2027-03-01'=>10] as $fecha=>$semana)$this->assertSame($semana,PlanificacionSemanal::semana(CarbonImmutable::parse($fecha)));
    }
    public function test_suma_cantidad_por_ue_sin_multiplicar_por_avances_o_chasis(): void
    {
        $id=$this->plan(1005);
        DB::table('plan_productos')->insert(['plan_produccion_id'=>$id,'producto_id'=>2,'cantidad'=>3]);
        DB::table('avances_produccion')->insert(['plan_produccion_id'=>$id,'unidad_produccion_id'=>9,'etapa_id'=>1,'fecha_inicio_planificada'=>'2027-03-01']);
        DB::table('avances_produccion')->insert(['plan_produccion_id'=>$id,'unidad_produccion_id'=>null,'etapa_id'=>1,'fecha_inicio_planificada'=>'2027-01-20']);
        $this->plan(1008,'cerrado');$this->plan(1009,'cancelado',1,99);
        $r=$this->matriz();$this->assertSame(55400,$r['total']);$this->assertSame(55400,$r['totales']['2027-01-4']);
        $this->assertCount(1,$r['familias']['f1']['planes']);$this->assertCount(2,$r['familias']['f1']['planes'][(string)$id]['productos']);
        $this->assertSame(77200,$this->matriz(['semanal_estado'=>'todos'])['total']);
        $this->assertSame(55400,$r['meses'][1]['total']);$this->assertArrayHasKey('2027-01-1',$r['columnas']);
    }
    public function test_corte_usa_inicio_y_prepintura_fin_sin_fechas_reales_ni_suplentes(): void
    {
        $this->plan(1005);$r=$this->matriz(['semanal_etapa'=>'prepintura']);$this->assertSame(21800,$r['totales']['2027-02-7']);
        $this->assertSame(0,$this->matriz(['semanal_etapa'=>'prepintura','semanal_mes'=>1])['total']);
        $this->assertSame(21800,$this->matriz(['semanal_mes'=>1])['total']);
        $this->assertSame(0,$this->matriz(['semanal_anio'=>2028])['total']);
    }
    public function test_advierte_fechas_y_ue_faltantes_pero_cero_es_valido(): void
    {
        $this->plan(1,'abierto',1,1,null);$this->plan(2,'abierto',3,2);$this->plan(3,'abierto',4,2);$this->plan(4,'abierto',99,2);
        $r=$this->matriz();$this->assertSame(1,$r['sinFecha']);$this->assertSame(1,$r['sinUe']);$this->assertSame(1,$r['sinProducto']);
        $this->assertSame(0,$r['total']);$this->assertCount(1,$r['familias']);
    }
    public function test_filtros_producto_familia_plan_y_mas_de_una_pagina(): void
    {
        for($n=1;$n<=25;$n++)$this->plan($n);
        $this->assertSame(25*21800,$this->matriz()['total']);
        $this->assertSame(21800,$this->matriz(['semanal_plan'=>7])['total']);
        $this->assertSame(0,$this->matriz(['semanal_producto'=>2])['total']);
        $this->assertSame(0,$this->matriz(['semanal_familia'=>999])['total']);
        $this->assertSame(25*21800,$this->matriz(['semanal_buscar'=>'2201'])['total']);
    }
    public function test_separa_meses_aunque_compartan_semana_y_reconcilia(): void
    {
        $this->plan(1,'abierto',1,2,'2027-04-30');$this->plan(2,'abierto',1,2,'2027-05-01');
        $r=$this->matriz();$this->assertSame(43600,$r['total']);$this->assertSame(21800,$r['meses'][4]['total']);$this->assertSame(21800,$r['meses'][5]['total']);
        $this->assertSame(array_sum(array_column($r['meses'],'total')),$r['total']);
    }
    public function test_vista_muestra_jerarquia_filtros_totales_y_enlaces(): void
    {
        $this->plan(1005);$r=$this->matriz();
        $html=view('produccion.planes.planificacion-semanal',['matrizSemanal'=>$r,'semanal'=>['semanal_anio'=>2027,'semanal_etapa'=>'corte','semanal_estado'=>'abierto'],'filtros'=>[],'familias'=>collect([$this->catalogo->first()->familia]),'productosFiltro'=>$this->catalogo])->render();
        foreach(['Planificación semanal','Autodescargable','Plan #1005','Producto 1','Semana 4','2,18','Ver productos','Prepintura · Fin planificado'] as $texto)$this->assertStringContainsString($texto,$html);
        $this->assertStringNotContainsString('@include(',$html);
    }
}
