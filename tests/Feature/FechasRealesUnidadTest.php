<?php
namespace Tests\Feature;

use App\Models\{UnidadProduccion, AvanceProduccion, User};
use App\Services\FechasRealesUnidad;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class FechasRealesUnidadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite');DB::purge('cotizador');
        Schema::create('users',fn($t)=>$t->id());DB::table('users')->insert(['id'=>7]);
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');$t->date('fecha_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->integer('cliente_id')->nullable();$t->integer('numero_unidad');$t->string('chasis');$t->string('estado');$t->dateTime('calidad_fijada_at')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('unidad_produccion_id')->nullable();$t->integer('plan_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->dateTime('fecha_inicio')->nullable();$t->dateTime('fecha_fin')->nullable();$t->dateTime('fecha_inicio_planificada')->nullable();$t->dateTime('fecha_fin_planificada')->nullable();$t->integer('iniciado_por')->nullable();$t->integer('finalizado_por')->nullable();$t->text('observaciones')->nullable();$t->timestamps();});
        Schema::create('entregas_unidad',function($t){$t->id();$t->integer('unidad_produccion_id');});
        Schema::create('producto_plazos_entrega',function($t){$t->id();$t->integer('producto_id');$t->integer('etapa_id');$t->boolean('activo');});
        Schema::create('calendario_no_laboral',function($t){$t->id();$t->boolean('activo');});
        Schema::create('demoras_produccion',function($t){$t->id();$t->dateTime('resuelta_at')->nullable();});
        Schema::create('controles_calidad',function($t){$t->id();$t->string('nombre');});
        Schema::create('unidad_controles_calidad',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_calidad_id');$t->integer('etapa_produccion_id');$t->text('definicion');$t->string('resultado');});
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->string('nombre');$t->integer('familia_id');});
        DB::connection('cotizador')->table('productos')->insert(['id'=>1,'nombre'=>'Implemento de prueba','familia_id'=>1]);
        (require base_path('database/migrations/2026_10_27_180000_create_avances_correcciones_table.php'))->up();
        DB::table('planes_produccion')->insert(['id'=>1,'numero'=>987,'estado'=>'abierto']);
        DB::table('plan_productos')->insert(['id'=>1,'plan_produccion_id'=>1,'producto_id'=>1]);
        DB::table('unidades_produccion')->insert(['id'=>1,'plan_producto_id'=>1,'numero_unidad'=>1,'chasis'=>'20463','estado'=>'planificada','calidad_fijada_at'=>'2026-11-01 00:00:00']);
        foreach (['LINEA_MONTAJE','ARMADO','ESCORIADO','LAVADO','SELLADO','FONDO','PINTURA','MONTAJE_FINAL','TERMINADO','OK_CALIDAD','ENTREGADO'] as $n=>$codigo) DB::table('etapas_produccion')->insert(['id'=>$n+1,'codigo'=>$codigo,'nombre'=>$codigo,'alcance'=>$n===0?'plan':'unidad','orden'=>$n+1,'activo'=>true]);
        AvanceProduccion::create(['plan_produccion_id'=>1,'etapa_id'=>1,'estado'=>'completada','fecha_inicio'=>'2026-11-18','fecha_fin'=>'2026-11-19']);
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Operario de prueba','activo'=>true]);$this->actingAs($this->conSectores($user));
    }
    private function version(): string {return FechasRealesUnidad::pantalla(UnidadProduccion::find(1))['versionFechas'];}
    private function guardar(array $fechas, array $extra=[]) {
        return $this->from(route('planes.productos.unidades.avances',[1,1,1]))->put(route('avances.fechas.guardar',[1,1,1]),$extra+['version_fechas'=>$this->version(),'fechas'=>$fechas]);
    }
    private function fila(?string $inicio='2026-11-19',?string $fin='2026-11-19'): array {return ['fecha_inicio'=>$inicio,'fecha_fin'=>$fin];}
    private function completo(): array { $filas=[];foreach(range(3,10) as $id)$filas[$id]=$this->fila();return $filas; }

    public function test_carga_varias_etapas_pasadas_el_mismo_dia_sin_iniciar_y_finalizar_una_por_una(): void {
        $this->guardar([3=>$this->fila(),4=>$this->fila(),5=>$this->fila()])->assertSessionHasNoErrors()->assertRedirect();
        $a=AvanceProduccion::where('unidad_produccion_id',1)->get();
        $this->assertCount(3,$a);
        foreach($a as $r){$this->assertSame('completada',$r->estado);$this->assertSame('2026-11-19',$r->fecha_inicio->format('Y-m-d'));$this->assertSame('2026-11-19',$r->fecha_fin->format('Y-m-d'));}
        $this->assertSame('en_produccion',UnidadProduccion::find(1)->estado);
        $this->assertSame(3,DB::table('avances_correcciones')->count());
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->where('etapa_id',2)->count());
    }
    public function test_un_inicio_solo_queda_en_proceso_y_se_puede_agregar_fin_sin_motivo(): void {
        $this->guardar([3=>$this->fila('2026-11-19',null)])->assertSessionHasNoErrors();
        $this->assertSame('en_proceso',AvanceProduccion::where('unidad_produccion_id',1)->first()->estado);
        $this->guardar([3=>$this->fila()])->assertSessionHasNoErrors();
        $this->assertSame('completada',AvanceProduccion::where('unidad_produccion_id',1)->first()->estado);
    }
    public function test_valida_grupo_completo_sin_guardar_parcialmente_y_conserva_los_datos(): void {
        $this->guardar([3=>$this->fila(),4=>$this->fila('2026-11-20','2026-11-19')])->assertSessionHasErrors('fechas_reales')->assertSessionHasInput('fechas.3.fecha_inicio','2026-11-19');
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->count());
        $this->guardar([3=>$this->fila(null,'2026-11-19')])->assertSessionHasErrors('fechas_reales');
        $this->guardar([3=>$this->fila(today()->addDays(2)->format('Y-m-d'),null)])->assertSessionHasErrors('fechas.3.fecha_inicio');
    }
    public function test_corrige_varias_fechas_juntas_con_un_solo_motivo_y_respeta_la_secuencia_final(): void {
        $this->guardar([3=>$this->fila(),4=>$this->fila(),5=>$this->fila()])->assertSessionHasNoErrors();
        $this->guardar([4=>$this->fila('2026-11-20','2026-11-20'),5=>$this->fila('2026-11-20','2026-11-20')])->assertSessionHasErrors('fechas_reales');
        $this->guardar([4=>$this->fila('2026-11-20','2026-11-20'),5=>$this->fila('2026-11-20','2026-11-20')],['motivo_fechas'=>'Corregir fecha del parte diario'])->assertSessionHasNoErrors();
        $this->assertSame(2,DB::table('avances_correcciones')->where('motivo','Corregir fecha del parte diario')->count());
        $this->guardar([4=>$this->fila(null,null)],['motivo_fechas'=>'Quitar fecha incorrecta'])->assertSessionHasErrors('fechas_reales');
    }
    public function test_no_salta_etapas_ni_modifica_armado_heredado_o_entrega(): void {
        $this->guardar([5=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        $this->guardar([2=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        $this->guardar([11=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        $this->guardar([999=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->count());
    }
    public function test_detecta_cambios_simultaneos_y_no_reescribe_etapas_sin_cambios(): void {
        $version=$this->version();
        AvanceProduccion::where('plan_produccion_id',1)->update(['fecha_fin'=>'2026-11-20']);
        $this->guardar([3=>$this->fila()],['version_fechas'=>$version])->assertSessionHasErrors('fechas_reales');
        $this->guardar([3=>$this->fila('2026-11-20','2026-11-20')])->assertSessionHasNoErrors();
        $conteo=DB::table('avances_correcciones')->count();
        $this->guardar([3=>$this->fila('2026-11-20','2026-11-20')])->assertSessionHasNoErrors();
        $this->assertSame($conteo,DB::table('avances_correcciones')->count());
    }
    public function test_ok_calidad_mantiene_controles_obligatorios_y_no_registra_la_entrega(): void {
        DB::table('controles_calidad')->insert(['id'=>1,'nombre'=>'Control obligatorio']);
        DB::table('unidad_controles_calidad')->insert(['unidad_produccion_id'=>1,'control_calidad_id'=>1,'etapa_produccion_id'=>10,'resultado'=>'pendiente','definicion'=>json_encode(['obligatorio'=>true,'nombre'=>'Control obligatorio'])]);
        $this->guardar($this->completo())->assertSessionHasErrors('fechas_reales');
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->count());
        DB::table('unidad_controles_calidad')->update(['resultado'=>'aprobado']);
        $this->guardar($this->completo())->assertSessionHasNoErrors();
        $this->assertSame('terminada',UnidadProduccion::find(1)->estado);
        $this->assertSame(0,DB::table('entregas_unidad')->count());
    }
    public function test_entregadas_anuladas_y_relaciones_incorrectas_estan_protegidas(): void {
        DB::table('entregas_unidad')->insert(['unidad_produccion_id'=>1]);
        $this->guardar([3=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        DB::table('entregas_unidad')->delete();DB::table('unidades_produccion')->update(['estado'=>'entregada']);
        $this->guardar([3=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        DB::table('unidades_produccion')->update(['estado'=>'planificada']);DB::table('planes_produccion')->update(['estado'=>'cancelado']);
        $this->guardar([3=>$this->fila()])->assertSessionHasErrors('fechas_reales');
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->count());
    }
    public function test_las_dos_vistas_incluyen_el_mismo_editor_y_mantienen_las_acciones_rapidas_opcionales(): void {
        $this->get(route('planes.productos.unidades.avances',[1,1,1]))->assertOk()->assertSee('Guardar todas las fechas reales')->assertSee('Mismo dia')->assertSee('Acciones rapidas de hoy');
        $this->get(route('produccion.movil',['unidad'=>1]))->assertOk()->assertSee('Guardar todas las fechas reales')->assertSee('Accion rapida con fecha de hoy');
    }
    public function test_no_cambia_estados_historicos_sin_fechas_si_no_se_editaron_las_fechas(): void {
        AvanceProduccion::create(['unidad_produccion_id'=>1,'etapa_id'=>3,'estado'=>'completada']);
        $this->guardar([3=>$this->fila(null,null),4=>$this->fila()])->assertSessionHasNoErrors();
        $this->assertSame('completada',AvanceProduccion::where('unidad_produccion_id',1)->where('etapa_id',3)->first()->estado);
        $this->assertSame(0,DB::table('avances_correcciones')->where('etapa_id',3)->count());
    }

    public function test_movil_prioriza_entrega_bajo_estado_y_pliega_fechas_cuando_ok_calidad_completo(): void {
        $this->guardar($this->completo())->assertSessionHasNoErrors();
        $respuesta=$this->get(route('produccion.movil',['unidad'=>1]))->assertOk()->assertSee('id="entrega-movil"',false)->assertDontSee('Accion rapida con fecha de hoy');
        $html=$respuesta->getContent();
        $this->assertLessThan(strpos($html,'id="fechas-reales-unidad"'),strpos($html,'id="entrega-movil"'));
        $dom=new \DOMDocument;@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new \DOMXPath($dom);
        $enlace=$xp->query('//a[@id="entrega-movil"]')->item(0);
        $this->assertSame(route('entregas.index',1),$enlace->getAttribute('href'));
        $this->assertSame('Entrega',trim($enlace->textContent));
        $this->assertSame(1,$xp->query('//details[@id="fechas-produccion-movil" and not(@open)]')->length);
    }
    public function test_movil_sin_ok_conserva_etapas_y_calidad_y_entregada_ofrece_ver_entrega(): void {
        $url=route('produccion.movil',['unidad'=>1]);
        $this->get($url)->assertOk()->assertDontSee('id="entrega-movil"',false)->assertSee('Guardar todas las fechas reales')->assertSee('Control de calidad');
        $this->guardar($this->completo())->assertSessionHasNoErrors();
        DB::table('unidades_produccion')->update(['estado'=>'entregada']);
        $this->get($url)->assertOk()->assertSee('Ver entrega')->assertDontSee('Accion rapida con fecha de hoy');
        DB::table('planes_produccion')->update(['estado'=>'cancelado']);
        $this->get($url)->assertOk()->assertDontSee('id="entrega-movil"',false);
    }

}
