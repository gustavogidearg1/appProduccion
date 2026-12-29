<?php
namespace Tests\Feature;

use App\Models\{AvanceProduccion, UnidadProduccion, User, Venta, VentaAsignacion};
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class ColorVentaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('users',fn($t)=>$t->id());
        Schema::create('clientes',function($t){$t->id();$t->string('nombre');});
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');$t->date('fecha_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');$t->decimal('cantidad',10,2);});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->integer('cliente_id')->nullable();$t->integer('numero_unidad');$t->string('chasis');$t->string('estado');$t->string('color')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('plan_produccion_id')->nullable();$t->integer('unidad_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->date('fecha_inicio')->nullable();$t->date('fecha_fin')->nullable();$t->date('fecha_inicio_planificada')->nullable();$t->date('fecha_fin_planificada')->nullable();$t->timestamps();});
        Schema::create('producto_plazos_entrega',function($t){$t->id();$t->integer('producto_id');$t->integer('etapa_id');$t->boolean('activo');});
        Schema::create('calendario_no_laboral',function($t){$t->id();$t->boolean('activo');});
        Schema::create('demoras_produccion',function($t){$t->id();$t->date('resuelta_at')->nullable();});
        foreach (['2026_10_25_142544_create_ventas_table.php','2026_10_25_142545_create_venta_detalles_table.php','2026_10_25_154148_recreate_venta_asignacions_table.php','2026_10_25_152842_create_venta_historials_table.php','2026_10_29_180000_add_fecha_entrega_pactada_to_ventas.php'] as $m) (require base_path('database/migrations/'.$m))->up();
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->integer('codigo');$t->string('nombre');$t->boolean('activo');$t->integer('tipo_id');$t->integer('familia_id')->nullable();});
        Schema::connection('cotizador')->create('tipos',function($t){$t->id();$t->string('nombre');});
        Schema::connection('cotizador')->create('colores',function($t){$t->id();$t->string('nombre');$t->string('descripcion')->nullable();});
        DB::connection('cotizador')->table('tipos')->insert(['id'=>1,'nombre'=>'Implemento']);
        DB::connection('cotizador')->table('productos')->insert(['id'=>1,'codigo'=>5500,'nombre'=>'Implemento de prueba','activo'=>true,'tipo_id'=>1]);
        foreach (['Amarillo','Rojo','Verde'] as $color) DB::connection('cotizador')->table('colores')->insert(['nombre'=>$color]);
        DB::table('clientes')->insert(['id'=>1,'nombre'=>'Cliente de prueba']);
        DB::table('planes_produccion')->insert(['id'=>1,'numero'=>1006,'estado'=>'abierto','fecha_planificada'=>'2026-11-01']);
        DB::table('plan_productos')->insert(['id'=>1,'plan_produccion_id'=>1,'producto_id'=>1,'cantidad'=>2]);
        $this->unidad(1);
        foreach (['PLANIFICADO','CORTE','PREPINTURA','ARMADO','ESCORIADO','FONDO','PINTURA','MONTAJE_FINAL','TERMINADO','OK_CALIDAD','ENTREGADO'] as $n=>$codigo) DB::table('etapas_produccion')->insert(['id'=>$n+1,'codigo'=>$codigo,'nombre'=>$codigo,'orden'=>$n+1,'alcance'=>$n<3 ? 'plan':'unidad','activo'=>true]);
        $usuario=new User;
        $usuario->setRawAttributes(['id'=>7,'name'=>'Vendedor de prueba','activo'=>true]);
        $this->actingAs($this->conSectores($usuario));
    }

    private function unidad(int $id): void
    {
        DB::table('unidades_produccion')->insert(['id'=>$id,'plan_producto_id'=>1,'numero_unidad'=>$id,'chasis'=>'2050'.$id,'estado'=>'planificada','color'=>'Amarillo']);
    }

    private function detalle(int $id=1, ?string $color='Rojo'): array
    {
        return ['producto_id'=>1,'unidad_produccion_id'=>$id,'cantidad'=>1,'precio_unitario'=>100,'color'=>$color,'color_original'=>'Amarillo'];
    }

    private function vender(array $detalles=null)
    {
        return $this->post(route('ventas.store'),['cliente_id'=>1,'fecha'=>'2026-11-26','estado'=>'confirmada','detalles'=>$detalles ?? [$this->detalle()]]);
    }

    private function avance(string $codigo, string $estado='en_proceso', ?int $unidad=null): void
    {
        DB::table('avances_produccion')->insert(['etapa_id'=>DB::table('etapas_produccion')->where('codigo',$codigo)->value('id'), 'plan_produccion_id'=>$unidad ? null : 1,'unidad_produccion_id'=>$unidad,'estado'=>$estado]);
    }

    public function test_venta_cambia_amarillo_a_rojo_y_registra_historial_sin_cambiar_avances(): void
    {
        $this->avance('CORTE');
        $this->vender()->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Rojo',UnidadProduccion::find(1)->color);
        $this->assertSame(1,VentaAsignacion::count());
        $this->assertSame('en_proceso',AvanceProduccion::first()->estado);
        $h=DB::table('venta_historials')->where('accion','color_actualizado')->first();
        $this->assertSame('Amarillo',$h->valor_anterior);
        $this->assertSame('Rojo',$h->valor_nuevo);
        $this->assertSame('Vendedor de prueba',json_decode($h->datos,true)['responsable']);
        $this->get(route('ventas.show',Venta::first()))->assertOk()->assertSee('Rojo')->assertSee('Cambios de color desde Ventas');
    }

    public function test_prepintura_del_plan_y_pintura_o_etapas_posteriores_de_unidad_bloquean_cambio(): void
    {
        foreach (['PREPINTURA','ESCORIADO','FONDO','PINTURA','MONTAJE_FINAL','TERMINADO','OK_CALIDAD'] as $codigo) {
            DB::table('avances_produccion')->delete();
            $this->avance($codigo,'en_proceso',$codigo==='PREPINTURA' ? null : 1);
            $this->vender()->assertSessionHasErrors('detalles.0.color');
            $this->assertSame('Amarillo',UnidadProduccion::find(1)->color);
            $this->assertSame(0,Venta::count());
        }
    }

    public function test_fechas_planificadas_no_bloquean_y_venta_sin_color_conserva_el_existente(): void
    {
        $this->avance('PREPINTURA','pendiente');
        DB::table('avances_produccion')->update(['fecha_inicio_planificada'=>'2026-11-20']);
        $this->assertTrue(\App\Services\ColorVenta::editable(UnidadProduccion::find(1)));
        $this->vender([$this->detalle(1,null)])->assertSessionHasNoErrors();
        $this->assertSame('Amarillo',UnidadProduccion::find(1)->color);
        $this->assertSame(0,DB::table('venta_historials')->where('accion','color_actualizado')->count());
    }

    public function test_formulario_solo_muestra_selector_antes_de_prepintura_y_revalida_al_enviar(): void
    {
        $url=route('ventas.create',['producto_id'=>1,'unidad_id'=>1]);
        $this->get($url)->assertOk()->assertSee('name="detalles[0][color]"',false)->assertSee('Amarillo');
        $this->avance('PREPINTURA');
        $this->vender()->assertSessionHasErrors('detalles.0.color');
        $this->get($url)->assertOk()->assertDontSee('name="detalles[0][color]"',false)->assertSee('Color bloqueado para ventas');
        $this->vender([$this->detalle(1,null)])->assertSessionHasNoErrors();
        $this->assertSame('Amarillo',UnidadProduccion::find(1)->color);
    }

    public function test_color_fuera_de_catalogo_y_cambio_simultaneo_se_rechazan(): void
    {
        $this->vender([$this->detalle(1,'Color inexistente')])->assertSessionHasErrors('detalles.0.color');
        UnidadProduccion::find(1)->update(['color'=>'Verde']);
        $this->vender()->assertSessionHasErrors('detalles.0.color');
        $this->assertSame('Verde',UnidadProduccion::find(1)->color);
        $this->assertSame(0,Venta::count());
    }

    public function test_error_en_segundo_chasis_revierte_venta_reservas_y_color_del_primero(): void
    {
        $this->unidad(2);
        $this->avance('PINTURA','completada',2);
        $this->vender([$this->detalle(1),$this->detalle(2)])->assertSessionHasErrors('detalles.1.color');
        $this->assertSame(0,Venta::count());
        $this->assertSame(0,VentaAsignacion::count());
        $this->assertSame(0,DB::table('venta_historials')->count());
        $this->assertSame('Amarillo',UnidadProduccion::find(1)->color);
    }

    public function test_asignar_chasis_a_venta_existente_tambien_aplica_la_regla(): void
    {
        $venta=Venta::create(['cliente_id'=>1,'fecha'=>'2026-11-26','estado'=>'confirmada','total'=>100]);
        $detalle=$venta->detalles()->create(['producto_id'=>1,'cantidad'=>2,'precio_unitario'=>100,'subtotal'=>200]);
        $this->get(route('ventas.detalles.asignar',$detalle))->assertOk()->assertSee('name="color"',false);
        $this->post(route('ventas.detalles.asignar.store',$detalle),['unidad_produccion_id'=>1,'color'=>'Rojo','color_original'=>'Amarillo'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Rojo',UnidadProduccion::find(1)->color);
        $this->unidad(2);$this->avance('PINTURA','en_proceso',2);
        $this->post(route('ventas.detalles.asignar.store',$detalle),['unidad_produccion_id'=>2,'color'=>'Rojo','color_original'=>'Amarillo'])->assertSessionHasErrors('color');
        $this->assertSame(1,VentaAsignacion::count());
        $this->assertSame('Amarillo',UnidadProduccion::find(2)->color);
    }
}
