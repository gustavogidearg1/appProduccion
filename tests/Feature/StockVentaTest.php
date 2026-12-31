<?php

namespace Tests\Feature;

use App\Http\Controllers\VentaController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class StockVentaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => $sqlite, 'database.connections.cotizador' => $sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('planes_produccion', function ($t) { $t->id(); $t->integer('numero'); $t->string('estado'); $t->date('fecha_planificada')->nullable(); $t->date('fecha_fin_planificada')->nullable(); });
        Schema::create('plan_productos', function ($t) { $t->id(); $t->integer('plan_produccion_id'); $t->integer('producto_id'); $t->decimal('cantidad', 10, 2); });
        Schema::create('unidades_produccion', function ($t) { $t->id(); $t->integer('plan_producto_id'); $t->integer('cliente_id')->nullable(); $t->string('chasis')->nullable(); $t->string('estado'); });
        Schema::create('etapas_produccion', function ($t) { $t->id(); $t->string('codigo'); $t->string('nombre'); $t->string('alcance'); $t->integer('orden'); $t->boolean('activo'); });
        Schema::create('avances_produccion', function ($t) { $t->id(); $t->integer('plan_produccion_id')->nullable(); $t->integer('unidad_produccion_id')->nullable(); $t->integer('etapa_id'); $t->string('estado'); $t->date('fecha_inicio')->nullable(); $t->date('fecha_fin')->nullable(); $t->date('fecha_inicio_planificada')->nullable(); $t->date('fecha_fin_planificada')->nullable(); });
        Schema::create('ventas', function ($t) { $t->id(); $t->string('estado'); });
        Schema::create('venta_detalles', function ($t) { $t->id(); $t->integer('venta_id'); $t->integer('producto_id')->nullable(); });
        Schema::create('venta_asignacions', function ($t) { $t->id(); $t->integer('unidad_produccion_id'); $t->integer('venta_detalle_id'); $t->string('estado'); });
        Schema::create('producto_plazos_entrega', function ($t) { $t->id(); $t->integer('producto_id'); $t->integer('etapa_id'); $t->boolean('activo'); $t->integer('dias_habiles')->default(0); $t->boolean('desde_hoy')->default(false); });
        Schema::create('calendario_no_laboral', function ($t) { $t->id(); $t->boolean('activo'); $t->date('desde')->nullable(); $t->date('hasta')->nullable(); $t->string('motivo')->nullable(); });
        Schema::create('demoras_produccion', function ($t) { $t->id(); $t->integer('plan_produccion_id')->nullable(); $t->integer('unidad_produccion_id')->nullable(); $t->integer('dias_habiles')->default(0); $t->string('motivo')->nullable(); $t->dateTime('resuelta_at')->nullable(); });
        Schema::connection('cotizador')->create('familias', function ($t) { $t->id(); $t->string('nombre'); });
        Schema::connection('cotizador')->create('productos', function ($t) { $t->id(); $t->integer('codigo'); $t->string('nombre'); $t->integer('familia_id')->nullable(); $t->integer('tipo_id')->nullable(); $t->boolean('activo')->default(true); });
        (require base_path('database/migrations/2026_11_26_120000_add_terceros_to_avances_plan.php'))->up();
        DB::connection('cotizador')->table('familias')->insert([['id' => 1, 'nombre' => 'Autodescargable'], ['id' => 2, 'nombre' => 'Acoplado Chicos']]);
        DB::connection('cotizador')->table('productos')->insert([['id' => 1, 'codigo' => 2300, 'nombre' => 'TA-35', 'familia_id' => 1], ['id' => 2, 'codigo' => 15512, 'nombre' => 'Embolsadora', 'familia_id' => 2]]);
        DB::table('etapas_produccion')->insert([
            ['id' => 1, 'codigo' => 'PLANIFICADO', 'nombre' => 'Planificado', 'alcance' => 'plan', 'orden' => 1, 'activo' => true],
            ['id' => 2, 'codigo' => 'OK_CALIDAD', 'nombre' => 'OK Calidad', 'alcance' => 'unidad', 'orden' => 14, 'activo' => true],
            ['id' => 3, 'codigo' => 'ENTREGADO', 'nombre' => 'Entregado', 'alcance' => 'unidad', 'orden' => 15, 'activo' => true],
        ]);
        DB::table('ventas')->insert([['id' => 1, 'estado' => 'confirmada'], ['id' => 2, 'estado' => 'anulada']]);
        DB::table('venta_detalles')->insert([['id' => 1, 'venta_id' => 1], ['id' => 2, 'venta_id' => 2]]);
        $this->actingAs((new User)->forceFill(['id' => 14, 'name' => 'Prueba']));
    }

    private function unidad(int $linea, string $chasis, array $extra = []): int
    {
        return DB::table('unidades_produccion')->insertGetId($extra + ['plan_producto_id' => $linea, 'chasis' => $chasis, 'estado' => 'en_produccion']);
    }

    private function stock(array $q = []): array
    {
        return app(VentaController::class)->stock(Request::create('/ventas/stock', 'GET', $q))->getData();
    }

    public function test_solo_cuenta_unidades_sin_venta_ni_cliente_y_las_ubica_por_entrega_estimada(): void
    {
        DB::table('planes_produccion')->insert([['id' => 1, 'numero' => 1013, 'estado' => 'abierto'], ['id' => 2, 'numero' => 1020, 'estado' => 'cancelado']]);
        DB::table('plan_productos')->insert([['id' => 1, 'plan_produccion_id' => 1, 'producto_id' => 1, 'cantidad' => 6], ['id' => 2, 'plan_produccion_id' => 1, 'producto_id' => 2, 'cantidad' => 1], ['id' => 3, 'plan_produccion_id' => 2, 'producto_id' => 1, 'cantidad' => 1]]);
        $libre = $this->unidad(1, '20476');
        $ok = $this->unidad(1, '20451');
        DB::table('avances_produccion')->insert(['unidad_produccion_id' => $ok, 'etapa_id' => 2, 'estado' => 'completada', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-02']);
        $reservada = $this->unidad(1, '20500');
        DB::table('venta_asignacions')->insert(['unidad_produccion_id' => $reservada, 'venta_detalle_id' => 1, 'estado' => 'reservada']);
        $deVentaAnulada = $this->unidad(1, '20501');
        DB::table('venta_asignacions')->insert(['unidad_produccion_id' => $deVentaAnulada, 'venta_detalle_id' => 2, 'estado' => 'reservada']);
        $this->unidad(1, '20502', ['cliente_id' => 9]);
        $this->unidad(1, '20503', ['estado' => 'entregada']);
        $this->unidad(3, '20504');
        $sinPlazo = $this->unidad(2, '20600');

        $r = $this->stock();
        // Libre, OK Calidad, venta anulada (vuelve al stock) y la Embolsadora. Fuera: reservada, con cliente, entregada y plan anulado.
        $this->assertSame(4, $r['total']);
        $this->assertSame(1, $r['totales']['ya']);
        $this->assertSame(3, $r['totales']['sin']); // ninguno tiene plazo configurado en el test
        $auto = collect($r['familias'])->firstWhere('nombre', 'Autodescargable');
        $this->assertSame(['20451'], $auto['chasis']['ya']);
        $this->assertEqualsCanonicalizing(['20476', '20501'], $auto['chasis']['sin']);
        $this->assertSame(['Acoplado Chicos', 'Autodescargable'], array_column(array_values($r['familias']), 'nombre'));

        // Filtros: familia y número de plan.
        $this->assertSame(1, $this->stock(['familia_id' => 2])['total']);
        $this->assertSame(0, $this->stock(['plan' => 1020])['total']);
    }

    public function test_con_plazo_ubica_la_unidad_en_su_semana_y_lo_posterior_va_a_mas_adelante(): void
    {
        DB::table('planes_produccion')->insert(['id' => 1, 'numero' => 1013, 'estado' => 'abierto', 'fecha_planificada' => '2026-01-05']);
        DB::table('plan_productos')->insert(['id' => 1, 'plan_produccion_id' => 1, 'producto_id' => 1, 'cantidad' => 1]);
        $u = $this->unidad(1, '20476');
        DB::table('avances_produccion')->insert(['plan_produccion_id' => 1, 'etapa_id' => 1, 'estado' => 'completada', 'fecha_inicio' => '2026-01-05', 'fecha_fin' => '2026-01-05']);
        DB::table('producto_plazos_entrega')->insert(['producto_id' => 1, 'etapa_id' => 1, 'activo' => true, 'dias_habiles' => 3]);
        $eta = (new \App\Services\EstimadorEntrega)->calcular(\App\Models\UnidadProduccion::find($u));
        $fecha = \Carbon\CarbonImmutable::parse($eta['fecha']);
        $r = $this->stock(['desde' => $fecha->toDateString(), 'hasta' => $fecha->toDateString()]);
        $this->assertSame(1, $r['totales'][$fecha->format('Y-m').'-'.\App\Services\PlanificacionSemanal::semana($fecha)] ?? 0);
        // Período de tres meses: solo queda la semana que tiene la unidad; las semanas y meses vacíos no se muestran.
        $r = $this->stock(['desde' => $fecha->subMonth()->toDateString(), 'hasta' => $fecha->addMonths(2)->toDateString()]);
        $this->assertSame([[$fecha->format('Y-m').'-'.\App\Services\PlanificacionSemanal::semana($fecha)]], array_column($r['meses'], 'keys'));
        $r = $this->stock(['desde' => $fecha->subDays(10)->toDateString(), 'hasta' => $fecha->subDay()->toDateString()]);
        $this->assertSame(1, $r['totales']['despues'] ?? 0);
    }
}
