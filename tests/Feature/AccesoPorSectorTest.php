<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class AccesoPorSectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.connections.club_comofra' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'session.driver' => 'array']);
        DB::purge('sqlite'); DB::purge('club_comofra');
        $s = Schema::connection('club_comofra');
        $s->create('users', function ($t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->boolean('activo'); $t->unsignedBigInteger('company_id'); $t->timestamps(); });
        $s->create('sectors', function ($t) { $t->id(); $t->unsignedBigInteger('company_id'); $t->string('name'); $t->string('code')->nullable(); $t->boolean('calidad')->default(false); $t->boolean('active'); $t->timestamps(); });
        $s->create('sector_user', function ($t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('sector_id'); $t->boolean('principal')->default(false); $t->boolean('active'); $t->timestamps(); });
        $c = DB::connection('club_comofra');
        $c->table('sectors')->insert([
            ['id' => 1, 'company_id' => 2, 'name' => 'Administrador', 'code' => 'Adm', 'active' => 1],
            ['id' => 2, 'company_id' => 2, 'name' => 'Calidad', 'code' => 'Cal', 'active' => 1],
            ['id' => 3, 'company_id' => 2, 'name' => 'Produccion', 'code' => 'Prod', 'active' => 1],
            ['id' => 4, 'company_id' => 2, 'name' => 'Linea', 'code' => null, 'active' => 0],
            ['id' => 7, 'company_id' => 2, 'name' => 'Mantenimiento', 'code' => 'Mant', 'active' => 1],
            ['id' => 8, 'company_id' => 2, 'name' => 'Ventas', 'code' => 'Ven', 'active' => 1],
            ['id' => 9, 'company_id' => 5, 'name' => 'Administrador', 'code' => 'Adm', 'active' => 1],
        ]);
    }

    private function usuario(int $id, array $sectores, array $inactivos = []): User
    {
        DB::connection('club_comofra')->table('users')->insert(['id' => $id, 'name' => "U$id", 'activo' => 1, 'company_id' => 2]);
        foreach ($sectores as $s) DB::connection('club_comofra')->table('sector_user')->insert(['user_id' => $id, 'sector_id' => $s, 'active' => 1]);
        foreach ($inactivos as $s) DB::connection('club_comofra')->table('sector_user')->insert(['user_id' => $id, 'sector_id' => $s, 'active' => 0]);
        return User::findOrFail($id);
    }

    public function test_areas_segun_sector(): void
    {
        $this->assertSame(['operacion'], $this->usuario(1, [])->areas());
        $this->assertSame(['operacion', 'calidad'], $this->usuario(2, [2])->areas());
        $this->assertEqualsCanonicalizing(['operacion', 'calidad', 'mantenimiento'], $this->usuario(3, [2, 7])->areas());
        $this->assertSame(['operacion', 'administrador', 'produccion', 'calidad', 'mantenimiento', 'ventas'], $this->usuario(4, [1])->areas());
        // Sector inactivo, asignación inactiva o sector de otra empresa: no cuentan.
        $this->assertSame(['operacion'], $this->usuario(5, [4, 9], [1])->areas());
        $this->assertTrue($this->usuario(6, [8])->puedeVerArea('produccion|ventas'));
        $this->assertFalse(User::find(6)->puedeVerArea('produccion|calidad'));
    }

    public function test_el_sector_administrador_administra_aunque_solo_tenga_rol_empleado(): void
    {
        // Caso real: sector Administrador activo y sin roles de administrador en Club Comofra.
        $this->assertTrue($this->usuario(20, [1, 2])->setRelation('roles', collect())->administraAvancesGlobales());
        $this->assertFalse($this->usuario(21, [2, 3, 7, 8])->setRelation('roles', collect())->administraAvancesGlobales());
        // Administrador de otra empresa o con la asignación inactiva: no administra.
        $this->assertFalse($this->usuario(22, [9], [1])->setRelation('roles', collect())->administraAvancesGlobales());
    }

    public function test_rutas_menu_e_inicio_segun_sector(): void
    {
        $operario = $this->usuario(10, []);
        $this->actingAs($operario);
        $this->get(route('dashboard'))->assertRedirect(route('hallazgos.index'));
        foreach (['mantenimiento.index', 'mantenimiento.mis-tareas', 'calidad.index', 'ventas.index', 'productos.index', 'planes.index', 'produccion.movil'] as $r) {
            $this->get(route($r))->assertForbidden();
        }
        // Lo de Operación queda para todos (la ruta no pide área).
        $this->assertTrue($operario->puedeVerRuta('mantenimiento.ordenes.nueva'));
        $this->assertTrue($operario->puedeVerRuta('mantenimiento.controles'));
        $this->assertTrue($operario->puedeVerRuta('hallazgos.create'));
        $this->assertFalse($operario->puedeVerRuta('mantenimiento.ordenes'));
        // La página de "sin acceso" muestra el menú con solo Operación.
        $this->get(route('ventas.index'))->assertForbidden()->assertSee('Sin acceso')->assertSee('Control de equipos')
            ->assertSee('Mis hallazgos de calidad')->assertDontSee('Hallazgos de calidad')->assertDontSee('Panel de mantenimiento')->assertDontSee('Planes de producción')
            ->assertDontSee('>ABM<', false)->assertSee('ninguno asignado');

        $mant = $this->usuario(11, [7]);
        $this->actingAs($mant);
        $this->get(route('dashboard'))->assertRedirect(route('mantenimiento.mis-tareas'));
        $this->get(route('ventas.index'))->assertForbidden()->assertSee('Panel de mantenimiento')->assertDontSee('Controles de calidad')
            ->assertSee('Tus sectores: Mantenimiento');

        $calidad = $this->usuario(12, [2]);
        $this->actingAs($calidad);
        $this->get(route('dashboard'))->assertRedirect(route('calidad.index'));
        $this->assertTrue($calidad->puedeVerRuta('planes.productos.unidades.calidad'));
        $this->assertFalse($calidad->puedeVerRuta('planes.index'));

        $admin = $this->usuario(13, [1]);
        foreach (['productos.index', 'mantenimiento.config', 'ventas.index', 'planes.index', 'calidad.secciones'] as $r) {
            $this->assertTrue($admin->puedeVerRuta($r), $r);
        }
        $this->assertSame('dashboard', $admin->rutaInicio());
    }
}
