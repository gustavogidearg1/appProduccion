<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class ExportacionUnidadesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''];
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => $sqlite, 'database.connections.cotizador' => $sqlite,
            'database.connections.club_comofra' => $sqlite, 'session.driver' => 'array']);
        DB::purge('sqlite'); DB::purge('cotizador'); DB::purge('club_comofra');

        $club = Schema::connection('club_comofra');
        $club->create('users', function ($t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->boolean('activo'); $t->unsignedBigInteger('company_id'); $t->timestamps(); });
        $club->create('sectors', function ($t) { $t->id(); $t->unsignedBigInteger('company_id'); $t->string('name'); $t->string('code')->nullable(); $t->boolean('calidad')->default(false); $t->boolean('active'); $t->timestamps(); });
        $club->create('sector_user', function ($t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('sector_id'); $t->boolean('principal')->default(false); $t->boolean('active'); $t->timestamps(); });
        $c = DB::connection('club_comofra');
        $c->table('sectors')->insert([['id' => 1, 'company_id' => 2, 'name' => 'Administrador', 'code' => 'Adm', 'active' => 1], ['id' => 8, 'company_id' => 2, 'name' => 'Ventas', 'code' => 'Ven', 'active' => 1]]);
        $c->table('users')->insert([['id' => 14, 'name' => 'Admin', 'activo' => 1, 'company_id' => 2], ['id' => 15, 'name' => 'Vendedor', 'activo' => 1, 'company_id' => 2]]);
        $c->table('sector_user')->insert([['user_id' => 14, 'sector_id' => 1, 'active' => 1], ['user_id' => 15, 'sector_id' => 8, 'active' => 1]]);

        Schema::create('planes_produccion', function ($t) { $t->id(); $t->integer('numero'); $t->string('estado'); $t->date('fecha_planificada')->nullable(); $t->date('fecha_fin_planificada')->nullable(); });
        Schema::create('plan_productos', function ($t) { $t->id(); $t->integer('plan_produccion_id'); $t->integer('producto_id'); $t->decimal('cantidad', 10, 2); });
        Schema::create('unidades_produccion', function ($t) { $t->id(); $t->integer('plan_producto_id'); $t->integer('numero_unidad')->nullable(); $t->integer('cliente_id')->nullable(); $t->string('chasis')->nullable(); $t->string('serie')->nullable(); $t->string('color')->nullable(); $t->string('estado'); });
        Schema::create('etapas_produccion', function ($t) { $t->id(); $t->string('codigo'); $t->string('nombre'); $t->string('alcance'); $t->integer('orden'); $t->boolean('activo'); });
        Schema::create('avances_produccion', function ($t) { $t->id(); $t->integer('plan_produccion_id')->nullable(); $t->integer('unidad_produccion_id')->nullable(); $t->integer('etapa_id'); $t->string('estado'); $t->dateTime('fecha_inicio')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->dateTime('fecha_inicio_planificada')->nullable(); $t->dateTime('fecha_fin_planificada')->nullable(); });
        Schema::create('clientes', function ($t) { $t->id(); $t->string('nombre'); });
        Schema::create('ventas', function ($t) { $t->id(); $t->integer('cliente_id'); $t->date('fecha'); $t->date('fecha_entrega_pactada')->nullable(); $t->string('estado'); });
        Schema::create('venta_detalles', function ($t) { $t->id(); $t->integer('venta_id'); $t->integer('producto_id')->nullable(); });
        Schema::create('venta_asignacions', function ($t) { $t->id(); $t->integer('unidad_produccion_id'); $t->integer('venta_detalle_id'); $t->string('estado'); });
        Schema::create('entregas_unidad', function ($t) { $t->id(); $t->integer('unidad_produccion_id'); $t->date('fecha'); });
        Schema::create('producto_plazos_entrega', function ($t) { $t->id(); $t->integer('producto_id'); $t->integer('etapa_id'); $t->boolean('activo'); $t->integer('dias_habiles')->default(0); $t->boolean('desde_hoy')->default(false); });
        Schema::create('calendario_no_laboral', function ($t) { $t->id(); $t->boolean('activo'); $t->date('desde')->nullable(); $t->date('hasta')->nullable(); $t->string('motivo')->nullable(); });
        Schema::create('demoras_produccion', function ($t) { $t->id(); $t->integer('plan_produccion_id')->nullable(); $t->integer('unidad_produccion_id')->nullable(); $t->integer('dias_habiles')->default(0); $t->string('motivo')->nullable(); $t->dateTime('resuelta_at')->nullable(); });
        Schema::connection('cotizador')->create('familias', function ($t) { $t->id(); $t->string('nombre'); });
        Schema::connection('cotizador')->create('productos', function ($t) { $t->id(); $t->integer('codigo'); $t->string('nombre'); $t->integer('familia_id')->nullable(); $t->integer('tipo_id')->nullable(); $t->decimal('ue_produccion', 8, 2)->nullable(); $t->boolean('activo')->default(true); });
        (require base_path('database/migrations/2026_11_26_120000_add_terceros_to_avances_plan.php'))->up();
        (require base_path('database/migrations/2026_12_31_130000_create_exportacion_accesos.php'))->up();

        DB::connection('cotizador')->table('familias')->insert(['id' => 1, 'nombre' => 'Autodescargable']);
        DB::connection('cotizador')->table('productos')->insert(['id' => 1, 'codigo' => 2400, 'nombre' => 'TA-35 "BUHO"', 'familia_id' => 1, 'ue_produccion' => 1.08]);
        DB::table('etapas_produccion')->insert([
            ['id' => 1, 'codigo' => 'CORTE', 'nombre' => 'Corte', 'alcance' => 'plan', 'orden' => 3, 'activo' => true],
            ['id' => 2, 'codigo' => 'PINTURA', 'nombre' => 'Pintura', 'alcance' => 'unidad', 'orden' => 11, 'activo' => true],
            ['id' => 3, 'codigo' => 'OK_CALIDAD', 'nombre' => 'OK Calidad', 'alcance' => 'unidad', 'orden' => 14, 'activo' => true],
            ['id' => 4, 'codigo' => 'ENTREGADO', 'nombre' => 'Entregado', 'alcance' => 'unidad', 'orden' => 15, 'activo' => true],
        ]);
        DB::table('planes_produccion')->insert(['id' => 1, 'numero' => 1013, 'estado' => 'abierto', 'fecha_planificada' => '2026-11-02', 'fecha_fin_planificada' => '2027-01-15']);
        DB::table('plan_productos')->insert(['id' => 1, 'plan_produccion_id' => 1, 'producto_id' => 1, 'cantidad' => 3]);
        DB::table('unidades_produccion')->insert([
            ['id' => 1, 'plan_producto_id' => 1, 'numero_unidad' => 1, 'chasis' => '20451', 'estado' => 'terminada', 'cliente_id' => null],
            ['id' => 2, 'plan_producto_id' => 1, 'numero_unidad' => 2, 'chasis' => '20476', 'estado' => 'en_produccion', 'cliente_id' => null],
            ['id' => 3, 'plan_producto_id' => 1, 'numero_unidad' => 3, 'chasis' => '18039', 'estado' => 'entregada', 'cliente_id' => null],
        ]);
        DB::table('avances_produccion')->insert([
            ['plan_produccion_id' => 1, 'unidad_produccion_id' => null, 'etapa_id' => 1, 'estado' => 'completada', 'fecha_inicio' => '2026-11-03 08:00:00', 'fecha_fin' => '2026-11-10 17:00:00', 'fecha_fin_planificada' => '2026-11-09 00:00:00'],
            ['plan_produccion_id' => 1, 'unidad_produccion_id' => 1, 'etapa_id' => 2, 'estado' => 'completada', 'fecha_inicio' => '2026-12-01 08:00:00', 'fecha_fin' => '2026-12-02 12:00:00', 'fecha_fin_planificada' => '2026-12-04 00:00:00'],
            ['plan_produccion_id' => 1, 'unidad_produccion_id' => 2, 'etapa_id' => 2, 'estado' => 'en_proceso', 'fecha_inicio' => '2026-12-29 08:00:00', 'fecha_fin' => null, 'fecha_fin_planificada' => '2027-01-05 00:00:00'],
            ['plan_produccion_id' => 1, 'unidad_produccion_id' => 3, 'etapa_id' => 4, 'estado' => 'completada', 'fecha_inicio' => '2026-12-20 10:00:00', 'fecha_fin' => '2026-12-20 10:00:00', 'fecha_fin_planificada' => null],
        ]);
        DB::table('clientes')->insert(['id' => 7, 'nombre' => 'EL NORTE CORDOBES S.R.L.']);
        DB::table('ventas')->insert([['id' => 50, 'cliente_id' => 7, 'fecha' => '2026-11-26', 'fecha_entrega_pactada' => '2026-12-10', 'estado' => 'confirmada'], ['id' => 51, 'cliente_id' => 7, 'fecha' => '2026-11-27', 'fecha_entrega_pactada' => null, 'estado' => 'anulada']]);
        DB::table('venta_detalles')->insert([['id' => 1, 'venta_id' => 50], ['id' => 2, 'venta_id' => 51]]);
        // 20451 vendida; 20476 solo en una venta anulada (no cuenta).
        DB::table('venta_asignacions')->insert([['unidad_produccion_id' => 1, 'venta_detalle_id' => 1, 'estado' => 'asignada'], ['unidad_produccion_id' => 2, 'venta_detalle_id' => 2, 'estado' => 'reservada']]);
    }

    private function filas(string $csv): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lineas = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), preg_split("/\r?\n/", trim(substr($csv, 3))));
        $cabecera = array_shift($lineas);

        return array_map(fn ($l) => array_combine($cabecera, $l), $lineas);
    }

    public function test_unidades_con_venta_fechas_planificadas_y_reales(): void
    {
        $r = $this->actingAs(User::findOrFail(14))->get(route('exportar.unidades'));
        $r->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $filas = $this->filas($r->getContent());
        $this->assertSame(['20451', '20476', '18039'], array_column($filas, 'Chasis'));
        [$vendida, $enProceso, $historial] = $filas;

        $this->assertSame(['1013', '2026-11-02', '2026-11', '2400', 'TA-35 "BUHO"', 'Autodescargable', '1,08'],
            [$vendida['Plan'], $vendida['Fecha plan'], $vendida['Mes plan'], $vendida['Código'], $vendida['Producto'], $vendida['Familia'], $vendida['UE']]);
        $this->assertSame(['Vendida', '50', '2026-11-26', '2026-12-10', 'EL NORTE CORDOBES S.R.L.'],
            [$vendida['Venta'], $vendida['Venta n°'], $vendida['Fecha venta'], $vendida['Entrega pactada'], $vendida['Cliente']]);
        // Etapa del plan: vale para todas las unidades. Etapa de la unidad: la propia, y la real solo si está completada.
        foreach ($filas as $f) $this->assertSame(['2026-11-09', '2026-11-10'], [$f['Corte (plan)'], $f['Corte (real)']]);
        $this->assertSame(['2026-12-04', '2026-12-02'], [$vendida['Pintura (plan)'], $vendida['Pintura (real)']]);
        $this->assertSame(['2027-01-05', ''], [$enProceso['Pintura (plan)'], $enProceso['Pintura (real)']]);
        $this->assertSame(['Sin venta', ''], [$enProceso['Venta'], $enProceso['Cliente']]);
        // Entregada del historial sin venta cargada: "Sin dato"; fecha de entrega desde la etapa Entregado.
        $this->assertSame(['Sin dato', '2026-12-20', ''], [$historial['Venta'], $historial['Fecha entregado'], $historial['Entrega estimada']]);
    }

    public function test_link_de_acceso_sin_login_y_revocado(): void
    {
        $this->get(route('exportar.unidades'))->assertStatus(401);
        $this->get(route('exportar.unidades', ['clave' => 'cualquiera']))->assertStatus(403);
        // Un usuario que no es administrador no puede bajarlo ni entrar a la página.
        $this->actingAs(User::findOrFail(15))->get(route('exportar.unidades'))->assertStatus(401);
        $this->get(route('exportaciones.index'))->assertStatus(403);

        $this->actingAs(User::findOrFail(14))->post(route('exportaciones.accesos.crear'), ['nombre' => 'Excel Productividad'])->assertRedirect(route('exportaciones.index'));
        $links = session('links_nuevos');
        $link = $links['Unidades'];
        $this->assertSame(['Unidades', 'Avances'], array_keys($links));
        $acceso = DB::table('exportacion_accesos')->first();
        $this->assertSame(64, strlen($acceso->token_hash));
        $this->assertStringNotContainsString($acceso->token_hash, $link); // se guarda solo el hash
        $this->get(route('exportaciones.index'))->assertOk()->assertSee('Excel Productividad');

        auth()->logout();
        $this->get($link)->assertOk();
        $this->get($links['Avances'])->assertOk(); // la misma clave sirve para las dos
        $this->assertSame(2, (int) DB::table('exportacion_accesos')->value('usos'));

        // Si quien lo generó deja de ser administrador, el link deja de servir.
        DB::connection('club_comofra')->table('sector_user')->where('user_id', 14)->update(['active' => 0]);
        $this->get($link)->assertStatus(403);
        DB::connection('club_comofra')->table('sector_user')->where('user_id', 14)->update(['active' => 1]);

        $this->actingAs(User::findOrFail(14))->delete(route('exportaciones.accesos.revocar', $acceso->id))->assertRedirect();
        $this->assertNotNull(DB::table('exportacion_accesos')->value('revocado_at'));
        auth()->logout();
        $this->get($link)->assertStatus(403);
    }

    public function test_avances_una_fila_por_chasis_y_etapa_con_atraso_en_dias_habiles(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-31 12:00:00');
        $filas = $this->filas($this->actingAs(User::findOrFail(14))->get(route('exportar.avances'))->assertOk()->getContent());
        $this->assertSame([['20451', 'Corte'], ['20451', 'Pintura'], ['20476', 'Corte'], ['20476', 'Pintura'], ['18039', 'Corte'], ['18039', 'Entregado']],
            array_map(fn ($f) => [$f['Chasis'], $f['Etapa']], $filas));
        $clave = fn ($chasis, $etapa) => collect($filas)->first(fn ($f) => $f['Chasis'] === $chasis && $f['Etapa'] === $etapa);

        // Corte (del plan): planificado lunes 09/11, terminó martes 10/11 → 1 día hábil de atraso; duró 5 hábiles (03/11 → 10/11).
        $corte = $clave('20451', 'Corte');
        $this->assertSame(['Plan', 'Completada', '2026-11-09', '2026-11-03', '2026-11-10', '2026-11', '5', '1', 'Terminada con atraso', 'Vendida', '1,08'],
            [$corte['Alcance'], $corte['Estado etapa'], $corte['Fin plan'], $corte['Inicio real'], $corte['Fin real'], $corte['Mes fin real'],
                $corte['Duración (días hábiles)'], $corte['Atraso (días hábiles)'], $corte['Situación'], $corte['Venta'], $corte['UE']]);
        // Pintura terminó el miércoles 02/12 y estaba planificada para el viernes 04/12 → 2 hábiles antes.
        $pintura = $clave('20451', 'Pintura');
        $this->assertSame(['Unidad', '-2', 'Terminada antes', '1'], [$pintura['Alcance'], $pintura['Atraso (días hábiles)'], $pintura['Situación'], $pintura['Duración (días hábiles)']]);
        $enProceso = $clave('20476', 'Pintura');
        $this->assertSame(['En proceso', '', '', 'En plazo'], [$enProceso['Estado etapa'], $enProceso['Fin real'], $enProceso['Atraso (días hábiles)'], $enProceso['Situación']]);
        $this->assertSame('Sin plan', $clave('18039', 'Entregado')['Situación']);

        // Sin terminar y con el plan vencido: atraso hasta hoy (05/01 → jueves 07/01 = 2 hábiles).
        \Carbon\Carbon::setTestNow('2027-01-07 12:00:00');
        $enProceso = collect($this->filas($this->get(route('exportar.avances'))->getContent()))->first(fn ($f) => $f['Chasis'] === '20476' && $f['Etapa'] === 'Pintura');
        $this->assertSame(['2', 'Vencida'], [$enProceso['Atraso (días hábiles)'], $enProceso['Situación']]);
        // Si la unidad se cancela, lo que quedó sin terminar no es atraso.
        DB::table('unidades_produccion')->where('id', 2)->update(['estado' => 'cancelada']);
        $enProceso = collect($this->filas($this->get(route('exportar.avances'))->getContent()))->first(fn ($f) => $f['Chasis'] === '20476' && $f['Etapa'] === 'Pintura');
        $this->assertSame(['', 'Anulada'], [$enProceso['Atraso (días hábiles)'], $enProceso['Situación']]);
        \Carbon\Carbon::setTestNow();
    }
}
