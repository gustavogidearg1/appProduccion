<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\User;
use App\Services\EstadoMantenimiento;
use Illuminate\Support\Facades\{DB,Schema};
class MantenimientoAdminPrueba extends User {
 public function administraAvancesGlobales(): bool { return true; }
}
class MantenimientoTest extends TestCase {
 protected function setUp(): void {
  parent::setUp();
  config(['database.default'=>'sqlite','database.connections.sqlite'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true], 'database.connections.club_comofra'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'session.driver'=>'array']);
  DB::purge('sqlite'); DB::purge('club_comofra');
  (require database_path('migrations/2026_11_13_230000_create_mantenimiento.php'))->up();
  (require database_path('migrations/2026_11_14_000000_create_mantenimiento_fotos.php'))->up();
  (require database_path('migrations/2026_11_14_130000_add_liberacion_mantenimiento.php'))->up();
  (require database_path('migrations/2026_12_26_100000_mantenimiento_fase1.php'))->up();
  (require database_path('migrations/2026_12_27_100000_mantenimiento_controles_movil.php'))->up();
  (require database_path('migrations/2026_12_28_100000_mantenimiento_ordenes_completas.php'))->up();
  Schema::connection('club_comofra')->create('users',function($t){$t->id();$t->string('name');$t->string('email')->nullable();$t->boolean('activo');$t->unsignedBigInteger('company_id');});
  $u=new MantenimientoAdminPrueba; $u->forceFill(['id'=>1,'name'=>'Prueba','activo'=>true,'company_id'=>1]); $this->actingAs($u);
 }
 public function test_graficos_respetan_empresa_y_fechas_de_cierre(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-13'));
  $base=['autor_id'=>1,'autor_nombre'=>'Prueba','company_id'=>1,'titulo'=>'Prueba gráfico','descripcion'=>'Detalle','prioridad'=>'alta','created_at'=>'2026-10-01 00:00:00','updated_at'=>now()];
  DB::table('mantenimiento_ordenes')->insert([
   $base+['estado'=>'pendiente','fecha_compromiso'=>'2026-11-01','fecha_fin'=>null],
   $base+['estado'=>'finalizada','fecha_compromiso'=>null,'fecha_fin'=>'2026-11-05'],
   array_replace($base,['company_id'=>2,'estado'=>'pendiente','fecha_compromiso'=>null,'fecha_fin'=>null])]);
  $this->get('/mantenimiento/ordenes')->assertOk()->assertViewHas('conteos',fn($c)=>$c->sum()==2)
   ->assertViewHas('prioridades',fn($p)=>$p['alta']==1)->assertViewHas('vencidas',1)
   ->assertViewHas('evolucion',fn($e)=>$e[4]['creadas']==2 && $e[5]['finalizadas']==1 && $e[5]['creadas']==0)
   ->assertSee('Evolución mensual')->assertDontSee('@include(');
  $this->travelBack();
 }
 public function test_fechas_no_inventa_y_detecta_vencimiento(): void {
  $this->assertNull(EstadoMantenimiento::calcular(null,30,null,'2026-11-13')['fecha']);
  $this->assertSame('2026-11-12',EstadoMantenimiento::calcular('2026-10-13',30,null,'2026-11-13')['fecha']);
  $this->assertSame('vencida',EstadoMantenimiento::calcular('2026-10-13',30,null,'2026-11-13')['estado']);
 }
 public function test_circuito_preventivo_y_aislamiento(): void {
  $this->post('/mantenimiento/maquinas',['numero'=>'M1','nombre'=>'Prensa','grado'=>1,'estado'=>'activa'])->assertRedirect();
  $id=DB::table('mantenimiento_maquinas')->value('id');
  $this->post("/mantenimiento/maquinas/$id/tareas",['nombre'=>'Lubricar','frecuencia_dias'=>30,'activa'=>1])->assertRedirect();
  $t=DB::table('mantenimiento_tareas')->value('id');
  $this->post("/mantenimiento/maquinas/$id/tareas/$t/registros",['version'=>1,'fecha'=>today()->toDateString(),'intervencion'=>'Lubricación realizada'])->assertRedirect();
  $this->assertSame(1,DB::table('mantenimiento_registros')->count());
  $this->post("/mantenimiento/maquinas/$id/tareas/$t/registros",['version'=>1,'fecha'=>today()->toDateString(),'intervencion'=>'Duplicada'])->assertSessionHasErrors('version');
  $this->get('/mantenimiento')->assertOk()->assertSee('Prensa');
  $this->get("/mantenimiento/maquinas/$id")->assertOk()->assertSee('Lubricación realizada')->assertSee('name="nombre"',false)->assertDontSee("@include(");
  $this->get('/mantenimiento/calendario')->assertOk();
  DB::table('mantenimiento_maquinas')->where('id',$id)->update(['company_id'=>2]);
  $this->get("/mantenimiento/maquinas/$id")->assertNotFound();
 }
 public function test_orden_con_historial_y_cierre(): void {
  $this->post('/mantenimiento/ordenes',['titulo'=>'Falla motor','descripcion'=>'No enciende','prioridad'=>'alta'])->assertRedirect();
  $id=DB::table('mantenimiento_ordenes')->value('id');
  $data=['detalle'=>'Trabajo registrado','fecha'=>today()->toDateString(),'causa_categoria'=>'desgaste'];
  $this->post("/mantenimiento/ordenes/$id",$data+['accion'=>'finalizar','version'=>1])->assertSessionHasErrors('fecha');
  $this->post("/mantenimiento/ordenes/$id",$data+['accion'=>'iniciar','version'=>1])->assertRedirect();
  $this->post("/mantenimiento/ordenes/$id",$data+['accion'=>'finalizar','version'=>2])->assertRedirect();
  $this->assertSame('finalizada',DB::table('mantenimiento_ordenes')->value('estado'));
  $this->assertSame(3,DB::table('mantenimiento_movimientos')->count());
  $this->get('/mantenimiento/ordenes?estado=todas')->assertOk()->assertSee('Falla motor');
  $this->get("/mantenimiento/ordenes/$id")->assertOk();
 }
 public function test_liberacion_exige_prueba_y_permisos_conservando_historia(): void {
  $this->post('/mantenimiento/ordenes',['titulo'=>'Prensa','descripcion'=>'Falla','prioridad'=>'alta'])->assertRedirect();
  $id=DB::table('mantenimiento_ordenes')->value('id');$url="/mantenimiento/ordenes/$id";
  $d=['detalle'=>'Trabajo registrado','fecha'=>today()->toDateString(),'causa_categoria'=>'sin_determinar'];
  $this->post($url,$d+['accion'=>'iniciar','version'=>1])->assertSessionHasNoErrors();
  $this->post($url,$d+['accion'=>'finalizar','version'=>2])->assertSessionHasNoErrors();
  $this->assertSame('pendiente',DB::table('mantenimiento_ordenes')->value('estado_liberacion'));
  $this->get('/mantenimiento/ordenes')->assertOk()->assertSee('Prensa')->assertViewHas('porLiberar',1);
  $this->post($url,$d+['accion'=>'liberar','version'=>3])->assertSessionHasErrors('prueba_funcionamiento');
  $this->post($url,$d+['accion'=>'rechazar','version'=>3,'prueba_funcionamiento'=>'Vibración fuera de criterio'])->assertSessionHasNoErrors();
  $this->assertSame('en_proceso',DB::table('mantenimiento_ordenes')->value('estado'));
  $this->post($url,$d+['accion'=>'finalizar','version'=>4])->assertSessionHasNoErrors();
  DB::table('mantenimiento_ordenes')->where('id',$id)->update(['responsable_id'=>2]);
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Responsable','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $this->post($url,$d+['accion'=>'liberar','version'=>5,'prueba_funcionamiento'=>'Prueba correcta'])->assertForbidden();
  $u=new MantenimientoAdminPrueba;$u->forceFill(['id'=>1,'name'=>'Verificador','activo'=>true,'company_id'=>1]);$this->actingAs($u);
  $this->post($url,$d+['accion'=>'liberar','version'=>5,'prueba_funcionamiento'=>'Prueba bajo carga conforme'])->assertSessionHasNoErrors();
  $this->assertSame('liberada',DB::table('mantenimiento_ordenes')->value('estado_liberacion'));
  $this->assertSame(1,DB::table('mantenimiento_ordenes')->value('liberado_por'));
  $this->get($url)->assertOk()->assertSee('Prueba bajo carga conforme')->assertSee('Vibración fuera de criterio');
 }
 public function test_fotos_correo_edicion_y_anulacion(): void {
  \Illuminate\Support\Facades\Mail::fake();
  \Illuminate\Support\Facades\Storage::fake('local');
  DB::connection('club_comofra')->table('users')->insert([
   ['id'=>1,'name'=>'Autor','email'=>'autor@example.com','activo'=>1,'company_id'=>1],
   ['id'=>2,'name'=>'Responsable','email'=>'responsable@example.com','activo'=>1,'company_id'=>1]]);
  $this->post('/mantenimiento/ordenes',['titulo'=>'Motor','descripcion'=>'Falla inicial','prioridad'=>'alta','responsable_id'=>2,'fotos'=>[\Illuminate\Http\UploadedFile::fake()->createWithContent('antes.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS1sAAAAASUVORK5CYII='))]])->assertRedirect()->assertSessionHasNoErrors();
  $id=DB::table('mantenimiento_ordenes')->value('id');
  \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\MantenimientoAsignado::class,fn($m)=>$m->hasTo('responsable@example.com') && $m->hasCc('autor@example.com'));
  $foto=DB::table('mantenimiento_fotos')->first();
  $this->get("/mantenimiento/ordenes/$id/fotos/$foto->id")->assertOk();
  $base=['fecha'=>today()->toDateString(),'detalle'=>'Cambio registrado','causa_categoria'=>'rotura'];
  $this->post("/mantenimiento/ordenes/$id",$base+['accion'=>'editar','version'=>1,'titulo'=>'Motor corregido','descripcion'=>'Detalle corregido','prioridad'=>'media'])->assertSessionHasNoErrors();
  $this->assertSame('Motor corregido',DB::table('mantenimiento_ordenes')->value('titulo'));
  $this->post("/mantenimiento/ordenes/$id",$base+['accion'=>'iniciar','version'=>2])->assertSessionHasNoErrors();
  $this->post("/mantenimiento/ordenes/$id",$base+['accion'=>'finalizar','version'=>3,'fotos'=>[\Illuminate\Http\UploadedFile::fake()->createWithContent('despues.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS1sAAAAASUVORK5CYII='))]])->assertSessionHasNoErrors();
  $this->assertSame(1,DB::table('mantenimiento_fotos')->where('tipo','final')->count());
  $this->post("/mantenimiento/ordenes/$id",$base+['accion'=>'reabrir','version'=>4])->assertSessionHasNoErrors();
  $this->post("/mantenimiento/ordenes/$id",$base+['accion'=>'anular','version'=>5])->assertSessionHasNoErrors();
  $this->assertSame('anulada',DB::table('mantenimiento_ordenes')->value('estado'));
  DB::table('mantenimiento_ordenes')->where('id',$id)->update(['company_id'=>2]);
  $this->get("/mantenimiento/ordenes/$id/fotos/$foto->id")->assertNotFound();
 }
 public function test_mis_tareas_ordenes_preventivos_y_decisiones(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 10:00'));
  $m1=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1301','nombre'=>'Autoelevador 1','grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $m2=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1302','nombre'=>'Puente grúa','grado'=>1,'estado'=>'activa','bloqueo'=>'frenada','bloqueo_desde'=>now(),'bloqueo_motivo'=>'Cable dañado','created_at'=>now(),'updated_at'=>now()]);
  $tarea=fn($n,$m)=>DB::table('mantenimiento_tareas')->insertGetId(['maquina_id'=>$m,'nombre'=>$n,'frecuencia_dias'=>30,'activa'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $t1=$tarea('Engrasar mástil',$m1); $t2=$tarea('Revisar cables',$m2); $t3=$tarea('Al día',$m1); $tarea('Sin historial',$m1);
  foreach ([[$t1,'2026-11-01'],[$t2,'2026-11-30'],[$t3,'2026-12-20']] as [$t,$f]) DB::table('mantenimiento_registros')->insert(['tarea_id'=>$t,'fecha'=>$f,'intervencion'=>'Hecho','autor_id'=>1,'autor_nombre'=>'Prueba']);
  $o=['company_id'=>1,'autor_id'=>1,'autor_nombre'=>'Prueba','descripcion'=>'Detalle','estado_liberacion'=>null,'created_at'=>now(),'updated_at'=>now()];
  DB::table('mantenimiento_ordenes')->insert([
   $o+['titulo'=>'Mía vencida','prioridad'=>'alta','estado'=>'pendiente','responsable_id'=>1,'responsable_nombre'=>'Prueba','fecha_compromiso'=>'2026-12-20','maquina_id'=>$m1],
   $o+['titulo'=>'De otro','prioridad'=>'media','estado'=>'en_proceso','responsable_id'=>2,'responsable_nombre'=>'Responsable','fecha_compromiso'=>null,'maquina_id'=>null],
   $o+['titulo'=>'Sin asignar','prioridad'=>'media','estado'=>'pendiente','responsable_id'=>null,'responsable_nombre'=>null,'fecha_compromiso'=>null,'maquina_id'=>null],
   array_replace($o,['estado_liberacion'=>'pendiente'])+['titulo'=>'Para liberar','prioridad'=>'baja','estado'=>'finalizada','responsable_id'=>2,'responsable_nombre'=>'Responsable','fecha_compromiso'=>null,'maquina_id'=>$m1],
   array_replace($o,['company_id'=>2])+['titulo'=>'Otra empresa','prioridad'=>'alta','estado'=>'pendiente','responsable_id'=>1,'responsable_nombre'=>'Prueba','fecha_compromiso'=>null,'maquina_id'=>null]]);
  $this->get('/mantenimiento/mis-tareas')->assertOk()
   ->assertViewHas('misOrdenes',fn($c)=>$c->pluck('titulo')->all()===['Mía vencida'])
   ->assertViewHas('preventivos',fn($c)=>$c->pluck('nombre')->all()===['Engrasar mástil','Revisar cables'])
   ->assertViewHas('sinFecha',1)->assertViewHas('sinResponsable',fn($c)=>$c->pluck('titulo')->all()===['Sin asignar'])
   ->assertViewHas('porLiberar',fn($c)=>$c->pluck('titulo')->all()===['Para liberar'])->assertViewHas('frenados',fn($c)=>$c->count()===1)
   ->assertSee('Venció hace 26 días')->assertSee('Vence el 30/12')->assertSee('Frenado: no usar')->assertDontSee('Otra empresa')->assertDontSee('@include(');
  // Registro rápido con falla: guarda el preventivo y lleva a la orden de ese equipo, con el título cargado.
  $r=$this->post("/mantenimiento/maquinas/$m1/tareas/$t1/registros",['version'=>1,'fecha'=>'2026-12-27','intervencion'=>'Realizado según instrucciones, sin novedades.','horas'=>'0.5','falla'=>'1','tarea_form'=>$t1]);
  $r->assertRedirect(route('mantenimiento.ordenes.nueva',['maquina_id'=>$m1,'titulo'=>'Falla en preventivo: Engrasar mástil']));
  $this->assertSame(2,DB::table('mantenimiento_registros')->where('tarea_id',$t1)->count());
  $this->get(route('mantenimiento.ordenes.nueva',['maquina_id'=>$m1,'titulo'=>'Falla en preventivo: Engrasar mástil']))->assertOk()->assertSee('value="Falla en preventivo: Engrasar mástil"',false);
  $this->get('/mantenimiento/mis-tareas')->assertViewHas('preventivos',fn($c)=>$c->pluck('nombre')->all()===['Revisar cables']);
  // Sin sector Mantenimiento: solo sus órdenes, sin preventivos ni decisiones.
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Responsable','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $this->get('/mantenimiento/mis-tareas')->assertOk()->assertViewHas('misOrdenes',fn($c)=>$c->pluck('titulo')->all()===['De otro'])
   ->assertDontSee('Preventivos para hacer')->assertDontSee('Para decidir');
  $this->post("/mantenimiento/maquinas/$m1/tareas/$t2/registros",['version'=>1,'fecha'=>'2026-12-27','intervencion'=>'x'])->assertForbidden();
  $this->travelBack();
 }
 public function test_orden_completa_parada_repuestos_causa_e_informe(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 15:00:00'));
  $this->post('/mantenimiento/maquinas',['numero'=>'A1','nombre'=>'Autoelevador','grado'=>1,'estado'=>'activa'])->assertRedirect();
  $maq=DB::table('mantenimiento_maquinas')->value('id');
  $this->post('/mantenimiento/ordenes',['maquina_id'=>$maq,'titulo'=>'Pierde aceite','descripcion'=>'Mancha bajo el mástil','prioridad'=>'alta','tipo'=>'correctiva'])->assertSessionHasNoErrors();
  $id=DB::table('mantenimiento_ordenes')->value('id'); $url="/mantenimiento/ordenes/$id";
  $this->assertSame('correctiva',DB::table('mantenimiento_ordenes')->value('tipo'));
  $this->get($url)->assertOk()->assertSee('Parada del equipo')->assertSee('Sin dato');
  // Parada: no se aceptan fechas futuras ni fin antes del inicio.
  $this->post("$url/parada",['version'=>1,'equipo_parado'=>1,'parada_inicio'=>'2026-12-29T08:00'])->assertSessionHasErrors('parada_inicio');
  $this->post("$url/parada",['version'=>1,'equipo_parado'=>1,'parada_inicio'=>'2026-12-28T08:00','parada_fin'=>'2026-12-28T07:00'])->assertSessionHasErrors('parada_fin');
  $this->post("$url/parada",['version'=>1,'equipo_parado'=>1,'parada_inicio'=>'2026-12-28T08:00'])->assertSessionHasNoErrors();
  $this->assertSame('2026-12-28 08:00:00',DB::table('mantenimiento_ordenes')->value('parada_inicio'));
  // Repuestos: se agregan y se quitan con motivo, sin borrarse.
  $this->post("$url/repuestos",['descripcion'=>'Retén hidráulico','codigo'=>'RH-40','cantidad'=>2,'unidad'=>'u','fecha'=>'2026-12-28'])->assertSessionHasNoErrors();
  $this->post("$url/repuestos",['descripcion'=>'Aceite hidráulico','cantidad'=>4.5,'unidad'=>'l','fecha'=>'2026-12-28'])->assertSessionHasNoErrors();
  $this->post("$url/repuestos",['descripcion'=>'','cantidad'=>0,'unidad'=>'u','fecha'=>'2026-12-28'])->assertSessionHasErrors(['descripcion','cantidad']);
  $r=DB::table('mantenimiento_orden_repuestos')->where('descripcion','Aceite hidráulico')->value('id');
  $this->post("$url/repuestos/$r/quitar",[])->assertSessionHasErrors('motivo');
  $this->post("$url/repuestos/$r/quitar",['motivo'=>'Se cargó por error'])->assertSessionHasNoErrors();
  $this->assertSame(2,DB::table('mantenimiento_orden_repuestos')->count());
  $this->assertSame(1,DB::table('mantenimiento_orden_repuestos')->whereNull('anulado_en')->count());
  // Trabajo con horas-hombre y cierre: exige causa y el fin de la parada.
  $base=['fecha'=>'2026-12-28','detalle'=>'Se cambió el retén del cilindro'];
  $this->post($url,$base+['accion'=>'iniciar','version'=>2])->assertSessionHasNoErrors();
  $this->post($url,$base+['accion'=>'nota','version'=>3,'horas'=>2.5])->assertSessionHasNoErrors();
  $this->post($url,$base+['accion'=>'finalizar','version'=>4,'horas'=>1])->assertSessionHasErrors('causa_categoria');
  $this->post($url,$base+['accion'=>'finalizar','version'=>4,'causa_categoria'=>'desgaste'])->assertSessionHasErrors('parada_fin');
  $this->post($url,$base+['accion'=>'finalizar','version'=>4,'causa_categoria'=>'desgaste','parada_fin'=>'2026-12-28T06:00'])->assertSessionHasErrors('parada_fin');
  $this->post($url,$base+['accion'=>'finalizar','version'=>4,'horas'=>1,'causa_categoria'=>'desgaste','causa_detalle'=>'Retén vencido','accion_preventiva'=>'Revisar retenes cada 500 h','parada_fin'=>'2026-12-28T14:30'])->assertSessionHasNoErrors();
  $o=DB::table('mantenimiento_ordenes')->find($id);
  $this->assertSame(['finalizada','desgaste','Se cambió el retén del cilindro','2026-12-28 14:30:00'],[$o->estado,$o->causa_categoria,$o->solucion,$o->parada_fin]);
  $this->assertSame(6.5,\App\Http\Controllers\MantenimientoController::horasParada($o));
  $this->get($url)->assertOk()->assertSee('6,5 h')->assertSee('3,5 h')->assertSee('Retén hidráulico')->assertSee('Desgaste normal por uso')->assertSee('Revisar retenes cada 500 h');
  $this->get("$url/informe")->assertOk()->assertSee('OT-'.$id)->assertSee('RH-40')->assertSee('Retén vencido')->assertSee('quitado: Se cargó por error');
  // Liberada, la orden ya no admite repuestos ni cambios de parada.
  $this->post($url,$base+['accion'=>'liberar','version'=>5,'prueba_funcionamiento'=>'Sin pérdidas tras 30 min bajo carga'])->assertSessionHasNoErrors();
  $this->post("$url/repuestos",['descripcion'=>'Otro','cantidad'=>1,'unidad'=>'u','fecha'=>'2026-12-28'])->assertSessionHasErrors('accion');
  $this->travelBack();
 }
}
