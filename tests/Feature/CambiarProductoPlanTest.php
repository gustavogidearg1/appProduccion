<?php

namespace Tests\Feature;

use App\Http\Controllers\PlanProduccionController;
use App\Models\{PlanProduccion, PlanProducto, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CambiarProductoPlanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $sqlite = ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => $sqlite, 'database.connections.cotizador' => $sqlite]);
        DB::purge('sqlite'); DB::purge('cotizador');
        Schema::create('planes_produccion', function ($t) { $t->id(); $t->integer('numero'); $t->string('estado'); $t->date('fecha_planificada')->nullable(); $t->date('fecha_fin_planificada')->nullable(); $t->timestamps(); });
        Schema::create('plan_productos', function ($t) { $t->id(); $t->integer('plan_produccion_id'); $t->integer('producto_id'); $t->decimal('cantidad', 10, 2); $t->text('observaciones')->nullable(); $t->timestamps(); });
        Schema::create('unidades_produccion', function ($t) { $t->id(); $t->integer('plan_producto_id'); $t->string('chasis')->nullable(); $t->string('estado'); });
        Schema::connection('cotizador')->create('productos', function ($t) { $t->id(); $t->integer('codigo'); $t->string('nombre'); $t->boolean('activo')->default(true); });
        (require base_path('database/migrations/2026_12_31_120000_create_plan_producto_cambios.php'))->up();
        DB::connection('cotizador')->table('productos')->insert([
            ['id' => 1, 'codigo' => 2300, 'nombre' => 'TA-35', 'activo' => 1],
            ['id' => 2, 'codigo' => 2400, 'nombre' => 'TA-30', 'activo' => 1],
            ['id' => 3, 'codigo' => 2500, 'nombre' => 'TA-40', 'activo' => 1],
            ['id' => 4, 'codigo' => 2600, 'nombre' => 'Viejo', 'activo' => 0],
        ]);
        $this->actingAs((new User)->forceFill(['id' => 14, 'name' => 'Gustavo Godoy']));
    }

    private function plan(string $estado = 'abierto'): array
    {
        $plan = PlanProduccion::query()->forceCreate(['numero' => 1016, 'estado' => $estado]);
        $a = PlanProducto::create(['plan_produccion_id' => $plan->id, 'producto_id' => 1, 'cantidad' => 5, 'observaciones' => 'obs']);
        PlanProducto::create(['plan_produccion_id' => $plan->id, 'producto_id' => 2, 'cantidad' => 5]);
        return [$plan, $a];
    }

    private function cambiar(PlanProduccion $plan, PlanProducto $linea, array $datos): void
    {
        app(PlanProduccionController::class)->cambiarProducto(Request::create('/', 'PUT', $datos)->setUserResolver(fn () => auth()->user()), $plan, $linea);
    }

    private function error(callable $f): string
    {
        try { $f(); } catch (ValidationException $e) { return collect($e->errors())->flatten()->first(); }
        $this->fail('Se esperaba un error de validación.');
    }

    public function test_cambia_el_producto_y_deja_registro(): void
    {
        [$plan, $linea] = $this->plan();
        $this->cambiar($plan, $linea, ['producto_nuevo_id' => 3, 'motivo' => 'El cliente pidió TA-40']);
        $linea->refresh();
        $this->assertSame(3, $linea->producto_id);
        $this->assertSame('5.00', $linea->cantidad);
        $this->assertSame('obs', $linea->observaciones);
        $c = DB::table('plan_producto_cambios')->first();
        $this->assertSame('2300 · TA-35', $c->producto_anterior_nombre);
        $this->assertSame('2500 · TA-40', $c->producto_nuevo_nombre);
        $this->assertSame('Gustavo Godoy', $c->usuario_nombre);
        $this->assertSame('El cliente pidió TA-40', $c->motivo);
    }

    public function test_no_cambia_con_unidades_plan_anulado_producto_repetido_o_inactivo(): void
    {
        [$plan, $linea] = $this->plan();
        $this->assertStringContainsString('ya está en este plan', $this->error(fn () => $this->cambiar($plan, $linea, ['producto_nuevo_id' => 2, 'motivo' => 'motivo válido'])));
        $this->assertStringContainsString('inactivo', $this->error(fn () => $this->cambiar($plan, $linea, ['producto_nuevo_id' => 4, 'motivo' => 'motivo válido'])));
        $this->assertStringContainsString('motivo', $this->error(fn () => $this->cambiar($plan, $linea, ['producto_nuevo_id' => 3, 'motivo' => ''])));
        DB::table('unidades_produccion')->insert(['plan_producto_id' => $linea->id, 'chasis' => '20499', 'estado' => 'pendiente']);
        $this->assertStringContainsString('unidades generadas', $this->error(fn () => $this->cambiar($plan, $linea, ['producto_nuevo_id' => 3, 'motivo' => 'motivo válido'])));
        [$anulado, $otra] = $this->plan('cancelado');
        $this->assertStringContainsString('anulado', $this->error(fn () => $this->cambiar($anulado, $otra, ['producto_nuevo_id' => 3, 'motivo' => 'motivo válido'])));
        $this->assertSame(0, DB::table('plan_producto_cambios')->count());
        $this->assertSame(1, $linea->refresh()->producto_id);
    }
}
