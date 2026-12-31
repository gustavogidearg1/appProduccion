<?php
namespace Tests\Feature;

use App\Models\{UnidadControlCalidad, User, AvanceProduccion};
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class CalidadCargaRapidaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite=['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true];
        config(['database.default'=>'sqlite','database.connections.sqlite'=>$sqlite,'database.connections.cotizador'=>$sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('users',fn($t)=>$t->id());
        Schema::create('planes_produccion',function($t){$t->id();$t->integer('numero');$t->string('estado');});
        Schema::create('plan_productos',function($t){$t->id();$t->integer('plan_produccion_id');$t->integer('producto_id');});
        Schema::create('unidades_produccion',function($t){$t->id();$t->integer('plan_producto_id');$t->string('estado');$t->string('chasis');$t->integer('calidad_revision_id')->nullable();$t->dateTime('calidad_fijada_at')->nullable();$t->timestamps();});
        Schema::create('etapas_produccion',function($t){$t->id();$t->string('codigo');$t->string('nombre');$t->string('alcance');$t->integer('orden');$t->boolean('activo');});
        Schema::create('avances_produccion',function($t){$t->id();$t->integer('unidad_produccion_id')->nullable();$t->integer('plan_produccion_id')->nullable();$t->integer('etapa_id');$t->string('estado');$t->integer('iniciado_por')->nullable();$t->dateTime('fecha_inicio')->nullable();$t->dateTime('fecha_fin')->nullable();$t->integer('finalizado_por')->nullable();$t->timestamps();});
        Schema::create('entregas_unidad',function($t){$t->id();$t->integer('unidad_produccion_id');});
        (require base_path('database/migrations/2026_10_27_180000_create_avances_correcciones_table.php'))->up();
        Schema::create('controles_calidad',function($t){$t->id();$t->string('nombre');});
        Schema::create('unidad_controles_calidad',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_calidad_id');$t->integer('etapa_produccion_id');$t->text('definicion');$t->string('resultado');$t->text('valor')->nullable();$t->text('observaciones')->nullable();$t->string('operario')->nullable();$t->string('instrumento')->nullable();$t->string('criterio_medicion')->nullable();$t->string('evidencia_path')->nullable();$t->integer('user_id')->nullable();$t->dateTime('fecha_control')->nullable();$t->timestamps();});
        Schema::create('calidad_respuestas_historial',function($t){$t->id();$t->integer('unidad_produccion_id');$t->integer('control_unidad_id');$t->string('responsable');$t->text('motivo');$t->text('anterior');$t->text('nuevo');$t->timestamps();});
        Schema::create('calidad_documentos',function($t){$t->id();$t->integer('familia_id');$t->string('codigo');$t->string('nombre');});
        Schema::create('calidad_revisiones',function($t){$t->id();$t->integer('documento_id');$t->string('estado');});
        Schema::connection('cotizador')->create('productos',function($t){$t->id();$t->string('nombre');$t->integer('familia_id');});
        DB::connection('cotizador')->table('productos')->insert(['id'=>1,'nombre'=>'Implemento de prueba','familia_id'=>1]);
        DB::table('planes_produccion')->insert(['id'=>1,'numero'=>934,'estado'=>'abierto']);
        DB::table('plan_productos')->insert(['id'=>1,'plan_produccion_id'=>1,'producto_id'=>1]);
        DB::table('unidades_produccion')->insert(['id'=>1,'plan_producto_id'=>1,'estado'=>'planificada','chasis'=>'20237','calidad_fijada_at'=>'2026-11-01 00:00:00']);
        DB::table('etapas_produccion')->insert(['id'=>1,'codigo'=>'ARMADO','nombre'=>'Armado','alcance'=>'unidad','orden'=>1,'activo'=>true]);
        foreach ([1=>'si_no',2=>'si_no',3=>'valor',4=>'texto',5=>'valor',6=>'si_no'] as $id=>$tipo) {
            DB::table('controles_calidad')->insert(['id'=>$id,'nombre'=>'Control '.$id]);
            UnidadControlCalidad::create(['unidad_produccion_id'=>1,'control_calidad_id'=>$id,'etapa_produccion_id'=>1,'resultado'=>$id===6 ? 'observado':'pendiente',
                'fecha_control'=>$id===6 ? '2026-11-01':null,'observaciones'=>$id===6 ? 'Revisar defecto':null,
                'definicion'=>json_encode(['nombre'=>'Control '.$id,'tipo_respuesta'=>$tipo,'obligatorio'=>true,'seccion'=>'Chasis','min'=>$id===3 ? 1:null,'max'=>$id===3 ? 10:null,'espesor'=>$id===5])]);
        }
        $user=new User;$user->setRawAttributes(['id'=>7,'name'=>'Usuario de calidad','activo'=>true]);$this->actingAs($this->conSectores($user));
    }

    private function otroChasis(): void
    {
        DB::table('unidades_produccion')->insert(['id'=>2,'plan_producto_id'=>1,'estado'=>'planificada','chasis'=>'20238','calidad_fijada_at'=>'2026-11-01 00:00:00']);
        foreach(UnidadControlCalidad::where('unidad_produccion_id',1)->get() as $r){$c=$r->replicate();$c->unidad_produccion_id=2;$c->save();}
    }
    public function test_conserva_filtro_y_abre_seccion_de_etapa_actual(): void
    {
        $this->get(route('planes.productos.unidades.calidad',[1,1,1]))->assertOk()->assertSee('value="Chasis" selected',false);
        $this->enviar([1],['rapido_seccion'=>'Chasis'])->assertRedirect(route('planes.productos.unidades.calidad',[1,1,1,'seccion'=>'Chasis']));
    }
    public function test_grupo_solo_pendientes_compatibles_sin_copiar_mediciones(): void
    {
        $this->otroChasis();
        $version=hash('sha256',json_encode(UnidadControlCalidad::where('unidad_produccion_id',1)->orderBy('id')->get()->map(fn($r)=>$r->getRawOriginal())->values()->all()));
        $this->enviar([1,3],['version'=>$version,'otros_chasis'=>[2],'confirmar_grupo'=>1,'rapido_controles'=>[3=>['valor'=>'5']]])->assertSessionHasNoErrors();
        $this->assertSame('aprobado',UnidadControlCalidad::where('unidad_produccion_id',2)->where('control_calidad_id',1)->first()->resultado);
        $this->assertSame('pendiente',UnidadControlCalidad::where('unidad_produccion_id',2)->where('control_calidad_id',3)->first()->resultado);
        $this->assertSame('observado',UnidadControlCalidad::where('unidad_produccion_id',2)->where('control_calidad_id',6)->first()->resultado);
        $this->assertSame(1,DB::table('calidad_respuestas_historial')->where('unidad_produccion_id',2)->count());
    }
    public function test_grupo_exige_confirmacion_y_rechaza_otro_producto_sin_guardar_origen(): void
    {
        $this->enviar([1],['otros_chasis'=>[2]])->assertSessionHasErrors('confirmar_grupo');
        $this->enviar([1],['otros_chasis'=>[999],'confirmar_grupo'=>1])->assertSessionHasErrors('otros_chasis');
        $this->assertSame('pendiente',UnidadControlCalidad::find(1)->resultado);
    }

    public function test_grupo_preserva_registros_y_definiciones_distintas_y_rechaza_cerrados(): void
    {
        $this->otroChasis();
        $r=UnidadControlCalidad::where('unidad_produccion_id',2)->where('control_calidad_id',1)->first();
        $r->update(['resultado'=>'observado','fecha_control'=>'2026-11-01','observaciones'=>'Defecto propio']);
        $otro=UnidadControlCalidad::where('unidad_produccion_id',2)->where('control_calidad_id',2)->first();
        $def=json_decode($otro->definicion,true);$def['nombre']='Otra revision';$otro->update(['definicion'=>json_encode($def)]);
        $version=fn()=>hash('sha256',json_encode(UnidadControlCalidad::where('unidad_produccion_id',1)->orderBy('id')->get()->map(fn($r)=>$r->getRawOriginal())->values()->all()));
        $this->enviar([1,2],['version'=>$version(),'otros_chasis'=>[2],'confirmar_grupo'=>1])->assertSessionHasNoErrors();
        $this->assertSame('observado',$r->fresh()->resultado);
        $this->assertSame('pendiente',$otro->fresh()->resultado);
        DB::table('unidades_produccion')->where('id',2)->update(['estado'=>'entregada']);
        $this->enviar([3],['version'=>$version(),'otros_chasis'=>[2],'confirmar_grupo'=>1,'rapido_controles'=>[3=>['valor'=>'5']]])->assertSessionHasErrors('otros_chasis');
        $this->assertSame('pendiente',UnidadControlCalidad::find(3)->resultado);
    }
    private function version(): string
    {
        return hash('sha256',json_encode(UnidadControlCalidad::orderBy('id')->get()->map(fn($r)=>$r->getRawOriginal())->values()->all()));
    }
    private function enviar(array $ids, array $extra=[])
    {
        return $this->from(route('planes.productos.unidades.calidad',[1,1,1]))->put(route('planes.productos.unidades.calidad.update',[1,1,1]),$extra+[
            'modo'=>'rapido','version'=>$this->version(),'rapido_ids'=>$ids,'rapido_fecha'=>'2026-11-01','rapido_operario'=>'Legajo 123',
        ]);
    }

    public function test_aprueba_varios_con_una_fecha_y_legajo_sin_modificar_los_no_seleccionados(): void
    {
        $this->enviar([1,2])->assertRedirect()->assertSessionHasNoErrors();
        foreach ([1,2] as $id) {
            $r=UnidadControlCalidad::find($id);
            $this->assertSame('aprobado',$r->resultado);
            $this->assertSame('2026-11-01',$r->fecha_control->format('Y-m-d'));
            $this->assertSame('Legajo 123',$r->operario);
        }
        $this->assertSame('pendiente',UnidadControlCalidad::find(3)->resultado);
        $this->assertSame('observado',UnidadControlCalidad::find(6)->resultado);
        $this->assertSame(2,DB::table('calidad_respuestas_historial')->count());
        $this->assertSame(['Registro de autocontrol'],DB::table('calidad_respuestas_historial')->distinct()->pluck('motivo')->all());
    }
    public function test_medicion_fuera_de_rango_revierte_el_grupo_completo_y_conserva_lo_ingresado(): void
    {
        $this->enviar([1,3],['rapido_controles'=>[3=>['valor'=>'99']]])->assertSessionHasErrors('controles')->assertSessionHasInput('rapido_operario','Legajo 123');
        $this->assertSame('pendiente',UnidadControlCalidad::find(1)->resultado);
        $this->assertSame(0,DB::table('calidad_respuestas_historial')->count());
        $this->enviar([1,3,4,5],['rapido_controles'=>[3=>['valor'=>'5'],4=>['valor'=>'SERIE-ABC'],5=>['valor'=>'60','criterio_medicion'=>'color']]])->assertSessionHasNoErrors();
        $this->assertSame('SERIE-ABC',UnidadControlCalidad::find(4)->valor);
        $this->assertSame('color',UnidadControlCalidad::find(5)->criterio_medicion);
    }
    public function test_no_aprueba_mediciones_o_series_vacias_y_espesor_exige_criterio(): void
    {
        foreach ([3,4,5] as $id) $this->enviar([$id])->assertSessionHasErrors('controles');
        $this->enviar([5],['rapido_controles'=>[5=>['valor'=>'60']]])->assertSessionHasErrors('controles');
        $this->assertSame(0,DB::table('calidad_respuestas_historial')->count());
    }
    public function test_exige_seleccion_fecha_y_legajo_y_no_reemplaza_resultados_previos(): void
    {
        $this->enviar([])->assertSessionHasErrors('rapido_ids');
        $this->enviar([1],['rapido_operario'=>''])->assertSessionHasErrors('rapido_operario');
        $this->enviar([1],['rapido_fecha'=>''])->assertSessionHasErrors('rapido_fecha');
        $this->enviar([1],['rapido_fecha'=>today()->addDays(2)->format('Y-m-d')])->assertSessionHasErrors('rapido_fecha');
        $this->enviar([6])->assertSessionHasErrors('rapido_ids');
        $this->assertSame('observado',UnidadControlCalidad::find(6)->resultado);
        $this->enviar([1])->assertSessionHasNoErrors();
        $this->enviar([1,2])->assertSessionHasErrors('rapido_ids');
        $this->assertSame('pendiente',UnidadControlCalidad::find(2)->resultado);
    }
    public function test_version_vieja_y_control_de_otro_chasis_no_se_guardan(): void
    {
        $version=$this->version();
        UnidadControlCalidad::find(2)->update(['observaciones'=>'Cambio simultaneo']);
        $this->enviar([1],['version'=>$version])->assertSessionHasErrors('version');
        $otro=UnidadControlCalidad::create(['unidad_produccion_id'=>2,'control_calidad_id'=>1,'etapa_produccion_id'=>1,'resultado'=>'pendiente','definicion'=>'{}']);
        $this->enviar([$otro->id])->assertSessionHasErrors('rapido_ids');
        $this->assertSame('pendiente',UnidadControlCalidad::find(1)->resultado);
    }
    public function test_pantalla_ofrece_carga_rapida_y_conserva_la_carga_individual(): void
    {
        $this->get(route('planes.productos.unidades.calidad',[1,1,1]))->assertOk()->assertSee('Seleccionar todos los pendientes')->assertSee('Aprobar controles seleccionados')->assertSee('Guardar autocontrol');
        DB::table('planes_produccion')->update(['estado'=>'cancelado']);
        $this->enviar([1])->assertStatus(422);
        $this->get(route('planes.productos.unidades.calidad',[1,1,1]))->assertOk()->assertDontSee('Aprobar controles seleccionados');
    }
    public function test_filtro_por_seccion_y_resultados_compartidos_en_individuales(): void
    {
        $control=UnidadControlCalidad::find(2);
        $def=json_decode($control->definicion,true);$def['seccion']='Terminacion';
        $control->update(['definicion'=>json_encode($def)]);
        $this->enviar([1])->assertSessionHasNoErrors();
        $respuesta=$this->get(route('planes.productos.unidades.calidad',[1,1,1]))->assertOk();
        $dom=new \DOMDocument;@$dom->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());$xpath=new \DOMXPath($dom);
        foreach ([
            '//details[@id="carga-rapida-calidad" and @open]',
            '//details[@id="controles-individuales" and not(@open)]',
            '//select[@id="rapido-seccion"]/option[@value="Terminacion"]',
            '//tr[@data-control-rapido and @data-seccion="Terminacion"]',
            '//select[@name="controles[1][resultado]"]/option[@value="aprobado" and @selected]',
            '//input[@name="controles[1][fecha_control]" and @value="2026-11-01"]',
            '//input[@name="controles[1][operario]" and @value="Legajo 123"]',
        ] as $consulta) $this->assertSame(1,$xpath->query($consulta)->length,$consulta);
        $this->assertSame(0,$xpath->query('//input[@name="rapido_ids[]" and @value="1"]')->length);
    }
    public function test_completar_controles_mantiene_el_avance_normal_sin_iniciar_etapas_nuevas(): void
    {
        DB::table('unidad_controles_calidad')->whereIn('id',[3,4,5,6])->delete();
        AvanceProduccion::create(['unidad_produccion_id'=>1,'etapa_id'=>1,'estado'=>'en_proceso']);
        $this->enviar([1,2])->assertSessionHasNoErrors();
        $this->assertSame('completada',AvanceProduccion::first()->estado);
        $this->assertSame(1,AvanceProduccion::count());
    }
    public function test_formulario_individual_conserva_sus_validaciones_y_motivo_de_correccion(): void
    {
        $url=route('planes.productos.unidades.calidad.update',[1,1,1]);
        $input=['resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 123'];
        $this->put($url,['version'=>$this->version(),'controles'=>[1=>$input]])->assertSessionHasNoErrors();
        $this->assertSame('aprobado',UnidadControlCalidad::find(1)->resultado);
        $this->assertSame('pendiente',UnidadControlCalidad::find(2)->resultado);
        $input['valor']='Detalle corregido';
        $this->put($url,['version'=>$this->version(),'controles'=>[1=>$input]])->assertSessionHasErrors('controles');
        $this->put($url,['version'=>$this->version(),'controles'=>[1=>$input],'motivo_correccion'=>'Corregir detalle'])->assertSessionHasNoErrors();
        $this->assertSame('Detalle corregido',UnidadControlCalidad::find(1)->valor);
        $this->assertSame(2,DB::table('calidad_respuestas_historial')->count());
    }

    public function test_criterio_color_predeterminado_respeta_gris_guardado(): void
    {
        $r=UnidadControlCalidad::find(1);$def=json_decode($r->definicion,true);$def['obligatorio']=false;$r->update(['definicion'=>json_encode($def)]);
        $url=route('planes.productos.unidades.calidad',[1,1,1]);
        $respuesta=$this->get($url)->assertOk()->assertSee('Seleccionar todos los pendientes')->assertDontSee('Seleccionar todos los pendientes no obligatorios');
        $dom=new \DOMDocument;@$dom->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//select[@name="rapido_controles[5][criterio_medicion]"]/option[@value="color" and @selected]')->length);
        $this->assertSame(1,$xpath->query('//select[@name="controles[5][criterio_medicion]"]/option[@value="color" and @selected]')->length);
        UnidadControlCalidad::find(5)->update(['criterio_medicion'=>'gris']);
        $html=$this->get($url)->assertOk()->getContent();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//select[@name="rapido_controles[5][criterio_medicion]"]/option[@value="gris" and @selected]')->length);
        $this->assertSame(1,$xpath->query('//select[@name="controles[5][criterio_medicion]"]/option[@value="gris" and @selected]')->length);
    }

    private function prepararCierreCalidad(): void
    {
        DB::table('etapas_produccion')->insert([
            ['id'=>2,'codigo'=>'TERMINADO','nombre'=>'Terminado','alcance'=>'unidad','orden'=>2,'activo'=>true],
            ['id'=>3,'codigo'=>'OK_CALIDAD','nombre'=>'OK Calidad','alcance'=>'unidad','orden'=>3,'activo'=>true],
            ['id'=>4,'codigo'=>'ENTREGADO','nombre'=>'Entregado','alcance'=>'unidad','orden'=>4,'activo'=>true],
        ]);
        foreach ([1,2] as $id) AvanceProduccion::create(['unidad_produccion_id'=>1,'etapa_id'=>$id,'estado'=>'completada','fecha_inicio'=>'2026-10-30','fecha_fin'=>'2026-10-31']);
        UnidadControlCalidad::query()->update(['resultado'=>'aprobado','fecha_control'=>'2026-11-01 00:00:00','operario'=>'Legajo 123']);
        UnidadControlCalidad::find(1)->update(['resultado'=>'pendiente','fecha_control'=>null,'operario'=>null]);
    }
    private function avanceOk() {return AvanceProduccion::where('unidad_produccion_id',1)->where('etapa_id',3)->first();}

    public function test_ultimo_control_rapido_cierra_ok_calidad_y_marca_terminada_sin_entregar(): void
    {
        $this->prepararCierreCalidad();
        $this->enviar([1])->assertSessionHasNoErrors()->assertSessionHas('success',fn($m)=>str_contains($m,'OK Calidad completada automaticamente'));
        $ok=$this->avanceOk();
        $this->assertSame('completada',$ok->estado);
        $this->assertSame('2026-11-01',$ok->fecha_inicio->format('Y-m-d'));
        $this->assertSame('2026-11-01',$ok->fecha_fin->format('Y-m-d'));
        $this->assertSame('terminada',DB::table('unidades_produccion')->value('estado'));
        $this->assertSame(0,DB::table('entregas_unidad')->count());
        $this->assertSame(0,AvanceProduccion::where('etapa_id',4)->count());
        $this->assertSame(1,DB::table('avances_correcciones')->where('etapa_id',3)->count());
        $this->assertSame(1,DB::table('calidad_respuestas_historial')->count());
    }
    public function test_etapas_previas_pendientes_y_obligatorios_observados_impiden_el_cierre(): void
    {
        $this->prepararCierreCalidad();
        AvanceProduccion::where('etapa_id',2)->update(['estado'=>'pendiente','fecha_inicio'=>null,'fecha_fin'=>null]);
        $this->enviar([1])->assertSessionHasNoErrors();
        $this->assertNull($this->avanceOk());
        AvanceProduccion::where('etapa_id',2)->update(['estado'=>'completada','fecha_inicio'=>'2026-10-30','fecha_fin'=>'2026-10-31']);
        UnidadControlCalidad::find(6)->update(['resultado'=>'observado']);
        $this->put(route('planes.productos.unidades.calidad.update',[1,1,1]),['version'=>$this->version(),'controles'=>[1=>['resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 123']]])->assertSessionHasNoErrors();
        $this->assertNull($this->avanceOk());
        $this->put(route('planes.productos.unidades.calidad.update',[1,1,1]),['version'=>$this->version(),'motivo_correccion'=>'Defecto resuelto','controles'=>[6=>['resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 123','observaciones'=>'Defecto resuelto']]])->assertSessionHasNoErrors();
        $this->assertSame('completada',$this->avanceOk()->estado);
    }
    public function test_pendiente_opcional_no_bloquea_pero_sin_obligatorios_no_se_aprueba_automaticamente(): void
    {
        $this->prepararCierreCalidad();
        $r=UnidadControlCalidad::find(6);$def=json_decode($r->definicion,true);$def['obligatorio']=false;$r->update(['resultado'=>'pendiente','fecha_control'=>null,'definicion'=>json_encode($def)]);
        $this->enviar([1])->assertSessionHasNoErrors();
        $this->assertSame('completada',$this->avanceOk()->estado);
        $this->assertSame('pendiente',$r->fresh()->resultado);
    }
    public function test_fecha_de_cierre_respeta_fin_previo_e_inicio_existente_y_no_duplica(): void
    {
        $this->prepararCierreCalidad();
        AvanceProduccion::where('etapa_id',2)->update(['fecha_fin'=>'2026-11-02']);
        AvanceProduccion::create(['unidad_produccion_id'=>1,'etapa_id'=>3,'estado'=>'en_proceso','fecha_inicio'=>'2026-11-03','iniciado_por'=>55]);
        $this->enviar([1])->assertSessionHasNoErrors();
        $ok=$this->avanceOk();
        $this->assertSame('2026-11-03',$ok->fecha_inicio->format('Y-m-d'));
        $this->assertSame('2026-11-03',$ok->fecha_fin->format('Y-m-d'));
        $this->assertSame(55,$ok->iniciado_por);
        $antes=$ok->getRawOriginal();
        $this->put(route('planes.productos.unidades.calidad.update',[1,1,1]),['version'=>$this->version(),'controles'=>[1=>['resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 123']]])->assertSessionHasNoErrors();
        $this->assertSame($antes,$this->avanceOk()->getRawOriginal());
        $this->assertSame(1,DB::table('avances_correcciones')->where('etapa_id',3)->count());
    }
    public function test_armado_heredado_del_plan_tambien_cuenta_como_etapa_previa_completa(): void
    {
        $this->prepararCierreCalidad();
        AvanceProduccion::where('etapa_id',1)->delete();
        DB::table('etapas_produccion')->insert(['id'=>5,'codigo'=>'LINEA_MONTAJE','nombre'=>'Linea de montaje','alcance'=>'plan','orden'=>0,'activo'=>true]);
        AvanceProduccion::create(['plan_produccion_id'=>1,'etapa_id'=>5,'estado'=>'completada','fecha_inicio'=>'2026-10-30','fecha_fin'=>'2026-10-31']);
        $this->enviar([1])->assertSessionHasNoErrors();
        $this->assertSame('completada',$this->avanceOk()->estado);
        $this->assertSame(0,AvanceProduccion::where('unidad_produccion_id',1)->where('etapa_id',1)->count());
    }
    public function test_no_cierra_ok_sin_controles_obligatorios_y_lo_cierra_despues_de_la_entrega(): void
    {
        $this->prepararCierreCalidad();
        foreach(UnidadControlCalidad::all() as $r){$def=json_decode($r->definicion,true);$def['obligatorio']=false;$r->update(['definicion'=>json_encode($def)]);}
        $this->enviar([1])->assertSessionHasNoErrors();
        $this->assertNull($this->avanceOk());
        $r=UnidadControlCalidad::find(1);$def=json_decode($r->definicion,true);$def['obligatorio']=true;$r->update(['definicion'=>json_encode($def)]);
        // Entregada sin exigir calidad (EntregaUnidadController::EXIGE_CALIDAD): la calidad se completa después.
        DB::table('entregas_unidad')->insert(['unidad_produccion_id'=>1]);
        $estadoAntes=DB::table('unidades_produccion')->where('id',1)->value('estado');
        $this->put(route('planes.productos.unidades.calidad.update',[1,1,1]),['version'=>$this->version(),'controles'=>[1=>['resultado'=>'aprobado','fecha_control'=>'2026-11-01','operario'=>'Legajo 123']]])->assertSessionHasNoErrors();
        $this->assertSame('completada',$this->avanceOk()?->estado);
        // La unidad entregada no vuelve a "terminada".
        $this->assertSame($estadoAntes,DB::table('unidades_produccion')->where('id',1)->value('estado'));
    }

}
