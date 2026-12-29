<?php

namespace Tests\Feature;

use App\Models\{HallazgoCalidad, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use Illuminate\Support\Facades\Mail;
use App\Mail\HallazgoAsignado;

class HallazgosCalidadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['hallazgos.copias' => ['industrial@comofrasrl.com.ar', 'gustavog@live.com.ar']]);
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true], 'database.connections.club_comofra' => ['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true]]);
        DB::purge('sqlite'); DB::purge('club_comofra');
        Schema::create('planes_produccion', fn (Blueprint $t) => $t->id());
        Schema::create('unidades_produccion', fn (Blueprint $t) => $t->id());
        Schema::connection('club_comofra')->create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->boolean('activo'); $t->unsignedBigInteger('company_id'); });
        (require base_path('database/migrations/2026_11_11_120000_create_calidad_hallazgos.php'))->up();
        (require base_path('database/migrations/2026_11_14_120000_add_eficacia_to_calidad_hallazgos.php'))->up();
        foreach ([1,2,3] as $id) DB::connection('club_comofra')->table('users')->insert(['id'=>$id,'name'=>'Usuario '.$id,'email'=>"u$id@example.test",'activo'=>true,'company_id'=>$id===3 ? 2 : 1]);
        Storage::fake('local');
    }
    private function usuario(int $id): User { return $this->conSectores(User::findOrFail($id), ["Calidad" => "Cal"]); }
    public function test_correo_asignado_con_copias_y_plantilla(): void
    {
        $h = $this->registrar();
        Mail::assertSent(HallazgoAsignado::class, function ($correo) use ($h) {
            return $correo->hasTo('u2@example.test') && $correo->hasCc('industrial@comofrasrl.com.ar')
                && $correo->hasCc('gustavog@live.com.ar') && $correo->hallazgo->id === $h->id;
        });
        Mail::assertSentCount(1);
        $html = (new HallazgoAsignado($h->load(['responsable','autor','plan','unidad'])))->render();
        $this->assertStringContainsString('Soldadura incompleta', $html);
        $this->assertStringContainsString(route('hallazgos.show', $h), $html);
    }
    public function test_sin_correo_valido_guarda_y_advierte(): void
    {
        DB::connection('club_comofra')->table('users')->where('id',2)->update(['email'=>'']);
        $this->actingAs($this->usuario(1))->post(route('hallazgos.store'), ['tipo'=>'NC','origen'=>'Producción interna','titulo'=>'Prueba','descripcion'=>'Detalle','responsable_id'=>2])->assertSessionHas('warning');
        $this->assertSame(1, HallazgoCalidad::count());
        Mail::assertNothingSent();
    }
    public function test_fallo_correo_no_pierde_el_hallazgo(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP no disponible'));
        $this->actingAs($this->usuario(1))->post(route('hallazgos.store'), ['tipo'=>'NC','origen'=>'Producción interna','titulo'=>'Prueba','descripcion'=>'Detalle','responsable_id'=>2])->assertSessionHas('warning');
        $this->assertSame(1, HallazgoCalidad::count());
    }
    public function test_informe_incluye_datos_y_foto_sin_menu_y_respeta_empresa(): void
    {
        $h = $this->registrar();
        $movimiento = $h->historial()->first();
        Storage::disk('local')->put('hallazgos/evidencia.jpg', 'foto');
        $movimiento->update(['foto' => 'hallazgos/evidencia.jpg']);
        $this->get(route('hallazgos.informe', $h))->assertOk()
            ->assertSee('Informe de hallazgo de calidad')->assertSee('Soldadura incompleta')
            ->assertSee('logos/ImgLogoCircular-SF-r.png')->assertSee(route('hallazgos.foto', [$h, $movimiento]))
            ->assertDontSee('id="menuLateral"', false)->assertDontSee('Guardar seguimiento');
        $this->actingAs($this->usuario(3))->get(route('hallazgos.informe', $h))->assertNotFound();
        $this->actingAs($this->usuario(2))->get(route('hallazgos.informe', $h))->assertOk();
        DB::connection('club_comofra')->table('users')->where('id', 2)->update(['activo' => false]);
        $this->actingAs($this->usuario(2))->get(route('hallazgos.informe', $h))->assertForbidden();
    }

    public function test_edicion_exclusiva_del_autor_con_historial_y_control_de_version(): void
    {
        $h = $this->registrar();
        $datos = ['titulo'=>'Titulo corregido', 'descripcion'=>'Descripcion corregida', 'origen'=>$h->origen, 'responsable_id'=>2, 'motivo'=>'Corregir detalle de la falla', 'version'=>$h->historial()->max('id')];
        $this->get(route('hallazgos.show', $h))->assertSee('Editar hallazgo');
        $this->get(route('hallazgos.editar', $h))->assertOk()->assertSee('Motivo de la modificacion');
        $this->actingAs($this->usuario(2))->get(route('hallazgos.editar', $h))->assertForbidden();
        $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertForbidden();
        $this->actingAs($this->usuario(3))->get(route('hallazgos.editar', $h))->assertNotFound();
        $this->actingAs($this->usuario(1))->put(route('hallazgos.guardar-edicion', $h), array_replace($datos, ['motivo'=>'']))->assertSessionHasErrors('motivo');
        $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertRedirect(route('hallazgos.show', $h));
        $this->assertSame('Titulo corregido', $h->fresh()->titulo);
        $this->assertSame('abierto', $h->fresh()->estado);
        $this->assertSame(2, $h->historial()->count());
        $mov = $h->historial()->reorder('id', 'desc')->first();
        $this->assertSame('edicion', $mov->accion);
        $this->assertStringContainsString('Soldadura incompleta', $mov->detalle);
        $this->assertStringContainsString('Corregir detalle de la falla', $mov->detalle);
        $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertStatus(409);
        foreach (['cerrado', 'anulado'] as $estado) {
            $h->update(['estado'=>$estado]);
            $this->get(route('hallazgos.editar', $h))->assertStatus(409);
            $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertStatus(409);
            $this->get(route('hallazgos.show', $h))->assertDontSee('Editar hallazgo');
        }
    }

    public function test_reasignacion_en_edicion_notifica_y_no_admite_otra_empresa(): void
    {
        $h = $this->registrar();
        Mail::fake();
        $datos = ['titulo'=>$h->titulo, 'descripcion'=>$h->descripcion, 'origen'=>$h->origen, 'responsable_id'=>3, 'motivo'=>'Reasignar', 'version'=>$h->historial()->max('id')];
        $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertSessionHasErrors('responsable_id');
        $this->assertSame(2, (int) $h->fresh()->responsable_id);
        $datos['responsable_id'] = 1;
        $this->put(route('hallazgos.guardar-edicion', $h), $datos)->assertRedirect();
        $this->assertSame(1, (int) $h->fresh()->responsable_id);
        Mail::assertSent(HallazgoAsignado::class, fn ($m) => $m->hasTo('u1@example.test') && $m->hasCc('industrial@comofrasrl.com.ar'));
        Mail::assertSentCount(1);
    }

    public function test_fuera_de_calidad_solo_ve_los_propios_o_asignados(): void
    {
        $h = $this->registrar();
        DB::connection('club_comofra')->table('users')->insert(['id'=>4,'name'=>'Operario','email'=>'u4@example.test','activo'=>true,'company_id'=>1]);
        $sinSector = fn (int $id) => $this->conSectores(User::findOrFail($id), []);
        // Autor y responsable sin sector Calidad lo siguen viendo y trabajando.
        $this->actingAs($sinSector(1))->get(route('hallazgos.index'))->assertOk()->assertSee('Soldadura incompleta');
        $this->actingAs($sinSector(2))->get(route('hallazgos.show', $h))->assertOk();
        // Otro usuario sin sector Calidad no lo ve; Calidad ve todos.
        $this->actingAs($sinSector(4))->get(route('hallazgos.index'))->assertOk()->assertDontSee('Soldadura incompleta');
        $this->actingAs($sinSector(4))->get(route('hallazgos.show', $h))->assertNotFound();
        $this->actingAs($this->conSectores(User::findOrFail(4), ['Calidad' => 'Cal']))->get(route('hallazgos.show', $h))->assertOk();
    }

    private function registrar(): HallazgoCalidad
    {
        $this->actingAs($this->usuario(1))->post(route('hallazgos.store'), ['tipo'=>'NC','origen'=>'Producción interna','titulo'=>'Soldadura incompleta','descripcion'=>'Revisar unión','responsable_id'=>2])->assertRedirect();
        return HallazgoCalidad::firstOrFail();
    }
    private function seguimiento(HallazgoCalidad $h, string $accion, array $extra=[])
    {
        $extra += match ($accion) {
            'terminar' => ['criterio_eficacia' => 'Inspeccionar próximas diez unidades', 'fecha_verificacion_prevista' => today()->addDays(7)->format('Y-m-d')],
            'validar', 'devolver' => ['resultado_eficacia' => 'Diez unidades inspeccionadas, resultado registrado'],
            default => [],
        };
        return $this->post(route('hallazgos.actualizar',$h), ['accion_form'=>$accion,'version'=>$h->historial()->max('id'),'detalle'=>'Resultado documentado']+$extra);
    }
    public function test_circuito_y_permisos_conservan_historial(): void
    {
        $h=$this->registrar();
        $datos=['causa'=>'Faltó repasar','accion'=>'Rehacer unión','fecha_compromiso'=>today()->addDay()->format('Y-m-d')];
        $this->seguimiento($h,'responder',$datos)->assertForbidden();
        $this->actingAs($this->usuario(2));
        $this->seguimiento($h,'responder',$datos)->assertRedirect();
        $this->assertSame('en_accion',$h->fresh()->estado);
        $this->seguimiento($h,'terminar')->assertRedirect();
        $this->seguimiento($h,'validar')->assertForbidden();
        $this->actingAs($this->usuario(1));
        $this->seguimiento($h,'devolver')->assertRedirect();
        $this->actingAs($this->usuario(2));
        $this->seguimiento($h,'terminar')->assertRedirect();
        $this->actingAs($this->usuario(1));
        $this->seguimiento($h,'validar')->assertRedirect();
        $this->assertSame('cerrado',$h->fresh()->estado);
        $this->assertSame(6,$h->historial()->count());
        $this->get(route('hallazgos.show',$h))->assertOk()->assertSee('Soldadura incompleta');
        $this->get(route('hallazgos.index'))->assertOk()->assertDontSee('Soldadura incompleta');
        $this->get(route('hallazgos.index',['estado'=>'todos']))->assertOk()->assertSee('Soldadura incompleta');
    }
    public function test_exige_plan_y_evidencia_de_eficacia(): void
    {
        $h = $this->registrar();
        $this->actingAs($this->usuario(2));
        $this->seguimiento($h, 'responder', ['causa'=>'Causa', 'accion'=>'Acción', 'fecha_compromiso'=>today()->addDay()->format('Y-m-d')])->assertRedirect();
        $this->seguimiento($h, 'terminar', ['criterio_eficacia'=>'', 'fecha_verificacion_prevista'=>''])->assertSessionHasErrors(['criterio_eficacia', 'fecha_verificacion_prevista']);
        $this->assertSame('en_accion', $h->fresh()->estado);
        $this->seguimiento($h, 'terminar')->assertRedirect();
        $this->actingAs($this->usuario(1));
        $this->seguimiento($h, 'validar', ['resultado_eficacia'=>''])->assertSessionHasErrors('resultado_eficacia');
        $this->assertSame('por_verificar', $h->fresh()->estado);
        $this->seguimiento($h, 'validar')->assertRedirect();
        $this->assertSame(1, (int) $h->fresh()->verificado_por);
        $this->assertNotNull($h->fresh()->verificado_en);
        $this->assertStringContainsString('Resultado de eficacia', $h->historial()->reorder('id', 'desc')->first()->detalle);
    }
    public function test_aislamiento_empresa_y_version_desactualizada(): void
    {
        $h=$this->registrar();
        $this->actingAs($this->usuario(3))->get(route('hallazgos.show',$h))->assertNotFound();
        $this->actingAs($this->usuario(2))->post(route('hallazgos.actualizar',$h),['accion_form'=>'terminar','version'=>0,'detalle'=>'Prueba','criterio_eficacia'=>'Inspección','fecha_verificacion_prevista'=>today()->addDay()->format('Y-m-d')])->assertStatus(409);
        $this->assertSame('abierto',$h->fresh()->estado);
    }
    public function test_anulacion_requiere_autor_y_motivo_y_conserva_historial(): void
    {
        $h=$this->registrar();
        $this->actingAs($this->usuario(2));
        $this->seguimiento($h,'anular')->assertForbidden();
        $this->actingAs($this->usuario(1));
        $this->post(route('hallazgos.actualizar',$h),['accion_form'=>'anular','version'=>$h->historial()->max('id'),'detalle'=>''])->assertSessionHasErrors('detalle');
        $this->seguimiento($h,'anular')->assertRedirect();
        $this->assertSame('anulado',$h->fresh()->estado);
        $this->assertSame(2,$h->historial()->count());
        $this->get(route('hallazgos.index'))->assertOk()->assertDontSee('Soldadura incompleta');
        $this->get(route('hallazgos.index',['estado'=>'anulado']))->assertOk()->assertSee('Soldadura incompleta');
        $this->get(route('hallazgos.show',$h))->assertOk()->assertDontSee('Confirmar anulación');
        $this->seguimiento($h,'anular')->assertStatus(409);
    }
    public function test_graficos_respetan_filtros_empresa_y_cierres(): void
    {
        $h=$this->registrar();
        $h->update(['created_at'=>today()->startOfMonth(), 'estado'=>'cerrado', 'verificado_en'=>now()]);
        $otro=$h->replicate();$otro->numero=99;$otro->company_id=2;$otro->save();
        $this->get(route('hallazgos.index',['estado'=>'todos']))->assertOk()->assertViewHas('resumen',fn($r)=>$r['total']===1 && $r['abiertos']===0)
            ->assertViewHas('evolucion',fn($e)=>$e[5]['creados']===1 && $e[5]['cerrados']===1)->assertSee('Hallazgos por responsable');
        $this->get(route('hallazgos.index'))->assertOk()->assertViewHas('resumen',fn($r)=>$r['total']===0);
        $this->get(route('hallazgos.index',['estado'=>'todos','responsable'=>1]))->assertOk()->assertViewHas('resumen',fn($r)=>$r['total']===0);
        $this->get(route('hallazgos.index',['estado'=>'todos','hasta'=>today()->toDateString()]))->assertOk();
        $this->get(route('hallazgos.index',['desde'=>today()->addDay()->toDateString(),'hasta'=>today()->toDateString()]))->assertSessionHasErrors('hasta');
        $this->get(route('hallazgos.index',['estado'=>'todos','desde'=>today()->addDay()->toDateString()]))->assertOk()->assertViewHas('resumen',fn($r)=>$r['total']===0);
    }
    public function test_foto_privada_y_formulario(): void
    {
        $this->actingAs($this->usuario(1))->get(route('hallazgos.create'))->assertOk()->assertSee('Responsable de la acción');
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6SAAAAABJRU5ErkJggg==');
        $archivo=UploadedFile::fake()->createWithContent('evidencia.png',$png);
        $this->post(route('hallazgos.store'),['tipo'=>'OBS','origen'=>'Producción interna','titulo'=>'Revisión visual','descripcion'=>'Foto de referencia','responsable_id'=>2,'foto'=>$archivo])->assertRedirect();
        $h=HallazgoCalidad::firstOrFail(); $m=$h->historial()->first();
        Storage::disk('local')->assertExists($m->foto);
        $this->get(route('hallazgos.foto',[$h,$m]))->assertOk();
        $this->actingAs($this->usuario(3))->get(route('hallazgos.foto',[$h,$m]))->assertNotFound();
    }
}
