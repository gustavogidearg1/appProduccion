<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\User;
use App\Services\EstadoMantenimiento;
use Illuminate\Support\Facades\{DB,Schema};
class MantenimientoAdminPrueba extends User {
 public function administraAvancesGlobales(): bool { return true; }
 public function areas(): array { return ['operacion', ...array_keys(self::AREAS_POR_SECTOR)]; }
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
  (require database_path('migrations/2026_12_29_100000_mantenimiento_cronograma.php'))->up();
  (require database_path('migrations/2026_12_30_100000_mantenimiento_documentos_vencimiento.php'))->up();
  Schema::connection('club_comofra')->create('users',function($t){$t->id();$t->string('name');$t->string('email')->nullable();$t->boolean('activo');$t->unsignedBigInteger('company_id');});
  $u=new MantenimientoAdminPrueba; $u->forceFill(['id'=>1,'name'=>'Prueba','activo'=>true,'company_id'=>1]); $this->actingAs($u);
 }
 public function test_documentos_con_vencimiento_renovacion_e_historial_del_equipo(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-29 10:00:00'));
  $this->post('/mantenimiento/maquinas',['numero'=>'AE1','nombre'=>'Autoelevador','grado'=>1,'estado'=>'activa'])->assertRedirect();
  $id=DB::table('mantenimiento_maquinas')->value('id');
  // Sin vencimiento: no se inventa uno.
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'Manual de operación','tipo'=>'manual','url'=>'https://ejemplo.com/manual.pdf'])->assertRedirect();
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'Certificado de izaje','tipo'=>'certificado','url'=>'https://ejemplo.com/c1.pdf','emisor'=>'Ente certificador','fecha_emision'=>'2026-01-10','vencimiento'=>'2026-01-05'])->assertSessionHasErrors('vencimiento');
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'Certificado de izaje','tipo'=>'certificado','url'=>'https://ejemplo.com/c1.pdf','emisor'=>'Ente certificador','fecha_emision'=>'2026-01-10','vencimiento'=>'2027-01-10'])->assertRedirect();
  $viejo=DB::table('mantenimiento_maquina_documentos')->where('titulo','Certificado de izaje')->first();
  $this->assertNull(DB::table('mantenimiento_maquina_documentos')->where('titulo','Manual de operación')->value('vencimiento'));
  $this->get("/mantenimiento/maquinas/$id")->assertOk()->assertSee('Vence pronto')->assertSee('10/01/2027')->assertSee('Ente certificador')->assertSee('Historial completo del equipo');
  $this->get('/mantenimiento')->assertOk()->assertSee('Documentos de equipos por vencer')->assertSee('Certificado de izaje vence el 10/01/2027');
  // Renovar: el nuevo reemplaza al anterior, que queda guardado.
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'Certificado de izaje 2027','tipo'=>'certificado','url'=>'https://ejemplo.com/c2.pdf','vencimiento'=>'2028-01-10','renueva'=>$viejo->id])->assertRedirect()->assertSessionHas('success');
  $viejo=DB::table('mantenimiento_maquina_documentos')->find($viejo->id);
  $nuevo=DB::table('mantenimiento_maquina_documentos')->where('titulo','Certificado de izaje 2027')->first();
  $this->assertSame($nuevo->id,(int)$viejo->reemplazado_por_id); $this->assertNotNull($viejo->reemplazado_en);
  $this->assertSame(3,DB::table('mantenimiento_maquina_documentos')->count());
  // No se renueva dos veces el mismo ni se anula uno reemplazado.
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'Otra vez','tipo'=>'certificado','url'=>'https://ejemplo.com/c3.pdf','renueva'=>$viejo->id])->assertSessionHasErrors('renueva');
  $this->post("/mantenimiento/maquinas/$id/documentos/{$viejo->id}/anular",['motivo'=>'Error'])->assertNotFound();
  $this->get('/mantenimiento')->assertDontSee('Documentos de equipos por vencer');
  $this->get("/mantenimiento/maquinas/$id")->assertSee('Versiones anteriores y anulados (1)')->assertSee('Vigente');
  // Un documento vencido aparece en rojo en el tablero.
  DB::table('mantenimiento_maquina_documentos')->insert(['maquina_id'=>$id,'titulo'=>'Medición puesta a tierra','tipo'=>'certificado','url'=>'https://ejemplo.com/pat.pdf','vencimiento'=>'2026-12-01','autor_id'=>1,'autor_nombre'=>'Prueba','created_at'=>'2025-12-01 09:00:00','updated_at'=>now()]);
  $this->get('/mantenimiento')->assertSee('Medición puesta a tierra venció el 01/12/2026');
  // Historial: junta preventivos, órdenes, controles y documentos, del más nuevo al más viejo.
  $this->post("/mantenimiento/maquinas/$id/tareas",['nombre'=>'Cambio de aceite','frecuencia_dias'=>90,'activa'=>1])->assertRedirect();
  $t=DB::table('mantenimiento_tareas')->value('id');
  $this->post("/mantenimiento/maquinas/$id/tareas/$t/registros",['version'=>1,'fecha'=>'2026-12-20','intervencion'=>'Aceite cambiado','horas'=>1.5])->assertRedirect();
  DB::table('mantenimiento_ordenes')->insert(['company_id'=>1,'maquina_id'=>$id,'titulo'=>'Pierde aceite','descripcion'=>'Mancha en el piso','prioridad'=>'media','estado'=>'finalizada','autor_id'=>1,'autor_nombre'=>'Operario','created_at'=>'2026-12-10 08:30:00','updated_at'=>now()]);
  $ot=DB::table('mantenimiento_ordenes')->max('id');
  DB::table('mantenimiento_movimientos')->insert(['orden_id'=>$ot,'accion'=>'finalizar','detalle'=>'Se cambió el retén','fecha'=>'2026-12-11','autor_id'=>1,'autor_nombre'=>'Técnico','created_at'=>now()]);
  $r=$this->get("/mantenimiento/maquinas/$id/historial")->assertOk()->assertDontSee('@include(')
   ->assertSeeInOrder(['Documento renovado: Certificado de izaje 2027','Preventivo: Cambio de aceite','Aceite cambiado','OT-'.$ot.' · Trabajo terminado','Se cambió el retén','OT-'.$ot.' abierta: Pierde aceite','Documento vencido: Medición puesta a tierra']);
  $r->assertViewHas('conteo',fn($c)=>$c['preventivo']==1 && $c['orden']==2 && $c['documento']==5);
  $this->get("/mantenimiento/maquinas/$id/historial?tipo=orden")->assertOk()->assertSee('Pierde aceite')->assertDontSee('Aceite cambiado');
  $this->get("/mantenimiento/maquinas/$id/historial?desde=2026-12-15&hasta=2026-12-25")->assertOk()->assertSee('Aceite cambiado')->assertDontSee('Pierde aceite');
  $this->get("/mantenimiento/maquinas/$id/historial?desde=2026-12-25&hasta=2026-12-01")->assertSessionHasErrors('hasta');
  // Quien no es de Mantenimiento ve el historial (solo lectura) pero no puede cargar documentos.
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Operario','activo'=>true,'company_id'=>1]); $u->setRelation('sectors',collect()); $this->actingAs($u);
  $this->get("/mantenimiento/maquinas/$id/historial")->assertOk()->assertSee('Pierde aceite');
  $this->post("/mantenimiento/maquinas/$id/documentos",['titulo'=>'X','tipo'=>'otro','url'=>'https://ejemplo.com/x.pdf'])->assertForbidden();
  DB::table('mantenimiento_maquinas')->where('id',$id)->update(['company_id'=>2]);
  $this->get("/mantenimiento/maquinas/$id/historial")->assertNotFound();
  $this->travelBack();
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
 public function test_correo_a_quien_avisa_la_falla_al_recibirla_resolverla_o_anularla(): void {
  \Illuminate\Support\Facades\Mail::fake();
  DB::connection('club_comofra')->table('users')->insert([
   ['id'=>1,'name'=>'Supervisor','email'=>'super@example.com','activo'=>1,'company_id'=>1],
   ['id'=>5,'name'=>'Operario','email'=>'operario@example.com','activo'=>1,'company_id'=>1],
   ['id'=>6,'name'=>'Sin correo','email'=>'no-es-un-correo','activo'=>1,'company_id'=>1]]);
  $m=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1301','nombre'=>'Autoelevador 1','grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $admin=auth()->user();
  $op=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $op->forceFill(['id'=>5,'name'=>'Operario','activo'=>true,'company_id'=>1]); $op->setRelation('sectors',collect());
  // 1) El operario avisa una falla: le llega "Recibimos tu aviso" con lo que cargó.
  $this->actingAs($op)->post('/mantenimiento/avisos',['maquina_id'=>$m,'descripcion'=>'Pierde aceite por la manguera'])->assertRedirect();
  $ot=DB::table('mantenimiento_ordenes')->max('id');
  $recibido=null;
  \Illuminate\Support\Facades\Mail::assertSent(function(\Illuminate\Mail\Mailable $c) use ($ot,&$recibido){ if ($c->hasTo('operario@example.com') && $c->asunto==="Recibimos tu aviso OT-$ot · App Producción") { $recibido=$c; return true; } return false; });
  $html=$recibido->render();
  $this->assertStringContainsString('Pierde aceite por la manguera',$html); $this->assertStringContainsString('1301 · Autoelevador 1',$html); $this->assertStringContainsString('/mantenimiento/mis-ordenes',$html);
  // 2) Mantenimiento lo resuelve: al liberar, le llega "quedó resuelto" con qué se hizo.
  $this->actingAs($admin);
  $f=['fecha'=>today()->toDateString(),'causa_categoria'=>'desgaste'];
  $this->post("/mantenimiento/ordenes/$ot",$f+['accion'=>'iniciar','version'=>1,'detalle'=>'Empiezo'])->assertSessionHasNoErrors();
  $this->post("/mantenimiento/ordenes/$ot",$f+['accion'=>'finalizar','version'=>2,'detalle'=>'Se cambió la manguera'])->assertSessionHasNoErrors();
  $this->post("/mantenimiento/ordenes/$ot",$f+['accion'=>'liberar','version'=>3,'detalle'=>'Probado','prueba_funcionamiento'=>'Sin pérdidas después de una hora'])->assertSessionHasNoErrors();
  $resuelto=null;
  \Illuminate\Support\Facades\Mail::assertSent(function(\Illuminate\Mail\Mailable $c) use ($ot,&$resuelto){ if ($c->hasTo('operario@example.com') && $c->asunto==="Tu aviso OT-$ot quedó resuelto · App Producción") { $resuelto=$c; return true; } return false; });
  $html=$resuelto->render();
  $this->assertStringContainsString('Se cambió la manguera',$html); $this->assertStringContainsString('Sin pérdidas después de una hora',$html);
  // 3) Otra falla que se anula: le llega el motivo.
  $this->actingAs($op)->post('/mantenimiento/avisos',['maquina_id'=>$m,'descripcion'=>'Ruido en el mástil'])->assertRedirect();
  $ot2=DB::table('mantenimiento_ordenes')->max('id');
  $this->actingAs($admin)->post("/mantenimiento/ordenes/$ot2",$f+['accion'=>'anular','version'=>1,'detalle'=>'Ya estaba cargada en la OT anterior'])->assertSessionHasNoErrors();
  \Illuminate\Support\Facades\Mail::assertSent(fn(\Illuminate\Mail\Mailable $c)=>$c->hasTo('operario@example.com') && $c->asunto==="Tu aviso OT-$ot2 fue anulado · App Producción" && str_contains($c->render(),'Ya estaba cargada en la OT anterior'));
  // 4) No se avisa a quien hace la acción, ni a quien no tiene un correo válido.
  $propia=DB::table('mantenimiento_ordenes')->insertGetId(['company_id'=>1,'maquina_id'=>$m,'titulo'=>'Propia','descripcion'=>'x','prioridad'=>'baja','estado'=>'pendiente','autor_id'=>1,'autor_nombre'=>'Supervisor','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
  $sinCorreo=DB::table('mantenimiento_ordenes')->insertGetId(['company_id'=>1,'maquina_id'=>$m,'titulo'=>'Sin correo','descripcion'=>'x','prioridad'=>'baja','estado'=>'pendiente','autor_id'=>6,'autor_nombre'=>'Sin correo','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
  $this->post("/mantenimiento/ordenes/$propia",$f+['accion'=>'anular','version'=>1,'detalle'=>'No va'])->assertSessionHasNoErrors();
  $this->post("/mantenimiento/ordenes/$sinCorreo",$f+['accion'=>'anular','version'=>1,'detalle'=>'No va'])->assertSessionHasNoErrors();
  \Illuminate\Support\Facades\Mail::assertNotSent(fn(\Illuminate\Mail\Mailable $c)=>str_contains($c->asunto ?? '',"OT-$propia ") || str_contains($c->asunto ?? '',"OT-$sinCorreo "));
 }
 public function test_fotos_correo_edicion_y_anulacion(): void {
  \Illuminate\Support\Facades\Mail::fake();
  \Illuminate\Support\Facades\Storage::fake('local');
  DB::connection('club_comofra')->table('users')->insert([
   ['id'=>1,'name'=>'Autor','email'=>'autor@example.com','activo'=>1,'company_id'=>1],
   ['id'=>2,'name'=>'Responsable','email'=>'responsable@example.com','activo'=>1,'company_id'=>1]]);
  $this->post('/mantenimiento/ordenes',['titulo'=>'Motor','descripcion'=>'Falla inicial','prioridad'=>'alta','responsable_id'=>2,'fotos'=>[\Illuminate\Http\UploadedFile::fake()->createWithContent('antes.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS1sAAAAASUVORK5CYII='))]])->assertRedirect()->assertSessionHasNoErrors();
  $id=DB::table('mantenimiento_ordenes')->value('id');
  // El responsable recibe la asignación; quien cargó, su propia copia ("Recibimos tu aviso") y no la de asignación.
  \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\MantenimientoAsignado::class,fn($m)=>$m->hasTo('responsable@example.com') && !$m->hasCc('autor@example.com'));
  \Illuminate\Support\Facades\Mail::assertSent(fn(\Illuminate\Mail\Mailable $m)=>$m->hasTo('autor@example.com') && $m->asunto==="Recibimos tu aviso OT-$id · App Producción");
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
 public function test_mis_ordenes_para_quien_no_es_de_mantenimiento(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-29 10:00'));
  $m1=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1301','nombre'=>'Autoelevador 1','grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $o=['company_id'=>1,'autor_id'=>5,'autor_nombre'=>'Operario','descripcion'=>'Detalle','prioridad'=>'media','estado_liberacion'=>null,'responsable_id'=>null,'responsable_nombre'=>null,'liberado_en'=>null,'maquina_id'=>$m1,'created_at'=>now(),'updated_at'=>now()];
  DB::table('mantenimiento_ordenes')->insert([
   array_replace($o,['autor_id'=>1,'responsable_id'=>5,'responsable_nombre'=>'Operario'])+['titulo'=>'Para trabajar','estado'=>'pendiente'],
   $o+['titulo'=>'Pierde aceite','estado'=>'pendiente'],
   array_replace($o,['estado_liberacion'=>'liberada','liberado_en'=>'2026-12-20','responsable_id'=>1,'responsable_nombre'=>'Prueba'])+['titulo'=>'Ya resuelta','estado'=>'finalizada'],
   array_replace($o,['estado_liberacion'=>'pendiente','responsable_id'=>1,'responsable_nombre'=>'Prueba'])+['titulo'=>'Falta probar','estado'=>'finalizada'],
   array_replace($o,['estado_liberacion'=>'liberada','updated_at'=>'2026-09-01 10:00','created_at'=>'2026-08-01 10:00'])+['titulo'=>'Vieja cerrada','estado'=>'finalizada'],
   array_replace($o,['autor_id'=>1])+['titulo'=>'De otro autor','estado'=>'pendiente'],
   array_replace($o,['company_id'=>2])+['titulo'=>'Otra empresa','estado'=>'pendiente']]);
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>5,'name'=>'Operario','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $r=$this->get(route('mantenimiento.mis-ordenes'))->assertOk()
   ->assertViewHas('asignadas',fn($c)=>$c->pluck('titulo')->all()===['Para trabajar'])
   ->assertViewHas('avisadas',fn($c)=>$c->pluck('titulo')->sort()->values()->all()===['Falta probar','Pierde aceite','Ya resuelta']);
  $r->assertSee('Recibida, todavía sin responsable')->assertSee('Resuelta el 20/12/2026')->assertSee('Trabajo terminado, falta la prueba')
   ->assertSee('bi-wrench-adjustable',false)->assertDontSee('Panel de mantenimiento')->assertDontSee('Vieja cerrada');
  // Puede abrir su orden, pero el listado completo sigue siendo del sector.
  $id=DB::table('mantenimiento_ordenes')->where('titulo','Pierde aceite')->value('id');
  $this->get(route('mantenimiento.ordenes.ver',$id))->assertOk();
  $this->get(route('mantenimiento.ordenes'))->assertForbidden();
  // Mantenimiento ya tiene Mis tareas: no ve el ítem en el menú.
  $this->actingAs((new MantenimientoAdminPrueba)->forceFill(['id'=>1,'name'=>'Prueba','activo'=>true,'company_id'=>1]));
  $this->get(route('mantenimiento.mis-ordenes'))->assertOk()->assertDontSee('bi-wrench-adjustable');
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
  // Sin sector Mantenimiento: Mis tareas es del sector (acceso por área), queda sin acceso.
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Responsable','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $this->get('/mantenimiento/mis-tareas')->assertForbidden();
  $this->post("/mantenimiento/maquinas/$m1/tareas/$t2/registros",['version'=>1,'fecha'=>'2026-12-27','intervencion'=>'x'])->assertForbidden();
  $this->travelBack();
 }
 public function test_datos_faltantes_completa_fechas_y_maquinas_sin_inventar(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 10:00'));
  $tipo=DB::table('mantenimiento_tipos_maquina')->insertGetId(['company_id'=>1,'nombre'=>'Tractor','activo'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $m1=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1501','nombre'=>'Tractor viejo','grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $m2=DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>'1502','nombre'=>'Tractor nuevo','grado'=>1,'estado'=>'activa','tipo_maquina_id'=>$tipo,'serie'=>'S1','modelo'=>'X','anio'=>2020,'horometro'=>10,'created_at'=>now(),'updated_at'=>now()]);
  $tarea=fn($n,$m,$f)=>DB::table('mantenimiento_tareas')->insertGetId(['maquina_id'=>$m,'nombre'=>$n,'frecuencia_dias'=>$f,'activa'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $t1=$tarea('Limpieza',$m1,30); $t2=$tarea('Planilla de grúa',$m1,null); $t3=$tarea('Con registro',$m1,30); $t4=$tarea('Engrase',$m2,180); $t5=$tarea('Filtros',$m2,180);
  DB::table('mantenimiento_registros')->insert(['tarea_id'=>$t3,'fecha'=>'2026-12-01','intervencion'=>'Hecho','autor_id'=>1,'autor_nombre'=>'Prueba']);
  $this->get('/mantenimiento/datos-faltantes')->assertOk()
   ->assertViewHas('avance',fn($a)=>$a['tareas_total']===5 && $a['tareas_sin']===4 && $a['maquinas_sin_tipo']===1 && $a['maquinas_incompletas']===1)
   ->assertSee('Limpieza')->assertSee('Planilla de grúa')->assertDontSee('Con registro')->assertSee('Aplicar a las 2')->assertDontSee('@include(');
  $url=fn($t)=>"/mantenimiento/datos-faltantes/tareas/$t";
  // Última vez conocida: la próxima sale de la frecuencia.
  $this->postJson($url($t1),['modo'=>'ultima','fecha'=>'2026-12-30','version'=>1])->assertStatus(422)->assertJsonValidationErrors('fecha');
  $this->postJson($url($t1),['modo'=>'ultima','fecha'=>'2026-12-17','version'=>1])->assertOk()->assertJson(['ok'=>true]);
  $this->assertSame('2027-01-16',DB::table('mantenimiento_tareas')->where('id',$t1)->value('fecha_inicial'));
  $this->postJson($url($t1),['modo'=>'ultima','fecha'=>'2026-12-17','version'=>2])->assertStatus(422);
  // Sin frecuencia: solo se puede programar la primera vez, hoy o más adelante.
  $this->postJson($url($t2),['modo'=>'ultima','fecha'=>'2026-12-01','version'=>1])->assertStatus(422)->assertJsonValidationErrors('modo');
  $this->postJson($url($t2),['modo'=>'proxima','fecha'=>'2026-12-20','version'=>1])->assertStatus(422)->assertJsonValidationErrors('fecha');
  $this->postJson($url($t2),['modo'=>'proxima','fecha'=>'2027-01-10','version'=>1])->assertOk();
  // Todas las del equipo juntas.
  $this->postJson("/mantenimiento/datos-faltantes/maquinas/$m2/tareas",['fecha'=>'2027-02-01'])->assertOk()->assertJson(['cantidad'=>2]);
  $this->assertSame(2,DB::table('mantenimiento_tareas')->where('fecha_inicial','2027-02-01')->count());
  $this->assertSame(4,DB::table('mantenimiento_historial')->where('entidad','tarea')->count());
  $this->get('/mantenimiento/datos-faltantes')->assertViewHas('avance',fn($a)=>$a['tareas_sin']===0)->assertSee('No quedan preventivos sin fecha');
  $this->get('/mantenimiento/mis-tareas')->assertViewHas('sinFecha',0);
  // Datos de la máquina: vacío queda sin dato; el año no puede ser futuro.
  $dm="/mantenimiento/datos-faltantes/maquinas/$m1";
  $this->get('/mantenimiento/datos-faltantes?vista=maquinas')->assertOk()->assertSee('Tractor viejo')->assertDontSee('Tractor nuevo');
  $this->postJson($dm,['tipo_maquina_id'=>$tipo,'anio'=>2030,'version'=>1])->assertStatus(422)->assertJsonValidationErrors('anio');
  $this->postJson($dm,['tipo_maquina_id'=>$tipo,'serie'=>' AB-12 ','modelo'=>'','anio'=>2015,'horometro'=>'1234.5','version'=>1])->assertOk()->assertJson(['version'=>2]);
  $m=DB::table('mantenimiento_maquinas')->find($m1);
  $this->assertSame([(int)$tipo,'AB-12',null,2015,'2026-12-27'],[(int)$m->tipo_maquina_id,$m->serie,$m->modelo,(int)$m->anio,$m->horometro_fecha]);
  $this->assertStringContainsString('serie: sin dato → AB-12',DB::table('mantenimiento_historial')->where('entidad','maquina')->value('detalle'));
  $this->postJson($dm,['tipo_maquina_id'=>$tipo,'version'=>1])->assertStatus(422)->assertJsonValidationErrors('version');
  // Solo el supervisor.
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Operario','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $this->get('/mantenimiento/datos-faltantes')->assertForbidden();
  $this->postJson($dm,['version'=>2])->assertForbidden();
  $this->travelBack();
 }
 public function test_indicadores_cuentan_sin_inventar(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 12:00'));
  $mq=fn($n)=>DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>$n,'nombre'=>'Equipo '.$n,'grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $m1=$mq('1301'); $m2=$mq('1302');
  $tarea=fn($n)=>DB::table('mantenimiento_tareas')->insertGetId(['maquina_id'=>$m1,'nombre'=>$n,'frecuencia_dias'=>30,'activa'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $t1=$tarea('Al día'); $t2=$tarea('Vencida'); $tarea('Sin fecha');
  DB::table('mantenimiento_registros')->insert([['tarea_id'=>$t1,'fecha'=>'2026-12-20','intervencion'=>'Hecho','horas'=>2,'autor_id'=>1,'autor_nombre'=>'P'],['tarea_id'=>$t2,'fecha'=>'2026-11-01','intervencion'=>'Hecho','horas'=>null,'autor_id'=>1,'autor_nombre'=>'P']]);
  $o=['company_id'=>1,'autor_id'=>1,'autor_nombre'=>'P','descripcion'=>'D','prioridad'=>'alta','updated_at'=>now(),'fecha_compromiso'=>null,'fecha_inicio'=>null,'fecha_fin'=>null,'equipo_parado'=>null,'parada_inicio'=>null,'parada_fin'=>null,'causa_categoria'=>null,'maquina_id'=>$m1];
  DB::table('mantenimiento_ordenes')->insert([
   array_replace($o,['titulo'=>'Importada','estado'=>'finalizada','created_at'=>'2026-11-15 07:00:00','fecha_inicio'=>'2023-05-01','fecha_fin'=>'2023-05-01']),
   array_replace($o,['titulo'=>'Cerrada','estado'=>'finalizada','created_at'=>'2026-12-01 09:00:00','fecha_fin'=>'2026-12-11','causa_categoria'=>'desgaste','equipo_parado'=>1,'parada_inicio'=>'2026-12-10 08:00:00','parada_fin'=>'2026-12-10 12:00:00']),
   array_replace($o,['titulo'=>'Abierta','estado'=>'pendiente','created_at'=>'2026-12-20 09:00:00','fecha_compromiso'=>'2026-12-25','equipo_parado'=>1,'parada_inicio'=>'2026-12-27 10:00:00']),
   array_replace($o,['titulo'=>'Anulada','estado'=>'anulada','created_at'=>'2026-12-21 09:00:00','maquina_id'=>$m2,'equipo_parado'=>1,'parada_inicio'=>'2026-12-21 09:00:00'])]);
  $cerrada=DB::table('mantenimiento_ordenes')->where('titulo','Cerrada')->value('id');
  DB::table('mantenimiento_movimientos')->insert(['orden_id'=>$cerrada,'accion'=>'nota','detalle'=>'x','fecha'=>'2026-12-05','horas'=>3,'autor_id'=>1,'autor_nombre'=>'P']);
  $r=['orden_id'=>$cerrada,'unidad'=>'u','fecha'=>'2026-12-05','autor_id'=>1,'autor_nombre'=>'P','created_at'=>now(),'updated_at'=>now(),'anulado_en'=>null];
  DB::table('mantenimiento_orden_repuestos')->insert([$r+['descripcion'=>'Retén 40','cantidad'=>2],$r+['descripcion'=>'retén 40 ','cantidad'=>1],array_replace($r,['anulado_en'=>now()])+['descripcion'=>'Otro','cantidad'=>9]]);
  $this->get('/mantenimiento/indicadores')->assertOk()
   ->assertViewHas('prev',['al_dia'=>1,'proxima'=>0,'vencida'=>1,'sin_fecha'=>1])->assertViewHas('prevAlDia',50)->assertViewHas('prevRegistrados',2)
   ->assertViewHas('abiertas',1)->assertViewHas('vencidas',1)->assertViewHas('creadas',2)->assertViewHas('cerradas',1)
   ->assertViewHas('cierre',['promedio'=>10.0,'n'=>1])->assertViewHas('paradaTotal',6.0)
   ->assertViewHas('parada',fn($p)=>count($p)===1 && $p[0]['valor']==6.0)
   ->assertViewHas('causas',fn($c)=>$c->pluck('nombre')->all()===['Desgaste normal por uso'])
   ->assertViewHas('porEquipo',fn($c)=>$c[0]['valor']===2 && count($c)===1)
   ->assertViewHas('hhOrdenes',3.0)->assertViewHas('hhPreventivos',2.0)
   ->assertViewHas('repuestos',fn($c)=>count($c)===1 && $c[0]['cantidad']==3.0 && $c[0]['ordenes']===1)
   ->assertSee('Indicadores de mantenimiento')->assertSee('50 %')->assertDontSee('@include(');
  $this->get('/mantenimiento/indicadores?periodo=todo')->assertOk()->assertViewHas('cerradas',2)->assertViewHas('cierre',['promedio'=>10.0,'n'=>1])
   ->assertViewHas('paradaSinDato',1)->assertViewHas('causas',fn($c)=>$c->count()===2 && $c->contains('sinDato',true));
  $this->get('/mantenimiento/indicadores?periodo=7')->assertSessionHasErrors('periodo');
  DB::table('mantenimiento_ordenes')->update(['company_id'=>2]);
  $this->get('/mantenimiento/indicadores')->assertViewHas('abiertas',0)->assertViewHas('creadas',0);
  $this->travelBack();
 }
 public function test_cronograma_muestra_el_mes_y_mueve_fechas_con_motivo(): void {
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 10:00'));
  Schema::create('calendario_no_laboral',function($t){$t->id();$t->date('desde');$t->date('hasta');$t->string('tipo');$t->string('motivo');$t->boolean('activo')->default(true);$t->timestamps();});
  DB::table('calendario_no_laboral')->insert(['desde'=>'2026-12-08','hasta'=>'2026-12-08','tipo'=>'feriado','motivo'=>'Inmaculada Concepción','activo'=>true]);
  $mq=fn($n)=>DB::table('mantenimiento_maquinas')->insertGetId(['company_id'=>1,'numero'=>$n,'nombre'=>'Equipo '.$n,'grado'=>1,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);
  $m1=$mq('1301'); $m2=$mq('1302'); $mq('1303');
  $tarea=fn($n,$f,$ini=null)=>DB::table('mantenimiento_tareas')->insertGetId(['maquina_id'=>$m1,'nombre'=>$n,'frecuencia_dias'=>$f,'fecha_inicial'=>$ini,'activa'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $t1=$tarea('Engrase semanal',7); $t2=$tarea('Revisión mensual',30); $tarea('Primera vez',30,'2026-12-20');
  DB::table('mantenimiento_registros')->insert([['tarea_id'=>$t1,'fecha'=>'2026-12-05','intervencion'=>'Hecho','autor_id'=>1,'autor_nombre'=>'Técnico'],['tarea_id'=>$t2,'fecha'=>'2026-10-01','intervencion'=>'Hecho','autor_id'=>1,'autor_nombre'=>'Técnico']]);
  $o=['company_id'=>1,'autor_id'=>1,'autor_nombre'=>'P','descripcion'=>'D','prioridad'=>'media','created_at'=>now(),'updated_at'=>now(),'maquina_id'=>$m2];
  DB::table('mantenimiento_ordenes')->insert([$o+['titulo'=>'Compromiso','estado'=>'pendiente','fecha_compromiso'=>'2026-12-15','equipo_parado'=>null,'parada_inicio'=>null,'parada_fin'=>null],
   $o+['titulo'=>'Parada','estado'=>'finalizada','fecha_compromiso'=>null,'equipo_parado'=>1,'parada_inicio'=>'2026-12-08 09:00:00','parada_fin'=>'2026-12-09 15:00:00']]);
  $this->get('/mantenimiento/cronograma?mes=2026-12')->assertOk()
   ->assertViewHas('celdas',fn($c)=>$c[$m1]['2026-12-12'][0]['estado']==='proxima' && $c[$m1]['2026-12-12'][0]['mover']
     && $c[$m1]['2026-12-19'][0]['estado']==='prevista' && $c[$m1]['2026-12-26'][0]['estado']==='prevista'
     && $c[$m1]['2026-12-05'][0]['estado']==='hecha' && $c[$m1]['2026-12-20'][0]['estado']==='al_dia' && $c[$m2]['2026-12-15'][0]['tipo']==='orden')
   ->assertViewHas('atrasados',fn($a)=>count($a[$m1])===1 && $a[$m1][0]['nombre']==='Revisión mensual')
   ->assertViewHas('paradas',fn($p)=>isset($p[$m2]['2026-12-08'],$p[$m2]['2026-12-09']) && !isset($p[$m2]['2026-12-10']))
   ->assertViewHas('noLaborables',['2026-12-08'=>'Inmaculada Concepción'])
   ->assertViewHas('maquinas',fn($m)=>$m->pluck('numero')->all()===['1301','1302'])
   ->assertViewHas('carga',fn($c)=>$c['2026-12-12']===1 && $c['2026-12-15']===1 && !isset($c['2026-12-19']))
   ->assertSee('Diciembre 2026')->assertSee('Cambiar fecha del preventivo')->assertDontSee('@include(');
  $url="/mantenimiento/cronograma/tareas/$t1/mover";
  $this->post($url,['fecha'=>'2026-12-09','motivo'=>'Fecha pasada','version'=>1])->assertSessionHasErrors('fecha');
  $this->post($url,['fecha'=>'2026-12-12','motivo'=>'Misma fecha','version'=>1])->assertSessionHasErrors('fecha');
  $this->post($url,['fecha'=>'2026-12-16','motivo'=>'no','version'=>1])->assertSessionHasErrors('motivo');
  $this->post($url,['fecha'=>'2026-12-16','motivo'=>'Equipo en producción el sábado','version'=>1,'mes'=>'2026-12'])->assertRedirect(route('mantenimiento.cronograma',['mes'=>'2026-12']))->assertSessionHas('success');
  $this->assertSame('2026-12-16',DB::table('mantenimiento_tareas')->where('id',$t1)->value('fecha_programada'));
  $this->assertSame('De 12/12/2026 a 16/12/2026. Motivo: Equipo en producción el sábado',DB::table('mantenimiento_historial')->where('accion','reprogramada')->value('detalle'));
  $this->post($url,['fecha'=>'2026-12-18','motivo'=>'Otro cambio','version'=>1])->assertSessionHasErrors('version');
  $this->get('/mantenimiento/cronograma?mes=2026-12')->assertViewHas('celdas',fn($c)=>$c[$m1]['2026-12-16'][0]['reprogramada'] && $c[$m1]['2026-12-23'][0]['estado']==='prevista' && !isset($c[$m1]['2026-12-12']));
  $this->get("/mantenimiento/maquinas/$m1")->assertSee('2026-12-16')->assertSee('reprogramada en el cronograma');
  // Al registrarlo hecho, la reprogramación deja de aplicar.
  $this->post("/mantenimiento/maquinas/$m1/tareas/$t1/registros",['version'=>2,'fecha'=>'2026-12-10','intervencion'=>'Engrase hecho'])->assertSessionHasNoErrors();
  $this->assertNull(DB::table('mantenimiento_tareas')->where('id',$t1)->value('fecha_programada'));
  $this->get('/mantenimiento/mis-tareas')->assertViewHas('preventivos',fn($p)=>$p->where('id',$t1)->first()->prevision['fecha']==='2026-12-17');
  // Sin sector Mantenimiento: el cronograma es del sector, no lo ve ni mueve.
  $u=new class extends User { public function administraAvancesGlobales(): bool { return false; } };
  $u->forceFill(['id'=>2,'name'=>'Operario','activo'=>true,'company_id'=>1]);$u->setRelation('sectors',collect());$this->actingAs($u);
  $this->get('/mantenimiento/cronograma?mes=2026-12')->assertForbidden();
  $this->post($url,['fecha'=>'2026-12-20','motivo'=>'Intento sin permiso','version'=>3])->assertForbidden();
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
