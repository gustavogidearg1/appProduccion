<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Schema,Storage};
class ProveedoresUsuarioPrueba extends User {
 public array $areasPrueba = [];
 public function areas(): array { return $this->areasPrueba; }
 public function administraAvancesGlobales(): bool { return in_array('mantenimiento',$this->areasPrueba,true); }
}
class ProveedoresTest extends TestCase {
 protected function setUp(): void {
  parent::setUp();
  config(['database.default'=>'sqlite','database.connections.sqlite'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true], 'database.connections.club_comofra'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'session.driver'=>'array']);
  DB::purge('sqlite'); DB::purge('club_comofra');
  foreach (['2026_11_13_230000_create_mantenimiento','2026_11_14_000000_create_mantenimiento_fotos','2026_11_14_130000_add_liberacion_mantenimiento','2026_12_26_100000_mantenimiento_fase1',
   '2026_12_27_100000_mantenimiento_controles_movil','2026_12_28_100000_mantenimiento_ordenes_completas','2026_12_29_100000_mantenimiento_cronograma',
   '2026_12_30_100000_mantenimiento_documentos_vencimiento','2026_12_31_100000_create_proveedores','2026_12_31_110000_mantenimiento_orden_servicios'] as $m) (require database_path("migrations/$m.php"))->up();
  Schema::connection('club_comofra')->create('users',function($t){$t->id();$t->string('name');$t->string('email')->nullable();$t->boolean('activo');$t->unsignedBigInteger('company_id');});
  $this->como(['operacion','mantenimiento']);
 }
 private function como(array $areas, int $id = 1, string $nombre = 'Damián Cristante'): void {
  $u=new ProveedoresUsuarioPrueba; $u->forceFill(['id'=>$id,'name'=>$nombre,'activo'=>true,'company_id'=>1]); $u->areasPrueba=$areas; $u->setRelation('sectors',collect()); $this->actingAs($u);
 }
 public function test_alta_edicion_cuit_y_baja_de_proveedores(): void {
  $this->get('/proveedores')->assertOk()->assertSee('Todavía no hay proveedores cargados');
  $this->get('/proveedores/create')->assertOk()->assertSee('Nuevo proveedor');
  // CUIT: se valida el dígito verificador y se guarda con guiones.
  $this->post('/proveedores',['nombre'=>'Hidráulica Centro','cuit'=>'30-71234567-0','activo'=>1])->assertSessionHasErrors('cuit');
  $this->post('/proveedores',['nombre'=>'Hidráulica Centro','cuit'=>'20123456786','rubro'=>'Hidráulica','telefono'=>'0341 555-0000','activo'=>1])->assertRedirect();
  $p=DB::table('proveedores')->first();
  $this->assertSame('20-12345678-6',$p->cuit); $this->assertSame('Damián Cristante',$p->creado_nombre); $this->assertSame(1,(int)$p->activo);
  $this->post('/proveedores',['nombre'=>'Otro','cuit'=>'20-12345678-6'])->assertSessionHasErrors('cuit');
  $this->post('/proveedores',['nombre'=>'Sin CUIT','cuit'=>''])->assertRedirect();
  $this->post('/proveedores',['nombre'=>'Otro sin CUIT'])->assertRedirect();
  $this->assertSame(2,DB::table('proveedores')->whereNull('cuit')->count());
  $this->get("/proveedores/{$p->id}")->assertOk()->assertSee('Hidráulica Centro')->assertSee('20-12345678-6')->assertSee('Falta cargar el seguro y la ART vigente');
  $this->get('/proveedores')->assertSee('Hidráulica Centro')->assertSee('Falta Seguro')->assertSee('Falta ART');
  $this->get('/proveedores?buscar=hidr')->assertSee('Hidráulica Centro')->assertDontSee('Otro sin CUIT');
  // Editar y poner inactivo: no aparece en la lista de activos, sí en Inactivos.
  $this->put("/proveedores/{$p->id}",['nombre'=>'Hidráulica Centro S.R.L.','cuit'=>'20-12345678-6','rubro'=>'Hidráulica','activo'=>0])->assertRedirect("/proveedores/{$p->id}");
  $p=DB::table('proveedores')->find($p->id);
  $this->assertSame(0,(int)$p->activo); $this->assertSame('Damián Cristante',$p->actualizado_nombre);
  $this->get('/proveedores')->assertDontSee('Hidráulica Centro S.R.L.');
  $this->get('/proveedores?estado=inactivos')->assertSee('Hidráulica Centro S.R.L.')->assertSee('Inactivo');
  // Eliminar solo si no tiene documentos.
  $otro=DB::table('proveedores')->where('nombre','Otro sin CUIT')->value('id');
  $this->delete("/proveedores/$otro")->assertRedirect('/proveedores');
  $this->assertNull(DB::table('proveedores')->find($otro));
 }
 public function test_documentos_seguro_y_art_con_vencimiento_renovacion_y_alerta(): void {
  Storage::fake('local');
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 10:00:00'));
  $this->post('/proveedores',['nombre'=>'Electricidad Ríos','activo'=>1])->assertRedirect();
  $id=DB::table('proveedores')->value('id');
  $this->post("/proveedores/$id/documentos",['tipo'=>'seguro','titulo'=>'Póliza RC','archivo'=>UploadedFile::fake()->create('poliza.pdf',100,'application/pdf'),'fecha_emision'=>'2026-02-01','vencimiento'=>'2026-01-15'])->assertSessionHasErrors('vencimiento');
  $this->post("/proveedores/$id/documentos",['tipo'=>'seguro','titulo'=>'Póliza RC','archivo'=>UploadedFile::fake()->create('poliza.pdf',100,'application/pdf'),'fecha_emision'=>'2026-01-15','vencimiento'=>'2027-01-15'])->assertRedirect()->assertSessionHas('success');
  $this->post("/proveedores/$id/documentos",['tipo'=>'art','titulo'=>'ART nómina','url'=>'https://ejemplo.com/art.pdf','vencimiento'=>'2026-12-20'])->assertRedirect();
  $poliza=DB::table('proveedor_documentos')->where('tipo','seguro')->first();
  Storage::disk('local')->assertExists($poliza->archivo_ruta);
  $this->get("/proveedores/$id/documentos/{$poliza->id}")->assertOk();
  $this->get("/proveedores/$id")->assertSee('Vence pronto')->assertSee('15/01/2027')->assertSee('Vencido')->assertSee('Falta cargar la ART vigente')->assertDontSee('Eliminar proveedor');
  $this->get('/proveedores')->assertSee('Seguro vence pronto')->assertSee('ART vencido');
  // El panel de Mantenimiento avisa, con el vencido primero.
  $this->get('/mantenimiento')->assertOk()->assertSee('Documentos de proveedores por vencer (2)')->assertSeeInOrder(['ART nómina venció el 20/12/2026','Póliza RC vence el 15/01/2027']);
  // Renovar la ART: la anterior queda guardada como reemplazada.
  $art=DB::table('proveedor_documentos')->where('tipo','art')->first();
  $this->post("/proveedores/$id/documentos",['tipo'=>'art','titulo'=>'ART nómina 2027','url'=>'https://ejemplo.com/art27.pdf','vencimiento'=>'2027-12-20','renueva'=>$art->id])->assertRedirect()->assertSessionHas('success');
  $this->assertSame((int)DB::table('proveedor_documentos')->max('id'),(int)DB::table('proveedor_documentos')->find($art->id)->reemplazado_por_id);
  $this->post("/proveedores/$id/documentos",['tipo'=>'art','titulo'=>'Otra','url'=>'https://ejemplo.com/x.pdf','renueva'=>$art->id])->assertSessionHasErrors('renueva');
  $this->post("/proveedores/$id/documentos/{$art->id}/anular",['motivo'=>'Error'])->assertNotFound();
  $this->get("/proveedores/$id")->assertSee('Versiones anteriores y anulados (1)')->assertDontSee('Falta cargar');
  $this->get('/mantenimiento')->assertSee('Documentos de proveedores por vencer (1)')->assertDontSee('ART nómina venció');
  // Anular con motivo; un proveedor con documentos no se borra, se pone inactivo.
  $this->post("/proveedores/$id/documentos/{$poliza->id}/anular",['motivo'=>'x'])->assertSessionHasErrors('motivo');
  $this->post("/proveedores/$id/documentos/{$poliza->id}/anular",['motivo'=>'Se cargó la póliza de otra empresa'])->assertRedirect();
  $this->assertNotNull(DB::table('proveedor_documentos')->find($poliza->id)->anulado_en);
  $this->delete("/proveedores/$id")->assertSessionHasErrors('proveedor');
  $this->assertSame(1,DB::table('proveedores')->count());
  // Un proveedor inactivo no genera alertas.
  DB::table('proveedores')->update(['activo'=>false]);
  $this->get('/mantenimiento')->assertDontSee('Documentos de proveedores por vencer');
 }
 public function test_acceso_solo_mantenimiento_y_administrador_y_menu(): void {
  $this->post('/proveedores',['nombre'=>'Compresores del Sur'])->assertRedirect();
  $id=DB::table('proveedores')->value('id');
  $this->get('/mantenimiento')->assertSee('href="'.route('proveedores.index').'"',false);
  $this->como(['operacion','ventas'],2,'Vendedor');
  foreach (['/proveedores','/proveedores/create',"/proveedores/$id","/proveedores/$id/edit"] as $url) $this->get($url)->assertForbidden();
  $this->post('/proveedores',['nombre'=>'Intruso'])->assertForbidden();
  $this->delete("/proveedores/$id")->assertForbidden();
  $this->assertSame(1,DB::table('proveedores')->count());
  $this->como(['operacion','administrador','produccion','calidad','mantenimiento','ventas'],3,'Admin');
  $this->get('/proveedores')->assertOk()->assertSee('Compresores del Sur');
 }
 public function test_servicio_de_proveedor_externo_en_la_orden(): void {
  Storage::fake('local');
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 10:00:00'));
  $this->post('/mantenimiento/maquinas',['numero'=>'1400','nombre'=>'Compresor Atlas Copco','grado'=>1,'estado'=>'activa'])->assertRedirect();
  $maq=DB::table('mantenimiento_maquinas')->value('id');
  DB::table('mantenimiento_ordenes')->insert(['company_id'=>1,'maquina_id'=>$maq,'titulo'=>'Ruido en el cabezal','descripcion'=>'No llega a 7 bar','prioridad'=>'alta','estado'=>'en_proceso','autor_id'=>1,'autor_nombre'=>'Operario','created_at'=>now(),'updated_at'=>now()]);
  $ot=DB::table('mantenimiento_ordenes')->value('id');
  // Sin proveedores cargados: la orden indica dónde cargarlos.
  $this->get("/mantenimiento/ordenes/$ot")->assertOk()->assertSee('Trabajo de proveedores externos')->assertSee('primero tiene que estar el proveedor');
  $this->post('/proveedores',['nombre'=>'Compresores del Sur','rubro'=>'Compresores','activo'=>1]);
  $this->post('/proveedores',['nombre'=>'Proveedor dado de baja','activo'=>0]);
  $prov=DB::table('proveedores')->where('nombre','Compresores del Sur')->value('id');
  $baja=DB::table('proveedores')->where('nombre','Proveedor dado de baja')->value('id');
  $this->get("/mantenimiento/ordenes/$ot")->assertSee('Compresores del Sur · Compresores')->assertDontSee('Proveedor dado de baja');
  // Validaciones: proveedor activo, qué hizo, salida si salió de planta, vuelta no anterior a la salida, sin fechas futuras.
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$baja,'trabajo'=>'Algo','fecha'=>'2026-12-30'])->assertSessionHasErrors('proveedor_id');
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'','fecha'=>'2026-12-30'])->assertSessionHasErrors('trabajo');
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Rodamientos','fecha'=>'2026-12-30','fuera_planta'=>1])->assertSessionHasErrors('salio_el');
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Rodamientos','fecha'=>'2026-12-30','fuera_planta'=>1,'salio_el'=>'2026-12-20','volvio_el'=>'2026-12-18'])->assertSessionHasErrors('volvio_el');
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Rodamientos','fecha'=>'2026-12-31'])->assertSessionHasErrors('fecha');
  $this->assertSame(0,DB::table('mantenimiento_orden_servicios')->count());
  // Sale al taller del proveedor con su informe; todavía no volvió.
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Cambió rodamientos y retenes del cabezal','remito'=>'0001-00045872','fecha'=>'2026-12-19',
   'fuera_planta'=>1,'salio_el'=>'2026-12-15','archivo'=>UploadedFile::fake()->create('informe.pdf',200,'application/pdf')])->assertRedirect()->assertSessionHas('success');
  $s=DB::table('mantenimiento_orden_servicios')->first();
  $this->assertSame('Compresores del Sur',$s->proveedor_nombre); $this->assertNull($s->volvio_el);
  Storage::disk('local')->assertExists($s->archivo_ruta);
  $this->get("/mantenimiento/ordenes/$ot/servicios/{$s->id}/archivo")->assertOk();
  $this->get("/mantenimiento/ordenes/$ot")->assertSee('Cambió rodamientos y retenes del cabezal')->assertSee('0001-00045872')->assertSee('todavía no volvió')->assertSee('Registrar vuelta');
  $this->assertStringContainsString('Servicio de Compresores del Sur',DB::table('mantenimiento_movimientos')->where('accion','servicio_externo')->value('detalle'));
  // Registrar la vuelta: queda la cantidad de días fuera de planta.
  $this->post("/mantenimiento/ordenes/$ot/servicios/{$s->id}/vuelta",['volvio_el'=>'2026-12-10'])->assertSessionHasErrors('volvio_el');
  $this->post("/mantenimiento/ordenes/$ot/servicios/{$s->id}/vuelta",['volvio_el'=>'2026-12-19'])->assertRedirect();
  $this->assertSame('2026-12-19',DB::table('mantenimiento_orden_servicios')->value('volvio_el'));
  $this->assertStringContainsString('4 días fuera de planta',DB::table('mantenimiento_movimientos')->where('accion','servicio_vuelta')->value('detalle'));
  $this->post("/mantenimiento/ordenes/$ot/servicios/{$s->id}/vuelta",['volvio_el'=>'2026-12-20'])->assertNotFound();
  // Aparece en el informe, en el historial del equipo y en los trabajos del proveedor; el proveedor ya no se puede borrar.
  $this->get("/mantenimiento/ordenes/$ot/informe")->assertOk()->assertSee('Proveedores externos')->assertSee('15/12/2026 al 19/12/2026');
  $this->get("/mantenimiento/maquinas/$maq/historial")->assertOk()->assertSee('Servicio de proveedor externo')->assertSee('Volvió del proveedor');
  $this->get("/proveedores/$prov")->assertSee('Trabajos realizados en la planta')->assertSee("OT-$ot")->assertSee('1400 · Compresor Atlas Copco')->assertDontSee('Eliminar proveedor');
  $this->delete("/proveedores/$prov")->assertSessionHasErrors('proveedor');
  // Quitar con motivo: queda tachado y sale de los trabajos del proveedor.
  $this->post("/mantenimiento/ordenes/$ot/servicios/{$s->id}/quitar",['motivo'=>'Se cargó en la orden equivocada'])->assertRedirect();
  $this->assertNotNull(DB::table('mantenimiento_orden_servicios')->value('anulado_en'));
  $this->get("/mantenimiento/ordenes/$ot")->assertSee('Quitado por Damián Cristante: Se cargó en la orden equivocada');
  $this->get("/proveedores/$prov")->assertSee('Todavía no hay trabajos cargados');
  // Quien no es de Mantenimiento ni responsable no puede cargar; con la orden liberada nadie puede.
  $this->como(['operacion'],5,'Operario');
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Intento','fecha'=>'2026-12-30'])->assertForbidden();
  $this->get("/mantenimiento/ordenes/$ot")->assertOk()->assertDontSee('Agregar trabajo de un proveedor');
  $this->como(['operacion','mantenimiento']);
  DB::table('mantenimiento_ordenes')->update(['estado_liberacion'=>'liberada']);
  $this->post("/mantenimiento/ordenes/$ot/servicios",['proveedor_id'=>$prov,'trabajo'=>'Tarde','fecha'=>'2026-12-30'])->assertSessionHasErrors('accion');
  $this->assertSame(1,DB::table('mantenimiento_orden_servicios')->count());
 }
}
