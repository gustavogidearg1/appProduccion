<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ChecklistMantenimiento as Checklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Mail, Schema, Storage};
use Tests\TestCase;

class MantenimientoFase1Supervisor extends User
{
    public function administraAvancesGlobales(): bool { return true; }
    public function areas(): array { return ['operacion', ...array_keys(self::AREAS_POR_SECTOR)]; }
}

class MantenimientoFase1Operador extends User
{
    public function administraAvancesGlobales(): bool { return false; }
}

class MantenimientoFase1Test extends TestCase
{
    private MantenimientoFase1Supervisor $supervisor;
    private MantenimientoFase1Operador $operador;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true], 'database.connections.club_comofra' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'session.driver' => 'array', 'hallazgos.copias' => ['mant@example.com']]);
        DB::purge('sqlite'); DB::purge('club_comofra');
        foreach (['2026_11_13_230000_create_mantenimiento', '2026_11_14_000000_create_mantenimiento_fotos', '2026_11_14_130000_add_liberacion_mantenimiento', '2026_12_26_100000_mantenimiento_fase1', '2026_12_27_100000_mantenimiento_controles_movil', '2026_12_28_100000_mantenimiento_ordenes_completas', '2026_12_29_100000_mantenimiento_cronograma', '2026_12_30_100000_mantenimiento_documentos_vencimiento'] as $m) (require database_path("migrations/$m.php"))->up();
        Schema::connection('club_comofra')->create('users', function ($t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->boolean('activo'); $t->unsignedBigInteger('company_id'); });
        DB::connection('club_comofra')->table('users')->insert([['id' => 1, 'name' => 'Supervisor', 'activo' => true, 'company_id' => 1], ['id' => 2, 'name' => 'Operador Uno', 'activo' => true, 'company_id' => 1], ['id' => 3, 'name' => 'Otra empresa', 'activo' => true, 'company_id' => 2]]);
        $this->supervisor = new MantenimientoFase1Supervisor; $this->supervisor->forceFill(['id' => 1, 'name' => 'Supervisor', 'activo' => true, 'company_id' => 1]);
        $this->operador = new MantenimientoFase1Operador; $this->operador->forceFill(['id' => 2, 'name' => 'Operador Uno', 'activo' => true, 'company_id' => 1]); $this->operador->setRelation('sectors', collect());
        Storage::fake('local'); Mail::fake();
    }

    // Crea tipo de máquina, tipo de registro legal, máquina y checklist publicado con 2 ítems legales y 1 no legal.
    private function preparar(): array
    {
        $this->actingAs($this->supervisor);
        $this->post('/mantenimiento/configuracion/tipos-maquina', ['nombre' => 'Autoelevador'])->assertRedirect();
        $tm = DB::table('mantenimiento_tipos_maquina')->value('id');
        $this->post('/mantenimiento/configuracion/tipos-registro', ['nombre' => 'Control diario del operador', 'quien_completa' => 'operador', 'periodicidad_valor' => 1, 'periodicidad_unidad' => 'turno', 'es_ley' => 1, 'norma' => 'Res. SRT 960/2015', 'obligatorio' => 1, 'exige_firma' => 1, 'requiere_habilitacion' => 1, 'activo' => 1])->assertRedirect();
        $tr = DB::table('mantenimiento_tipos_registro')->value('id');
        $m = DB::table('mantenimiento_maquinas')->insertGetId(['company_id' => 1, 'numero' => '1301', 'nombre' => 'AUTOELEVADOR', 'grado' => 2, 'estado' => 'activa', 'tipo_maquina_id' => $tm, 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/mantenimiento/configuracion/checklists', ['nombre' => 'Control diario de autoelevador', 'tipo_registro_id' => $tr, 'alcance' => 'tipo_maquina', 'tipo_maquina_id' => $tm])->assertRedirect();
        $c = DB::table('mantenimiento_checklists')->value('id');
        $r = DB::table('mantenimiento_checklist_revisiones')->first();
        $this->post("/mantenimiento/configuracion/revisiones/{$r->id}", ['version' => 1, 'items' => [
            ['texto' => 'Frenos', 'tipo' => 'ok_nook', 'es_ley' => 1, 'obligatorio' => 1, 'ayuda_que' => 'Freno de servicio', 'ayuda_fuente' => 'Res. SRT 960/2015'],
            ['texto' => 'Bocina', 'tipo' => 'ok_nook', 'es_ley' => 1, 'obligatorio' => 1],
            ['texto' => 'Limpieza', 'tipo' => 'ok_nook', 'obligatorio' => 1],
        ]])->assertRedirect();
        $this->post("/mantenimiento/configuracion/revisiones/{$r->id}/publicar", ['version' => 2, 'motivo' => 'Alta inicial'])->assertRedirect();
        return [$m, $c, $tr];
    }

    private function habilitar(array $extra = []): void
    {
        DB::table('mantenimiento_operadores')->insert($extra + ['company_id' => 1, 'user_id' => 2, 'user_nombre' => 'Operador Uno', 'habilitado_autoelevador' => true, 'fecha_capacitacion' => '2026-01-10', 'vencimiento_revalidacion' => '2027-06-30', 'vencimiento_apto_medico' => '2027-06-30', 'vencimiento_credencial' => '2027-06-30', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_revisiones_borrador_vigente_obsoleta_y_cambio_legal(): void
    {
        [, $c, $tr] = $this->preparar();
        $this->get('/mantenimiento/configuracion')->assertOk()->assertSee('Control diario de autoelevador')->assertSee('Vigente rev. 1');
        $this->get("/mantenimiento/configuracion/checklists/$c")->assertOk()->assertSee('Frenos')->assertSee('Nuevo punto');
        $this->get('/mantenimiento/controles')->assertOk();
        $vigente = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $c)->first();
        $this->assertSame('vigente', $vigente->estado);
        $this->assertCount(3, json_decode($vigente->contenido, true)['items']);
        $this->post("/mantenimiento/configuracion/revisiones/{$vigente->id}", ['version' => $vigente->version, 'items' => [['texto' => 'X']]])->assertStatus(422);
        $this->post("/mantenimiento/configuracion/checklists/$c/revisiones")->assertRedirect();
        $b = DB::table('mantenimiento_checklist_revisiones')->where('estado', 'borrador')->first();
        $this->assertSame(2, (int) $b->numero);
        $this->assertCount(3, json_decode($b->contenido, true)['items']);
        $this->post("/mantenimiento/configuracion/revisiones/{$b->id}/publicar", ['version' => $b->version, 'motivo' => 'Revisión anual'])->assertRedirect();
        $this->assertSame(['obsoleta', 'vigente'], DB::table('mantenimiento_checklist_revisiones')->orderBy('numero')->pluck('estado')->all());
        // Cambiar la periodicidad crea una revisión nueva en borrador.
        $t = DB::table('mantenimiento_tipos_registro')->find($tr);
        $this->post("/mantenimiento/configuracion/tipos-registro/$tr", ['version' => $t->version, 'nombre' => $t->nombre, 'quien_completa' => 'operador', 'periodicidad_valor' => 2, 'periodicidad_unidad' => 'dia', 'es_ley' => 1, 'norma' => $t->norma, 'obligatorio' => 1, 'exige_firma' => 1, 'requiere_habilitacion' => 1, 'activo' => 1])->assertRedirect();
        $nuevo = DB::table('mantenimiento_checklist_revisiones')->where('estado', 'borrador')->first();
        $this->assertSame(3, (int) $nuevo->numero);
        $this->assertSame('dia', json_decode($nuevo->contenido, true)['tipo']['periodicidad_unidad']);
        $this->assertGreaterThan(0, DB::table('mantenimiento_historial')->where('entidad', 'checklist')->count());
    }

    public function test_todo_ok_solo_para_items_no_legales_ni_mediciones(): void
    {
        $this->assertTrue(Checklist::permiteTodoOk(['tipo' => 'ok_nook', 'es_ley' => false]));
        $this->assertFalse(Checklist::permiteTodoOk(['tipo' => 'ok_nook', 'es_ley' => true]));
        $this->assertFalse(Checklist::permiteTodoOk(['tipo' => 'medicion', 'es_ley' => false]));
        $items = Checklist::normalizarItems([['texto' => 'Frenos'], ['texto' => 'Frenos'], ['texto' => '']]);
        $this->assertSame(['frenos', 'frenos-2'], array_column($items, 'clave'));
    }

    public function test_operador_no_habilitado_o_vencido_no_puede_completar(): void
    {
        [$m, $c] = $this->preparar();
        $this->actingAs($this->operador);
        $this->get("/mantenimiento/maquinas/$m/controles/$c/nuevo")->assertOk()->assertSee('No figurás como operador habilitado');
        $this->post("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'borrador', 'fecha' => today()->toDateString()])->assertForbidden();
        $this->habilitar(['vencimiento_apto_medico' => today()->subDay()->toDateString()]);
        $this->post("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'borrador', 'fecha' => today()->toDateString()])->assertForbidden();
        $this->assertSame(0, DB::table('mantenimiento_ejecuciones')->count());
        $v = Checklist::vencimientos((object) ['vencimiento_revalidacion' => today()->addDays(10)->toDateString(), 'vencimiento_apto_medico' => null, 'vencimiento_credencial' => '2030-01-01']);
        $this->assertSame(['proximo', 'sin_dato', 'vigente'], array_column($v, 'estado'));
    }

    public function test_borrador_faltantes_y_completo_ok(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $this->actingAs($this->operador);
        $this->get("/mantenimiento/maquinas/$m/controles/$c/nuevo")->assertOk()->assertSee('Bien')->assertSee('No aplica')->assertSee('Declaro que hice este control');
        $this->post("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'borrador', 'fecha' => today()->toDateString(), 'hora' => '07:05', 'respuestas' => ['frenos' => ['respuesta' => 'ok']]])->assertRedirect();
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->assertSame('borrador', $x->estado);
        // Al volver a entrar retoma el borrador.
        $this->get("/mantenimiento/maquinas/$m/controles/$c/nuevo")->assertRedirect("/mantenimiento/controles/{$x->id}");
        // Completar sin todo respondido ni declaración: sigue en borrador con errores.
        $this->post("/mantenimiento/controles/{$x->id}", ['version' => $x->version, 'accion' => 'completar', 'fecha' => today()->toDateString(), 'respuestas' => ['frenos' => ['respuesta' => 'ok']]])->assertSessionHasErrors(['respuestas.bocina.respuesta', 'declaracion']);
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->assertSame('borrador', $x->estado);
        $this->post("/mantenimiento/controles/{$x->id}", ['version' => $x->version, 'accion' => 'completar', 'fecha' => today()->toDateString(), 'hora' => '07:10', 'horometro' => '1520.5', 'declaracion' => 1, 'respuestas' => ['frenos' => ['respuesta' => 'ok'], 'bocina' => ['respuesta' => 'ok'], 'limpieza' => ['respuesta' => 'no_aplica']]])->assertSessionHasNoErrors();
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->assertSame(['completa', 'ok', 'Operador Uno'], [$x->estado, $x->resultado, $x->firmado_nombre]);
        $this->assertNotNull($x->firmado_en);
        $this->assertEquals(1520.5, (float) DB::table('mantenimiento_maquinas')->value('horometro'));
        $this->assertSame(0, DB::table('mantenimiento_ordenes')->count());
        $this->get("/mantenimiento/controles/{$x->id}")->assertOk()->assertSee('con declaración');
    }

    public function test_no_ok_crea_orden_frena_y_solo_supervisor_rehabilita(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $this->actingAs($this->operador);
        $base = ['accion' => 'completar', 'fecha' => today()->toDateString(), 'declaracion' => 1, 'frenar' => 1];
        $this->post("/mantenimiento/maquinas/$m/controles/$c", $base + ['respuestas' => ['frenos' => ['respuesta' => 'no_ok'], 'bocina' => ['respuesta' => 'ok'], 'limpieza' => ['respuesta' => 'ok']]])->assertSessionHasErrors('respuestas.frenos.observacion');
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->post("/mantenimiento/controles/{$x->id}", $base + ['version' => $x->version, 'respuestas' => ['frenos' => ['respuesta' => 'no_ok', 'observacion' => 'El freno de mano no sostiene'], 'bocina' => ['respuesta' => 'ok'], 'limpieza' => ['respuesta' => 'ok']], 'fotos' => ['frenos' => UploadedFile::fake()->createWithContent('freno.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS1sAAAAASUVORK5CYII='))]])->assertSessionHasNoErrors();
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->assertSame(['completa', 'no_ok'], [$x->estado, $x->resultado]);
        $this->assertTrue((bool) $x->decision_pendiente);
        $o = DB::table('mantenimiento_ordenes')->first();
        $this->assertSame(['alta', 'pendiente', (int) $x->id], [$o->prioridad, $o->estado, (int) $o->ejecucion_id]);
        $this->assertStringContainsString('El freno de mano no sostiene', $o->descripcion);
        $resp = DB::table('mantenimiento_ejecucion_respuestas')->where('item_clave', 'frenos')->first();
        $this->assertSame((int) $o->id, (int) $resp->orden_id);
        Storage::disk('local')->assertExists($resp->foto_ruta);
        Mail::assertSent(\App\Mail\MantenimientoAsignado::class);
        $this->assertSame('frenada', DB::table('mantenimiento_maquinas')->value('bloqueo'));
        // El operador no puede rehabilitar.
        $this->post("/mantenimiento/maquinas/$m/decision", ['decision' => 'rehabilitar', 'motivo' => 'Ya está'])->assertForbidden();
        $this->actingAs($this->supervisor);
        $this->post("/mantenimiento/maquinas/$m/decision", ['decision' => 'reparacion', 'motivo' => 'Cambiar cable de freno', 'ejecucion_id' => $x->id])->assertRedirect();
        $this->assertSame('en_reparacion', DB::table('mantenimiento_maquinas')->value('bloqueo'));
        $this->assertFalse((bool) DB::table('mantenimiento_ejecuciones')->value('decision_pendiente'));
        $this->post("/mantenimiento/maquinas/$m/decision", ['decision' => 'rehabilitar', 'motivo' => 'Cable cambiado y probado'])->assertRedirect();
        $this->assertNull(DB::table('mantenimiento_maquinas')->value('bloqueo'));
        $d = DB::table('mantenimiento_decisiones')->orderBy('id')->get();
        $this->assertSame(['reparacion', 'rehabilitar'], $d->pluck('decision')->all());
        $this->assertSame('Supervisor', $d[1]->user_nombre);
        $this->assertNotNull($d[1]->decidido_en);
    }

    public function test_aislamiento_por_empresa_y_permisos(): void
    {
        [$m, $c] = $this->preparar();
        $otro = new MantenimientoFase1Supervisor; $otro->forceFill(['id' => 3, 'name' => 'Otra empresa', 'activo' => true, 'company_id' => 2]);
        $this->actingAs($otro);
        $this->get("/mantenimiento/maquinas/$m/controles/$c/nuevo")->assertNotFound();
        $this->get("/mantenimiento/configuracion/checklists/$c")->assertNotFound();
        $this->actingAs($this->operador);
        $this->get('/mantenimiento/configuracion')->assertForbidden();
        $this->get('/mantenimiento/operadores')->assertForbidden();
        $this->get('/mantenimiento/controles')->assertOk()->assertSee('Mis controles de hoy')->assertSee('Empezar')->assertSee('Avisar una falla');
        $this->get('/mantenimiento/controles/registro')->assertOk()->assertSee('Registro de controles');
    }

    public function test_operadores_y_documentos_de_la_ficha(): void
    {
        [$m] = $this->preparar();
        $this->get('/mantenimiento/operadores')->assertOk()->assertSee('Operador Uno')->assertDontSee('Otra empresa');
        $this->post('/mantenimiento/operadores/2', ['habilitado_autoelevador' => 1, 'fecha_capacitacion' => '2026-03-01', 'vencimiento_revalidacion' => '2027-03-01'])->assertRedirect();
        $this->assertTrue((bool) DB::table('mantenimiento_operadores')->where('user_id', 2)->value('habilitado_autoelevador'));
        $this->post('/mantenimiento/operadores/3', ['habilitado_autoelevador' => 1])->assertNotFound();
        $this->get('/mantenimiento/operadores?estado=habilitados')->assertOk()->assertSee('Operador Uno')->assertDontSee('>Supervisor<', false)->assertSee('Mostrando 1 de 2');
        $this->get('/mantenimiento/operadores?estado=sin_dato')->assertOk()->assertSee('Operador Uno');
        $this->get('/mantenimiento/operadores?estado=vencidos')->assertOk()->assertSee('Ningún usuario coincide');
        $this->get('/mantenimiento/operadores?buscar=super')->assertOk()->assertSee('Mostrando 1 de 2')->assertDontSee('>Operador Uno<', false);
        $this->post("/mantenimiento/maquinas/$m/documentos", ['titulo' => 'Manual de operación', 'tipo' => 'manual', 'url' => 'https://example.com/manual.pdf'])->assertRedirect();
        $this->post("/mantenimiento/maquinas/$m/documentos", ['titulo' => 'Despiece', 'tipo' => 'despiece', 'archivo' => UploadedFile::fake()->create('despiece.pdf', 100, 'application/pdf')])->assertRedirect();
        $doc = DB::table('mantenimiento_maquina_documentos')->first();
        $this->get("/mantenimiento/maquinas/$m")->assertOk()->assertSee('Manual de operación')->assertSee('Control diario de autoelevador');
        $this->post("/mantenimiento/maquinas/$m/documentos/{$doc->id}/anular", ['motivo' => 'Link roto'])->assertRedirect();
        $this->assertNotNull(DB::table('mantenimiento_maquina_documentos')->where('id', $doc->id)->value('anulado_en'));
        $this->assertSame(2, DB::table('mantenimiento_maquina_documentos')->count());
    }

    private function base(int $c): string
    {
        $revs = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $c)->orderByDesc('numero')->get();
        $r = $revs->firstWhere('estado', 'borrador') ?? $revs->firstWhere('estado', 'vigente');
        return $r->id.'-'.$r->version;
    }

    private function controlConFalla(int $m, int $c): object
    {
        $this->actingAs($this->operador);
        $this->post("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'completar', 'fecha' => today()->toDateString(), 'declaracion' => 1, 'frenar' => 1, 'respuestas' => ['frenos' => ['respuesta' => 'ok'], 'bocina' => ['respuesta' => 'no_ok', 'observacion' => 'No suena'], 'limpieza' => ['respuesta' => 'ok']]])->assertSessionHasNoErrors();
        return DB::table('mantenimiento_ejecuciones')->orderByDesc('id')->first();
    }

    public function test_puntos_como_calidad_crean_copia_de_trabajo_y_fallas(): void
    {
        [, $c] = $this->preparar();
        $this->get("/mantenimiento/configuracion/checklists/$c/puntos/nuevo")->assertOk()->assertSee('Fallas frecuentes');
        $this->post("/mantenimiento/configuracion/checklists/$c/puntos", ['base' => $this->base($c), 'texto' => 'Luces', 'tipo' => 'ok_nook', 'orden' => 1, 'obligatorio' => 1, 'fallas' => "No prende\nLámpara rota\nOtro\nno prende"])->assertRedirect()->assertSessionHasNoErrors();
        $b = DB::table('mantenimiento_checklist_revisiones')->where('estado', 'borrador')->first();
        $this->assertSame(2, (int) $b->numero);
        $items = json_decode($b->contenido, true)['items'];
        $this->assertSame(['luces', 'frenos', 'bocina', 'limpieza'], array_column($items, 'clave'));
        $this->assertSame(['No prende', 'Lámpara rota'], $items[0]['fallas']);
        // La vigente no cambia hasta publicar.
        $this->assertCount(3, json_decode(DB::table('mantenimiento_checklist_revisiones')->where('estado', 'vigente')->value('contenido'), true)['items']);
        // Un formulario viejo (otra versión) no pisa cambios ajenos.
        $this->post("/mantenimiento/configuracion/checklists/$c/puntos/bocina", ['base' => '1-1', 'texto' => 'Bocina fuerte', 'tipo' => 'ok_nook', 'orden' => 2])->assertSessionHasErrors('base');
        $this->get("/mantenimiento/configuracion/checklists/$c/puntos/bocina/editar")->assertOk()->assertSee('Bocina');
        $this->post("/mantenimiento/configuracion/checklists/$c/puntos/bocina", ['base' => $this->base($c), 'texto' => 'Bocina fuerte', 'tipo' => 'ok_nook', 'orden' => 4, 'fallas' => 'No suena'])->assertSessionHasNoErrors();
        $this->post("/mantenimiento/configuracion/checklists/$c/puntos/limpieza/quitar", ['base' => $this->base($c)])->assertSessionHasNoErrors();
        $items = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('estado', 'borrador')->value('contenido'), true)['items'];
        $this->assertSame(['luces', 'frenos', 'bocina'], array_column($items, 'clave'));
        $this->assertSame('Bocina fuerte', $items[2]['texto']);
        $this->assertSame(1, DB::table('mantenimiento_checklist_revisiones')->where('estado', 'borrador')->count());
        $this->actingAs($this->operador);
        $this->get("/mantenimiento/configuracion/checklists/$c/puntos/nuevo")->assertForbidden();
    }

    public function test_sector_administrador_de_club_comofra_puede_configurar(): void
    {
        $this->preparar();
        $admin = new MantenimientoFase1Operador; $admin->forceFill(['id' => 2, 'name' => 'Operador Uno', 'activo' => true, 'company_id' => 1]);
        $admin->setRelation('sectors', collect([(object) ['active' => true, 'pivot' => (object) ['active' => true], 'company_id' => 1, 'code' => 'Adm', 'name' => 'Administrador']]));
        $this->actingAs($admin)->get('/mantenimiento/configuracion')->assertOk();
        $this->actingAs($this->operador)->get('/mantenimiento/configuracion')->assertForbidden();
    }

    public function test_control_desde_el_celular_guarda_solo_y_firma(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $this->actingAs($this->operador);
        $hoy = today()->toDateString();
        $j = $this->postJson("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'borrador', 'fecha' => $hoy, 'hora' => '07:00', 'respuestas' => ['frenos' => ['respuesta' => 'ok']]])->assertOk()->json();
        $this->assertTrue($j['ok']);
        // Un reintento sin señal no crea otro borrador.
        $j2 = $this->postJson("/mantenimiento/maquinas/$m/controles/$c", ['accion' => 'borrador', 'fecha' => $hoy])->assertOk()->json();
        $this->assertSame([$j['id'], true], [$j2['id'], $j2['existente']]);
        $this->assertSame(1, DB::table('mantenimiento_ejecuciones')->count());
        $this->get('/mantenimiento/controles')->assertOk()->assertSee('A medias · 1 de 3')->assertSee('Seguir');
        $this->get("/mantenimiento/controles/{$j['id']}")->assertOk()->assertSee('Declaro que hice este control');
        $r = $this->postJson("/mantenimiento/controles/{$j['id']}", ['accion' => 'completar', 'version' => $j['version'], 'fecha' => $hoy, 'respuestas' => ['frenos' => ['respuesta' => 'ok']]])->assertStatus(422)->json();
        $this->assertArrayHasKey('declaracion', $r['errors']);
        $foto = UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aS1sAAAAASUVORK5CYII='));
        $f = $this->postJson("/mantenimiento/controles/{$j['id']}", ['accion' => 'completar', 'version' => $r['version'], 'fecha' => $hoy, 'hora' => '07:12', 'declaracion' => 1, 'frenar' => 1, 'respuestas' => ['frenos' => ['respuesta' => 'ok'], 'bocina' => ['respuesta' => 'no_ok', 'observacion' => 'No suena · Suena bajo'], 'limpieza' => ['respuesta' => 'no_aplica']], 'fotos' => ['bocina' => $foto]])->assertOk()->json();
        $this->assertTrue($f['completo']);
        $this->assertStringEndsWith('/mantenimiento/controles', $f['redirect']);
        $x = DB::table('mantenimiento_ejecuciones')->first();
        $this->assertSame(['completa', 'no_ok', '07:12'], [$x->estado, $x->resultado, substr($x->hora, 0, 5)]);
        $this->assertSame('frenada', DB::table('mantenimiento_maquinas')->value('bloqueo'));
        $this->assertStringContainsString('No suena · Suena bajo', DB::table('mantenimiento_ordenes')->value('descripcion'));
        $this->get('/mantenimiento/controles')->assertOk()->assertSee('No usar');
    }

    public function test_qr_por_equipo_abre_su_control(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $this->post("/mantenimiento/maquinas/$m/qr")->assertRedirect();
        $token = DB::table('mantenimiento_maquinas')->value('qr_token');
        $this->assertSame(40, strlen($token));
        $this->get("/mantenimiento/qr-etiquetas?maquina=$m")->assertOk()->assertSee('<svg', false)->assertSee('AUTOELEVADOR');
        $this->actingAs($this->operador);
        $this->post("/mantenimiento/maquinas/$m/qr")->assertForbidden();
        $this->get("/mantenimiento/qr/$token")->assertRedirect("/mantenimiento/maquinas/$m/controles/$c/nuevo");
        $this->get('/mantenimiento/qr/'.str_repeat('x', 40))->assertNotFound();
        // Sin checklist publicado, el QR explica el motivo.
        DB::table('mantenimiento_checklist_revisiones')->update(['estado' => 'borrador']);
        $this->get("/mantenimiento/qr/$token")->assertRedirect('/mantenimiento/controles?maquina='.$m)->assertSessionHas('warning', 'Este equipo todavía no tiene un control publicado. Avisá a Mantenimiento.');
        $this->actingAs($this->supervisor)->get("/mantenimiento/qr/$token")->assertRedirect("/mantenimiento/maquinas/$m")->assertSessionHas('warning');
        DB::table('mantenimiento_checklist_revisiones')->update(['estado' => 'vigente']);
        $this->actingAs($this->operador);
        $this->actingAs($this->supervisor)->post("/mantenimiento/maquinas/$m/qr/quitar")->assertRedirect();
        $this->assertNull(DB::table('mantenimiento_maquinas')->value('qr_token'));
        $this->actingAs($this->operador)->get("/mantenimiento/qr/$token")->assertNotFound();
    }

    public function test_aviso_de_falla_crea_orden_y_frena(): void
    {
        [$m] = $this->preparar();
        $this->actingAs($this->operador);
        $this->get("/mantenimiento/avisos/nuevo?maquina=$m")->assertOk()->assertSee('Enviar aviso');
        // Sin registro de operador: se crea la orden (alta, porque pidió no usarlo) pero no se frena.
        $this->post('/mantenimiento/avisos', ['maquina_id' => $m, 'descripcion' => 'Pierde aceite', 'frenar' => 1])->assertRedirect('/mantenimiento/controles')->assertSessionHas('warning');
        $this->assertNull(DB::table('mantenimiento_maquinas')->value('bloqueo'));
        $this->habilitar();
        $this->post('/mantenimiento/avisos', ['maquina_id' => $m, 'descripcion' => 'No frena', 'frenar' => 1])->assertRedirect('/mantenimiento/controles');
        $this->assertSame('frenada', DB::table('mantenimiento_maquinas')->value('bloqueo'));
        $this->assertSame(['alta', 'alta'], DB::table('mantenimiento_ordenes')->orderBy('id')->pluck('prioridad')->all());
        // La orden del equipo frenado ya trae la parada iniciada; la que no frenó queda sin dato.
        $this->assertSame([null, 1], DB::table('mantenimiento_ordenes')->orderBy('id')->pluck('equipo_parado')->map(fn ($v) => $v === null ? null : (int) $v)->all());
        $this->assertNotNull(DB::table('mantenimiento_ordenes')->orderByDesc('id')->value('parada_inicio'));
        $this->assertSame(['correctiva', 'correctiva'], DB::table('mantenimiento_ordenes')->orderBy('id')->pluck('tipo')->all());
        $this->post('/mantenimiento/avisos', ['maquina_id' => $m, 'descripcion' => ''])->assertSessionHasErrors('descripcion');
    }

    public function test_corregir_control_firmado_anula_con_motivo_y_sigue_la_orden(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $x = $this->controlConFalla($m, $c);
        $this->assertSame(1, DB::table('mantenimiento_ordenes')->count());
        $this->post("/mantenimiento/controles/{$x->id}/corregir", ['version' => $x->version, 'motivo' => 'Era la bocina de otro equipo'])->assertForbidden();
        $this->actingAs($this->supervisor);
        $this->get("/mantenimiento/controles/{$x->id}/informe")->assertOk()->assertSee('No suena')->assertSee('Firmado electrónicamente');
        $this->post("/mantenimiento/controles/{$x->id}/corregir", ['version' => $x->version, 'motivo' => 'Era la bocina de otro equipo'])->assertRedirect();
        $orig = DB::table('mantenimiento_ejecuciones')->find($x->id);
        $this->assertSame('anulada', $orig->estado);
        $this->assertStringContainsString('Corrección', $orig->motivo_anulacion);
        $copia = DB::table('mantenimiento_ejecuciones')->where('corrige_id', $x->id)->first();
        $this->assertSame('borrador', $copia->estado);
        $this->assertSame(3, DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $copia->id)->count());
        $this->post("/mantenimiento/controles/{$copia->id}", ['version' => $copia->version, 'accion' => 'completar', 'fecha' => $copia->fecha, 'declaracion' => 1, 'respuestas' => ['frenos' => ['respuesta' => 'ok'], 'bocina' => ['respuesta' => 'no_ok', 'observacion' => 'Suena bajo'], 'limpieza' => ['respuesta' => 'ok']]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('mantenimiento_ordenes')->count());
        $this->assertSame('completa', DB::table('mantenimiento_ejecuciones')->where('id', $copia->id)->value('estado'));
        $this->assertSame((int) DB::table('mantenimiento_ordenes')->value('id'), (int) DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $copia->id)->where('item_clave', 'bocina')->value('orden_id'));
        $this->get('/mantenimiento/controles/registro?firmo=Supervisor')->assertOk()->assertSee('Informe');
    }

    public function test_tablero_de_alertas_en_mantenimiento(): void
    {
        [$m, $c] = $this->preparar(); $this->habilitar();
        $this->get('/mantenimiento')->assertOk()->assertSee('Controles de hoy sin hacer');
        $this->controlConFalla($m, $c);
        $this->actingAs($this->supervisor)->get('/mantenimiento')->assertOk()->assertSee('Alertas de la maquinaria')->assertSee('No usar (1)')->assertSee('Fallas en los últimos 30 días')->assertSee('Esperan decisión del supervisor');
    }
}
