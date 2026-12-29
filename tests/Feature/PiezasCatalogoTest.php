<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Tests\TestCase;
use ZipArchive;

class PiezasCatalogoTest extends TestCase
{
    // JPEG 1x1 válido.
    private const JPG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQH/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q==';
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true], 'database.connections.club_comofra' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'session.driver' => 'array']);
        DB::purge('sqlite'); DB::purge('club_comofra');
        (require database_path('migrations/2026_12_02_100000_create_piezas.php'))->up();
        Schema::connection('club_comofra')->create('users', function ($t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->boolean('activo'); $t->unsignedBigInteger('company_id')->nullable(); });
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'piezas_test_'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') as $f) unlink($f);
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function usuario(bool $activo = true): void
    {
        $u = new User; $u->forceFill(['id' => 1, 'name' => 'Prueba', 'activo' => $activo, 'company_id' => 1]);
        $this->actingAs($this->conSectores($u));
    }

    /** Arma un .xlsx con la hoja "Destinos" (strings compartidos + uno inline + uno numérico). */
    private function excel(array $filas): string
    {
        $ss = []; $idx = function ($s) use (&$ss) { return $ss[$s] ??= count($ss); };
        $xmlFilas = '';
        foreach ($filas as $i => $fila) {
            $n = $i + 1; $celdas = '';
            foreach ($fila as $col => $v) {
                if ($v === null) continue;
                $ref = $col.$n;
                if (is_int($v)) $celdas .= "<c r=\"$ref\"><v>$v</v></c>";
                elseif (str_starts_with($v, 'inline:')) $celdas .= "<c r=\"$ref\" t=\"inlineStr\"><is><t>".htmlspecialchars(substr($v, 7)).'</t></is></c>';
                else $celdas .= "<c r=\"$ref\" t=\"s\"><v>".$idx($v).'</v></c>';
            }
            $xmlFilas .= "<row r=\"$n\">$celdas</row>";
        }
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $sst = '<sst '.$ns.'>'.implode('', array_map(fn ($s) => '<si><r><t>'.htmlspecialchars($s).'</t></r></si>', array_keys($ss))).'</sst>';
        $ruta = $this->dir.'/catalogo.xlsx';
        $z = new ZipArchive; $z->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', "<workbook $ns><sheets><sheet name=\"Leeme\" sheetId=\"1\" r:id=\"rId1\"/><sheet name=\"Destinos\" sheetId=\"2\" r:id=\"rId2\"/></sheets></workbook>");
        $z->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="worksheets/sheet2.xml"/></Relationships>');
        $z->addFromString('xl/worksheets/sheet1.xml', "<worksheet $ns><sheetData/></worksheet>");
        $z->addFromString('xl/worksheets/sheet2.xml', "<worksheet $ns><sheetData>$xmlFilas</sheetData></worksheet>");
        $z->addFromString('xl/sharedStrings.xml', $sst);
        $z->close();
        return $ruta;
    }

    public function test_importa_por_encabezado_normaliza_codigos_y_sincroniza_imagenes(): void
    {
        // Columnas desordenadas a propósito: se leen por nombre, no por letra.
        $enc = ['A' => 'Cod-Madre', 'B' => 'Desc-Madre', 'C' => 'Cod', 'D' => 'Desc', 'E' => 'Esp', 'F' => 'Conj', 'G' => 'Dest', 'H' => 'Cod-Conj', 'I' => 'Control (revisar)'];
        $archivo = $this->excel([
            $enc,
            ['A' => 1600, 'B' => 'TA Innova', 'C' => 'Cod 00909010', 'D' => 'TAPA FRENTE SOPORTE RODAMIENTO', 'E' => '3/16 "', 'F' => 'CONJ TUBO DESC INFERIOR INNOVA', 'G' => 'A3', 'H' => 1309001],
            ['A' => 2400, 'B' => 'TA Innova', 'C' => 909010, 'D' => 'TAPA FRENTE SOPORTE RODAMIENTO', 'I' => 'inline:Pieza no figura en la estructura'],
            ['A' => 1600, 'C' => 1013004, 'D' => 'Soporte Escalera'],
            ['D' => 'fila sin código'],
        ]);

        $this->artisan('piezas:importar', ['archivo' => $archivo])->expectsConfirmation('¿Los encabezados son correctos? Se reemplazarán todos los destinos importados', 'yes')->assertSuccessful();

        $this->assertSame(['1013004', '909010'], DB::table('piezas')->orderBy('cod')->pluck('cod')->all());
        $filas = DB::table('pieza_destinos')->join('piezas', 'piezas.id', '=', 'pieza_id')->where('cod', '909010')->orderBy('fila_excel')->get();
        $this->assertCount(2, $filas);
        $this->assertSame(['1600', 'TA Innova', 'CONJ TUBO DESC INFERIOR INNOVA', 'A3', '1309001', '3/16 "', 2], [$filas[0]->cod_madre, $filas[0]->desc_madre, $filas[0]->conjunto, $filas[0]->destino, $filas[0]->cod_conjunto, $filas[0]->espesor, $filas[0]->fila_excel]);
        $this->assertNull($filas[1]->conjunto);
        $this->assertSame('Pieza no figura en la estructura', $filas[1]->nota_control);

        // Imágenes: con ceros adelante, sin pieza, y archivos que no corresponden.
        file_put_contents($this->dir.'/0909010.jpg', base64_decode(self::JPG));
        file_put_contents($this->dir.'/555.jpg', base64_decode(self::JPG));
        file_put_contents($this->dir.'/900012_p2.jpg', base64_decode(self::JPG));
        file_put_contents($this->dir.'/1013004.jpg', 'no es una imagen');
        $this->artisan('piezas:sincronizar-imagenes', ['carpeta' => $this->dir])->assertSuccessful();
        Storage::disk('local')->assertExists('piezas/referencia/909010.jpg');
        Storage::disk('local')->assertMissing('piezas/referencia/555.jpg');
        $this->assertSame(1, DB::table('piezas')->whereNotNull('imagen_ruta')->count());

        // Si la imagen cambia, se borra el descriptor; reimportar conserva imagen y desactiva lo que falta.
        DB::table('piezas')->where('cod', '909010')->update(['descriptor_texto' => 'viejo']);
        file_put_contents($this->dir.'/0909010.jpg', base64_decode(self::JPG).' ');
        $this->artisan('piezas:sincronizar-imagenes', ['carpeta' => $this->dir])->assertSuccessful();
        $this->assertNull(DB::table('piezas')->where('cod', '909010')->value('descriptor_texto'));

        $this->artisan('piezas:importar', ['archivo' => $this->excel([$enc, ['C' => 909010, 'D' => 'TAPA']])])->expectsConfirmation('¿Los encabezados son correctos? Se reemplazarán todos los destinos importados', 'yes')->assertSuccessful();
        $this->assertSame(1, DB::table('pieza_destinos')->count());
        $this->assertNotNull(DB::table('piezas')->where('cod', '909010')->value('imagen_ruta'));
        $this->assertFalse((bool) DB::table('piezas')->where('cod', '1013004')->value('activa'));
    }

    public function test_importar_falla_si_faltan_columnas_obligatorias(): void
    {
        $archivo = $this->excel([['A' => 'Codigo', 'B' => 'Desc'], ['A' => 1, 'B' => 'x']]);
        $this->artisan('piezas:importar', ['archivo' => $archivo])->assertFailed();
        $this->assertSame(0, DB::table('piezas')->count());
    }

    public function test_pantalla_y_referencia(): void
    {
        $this->get('/piezas/identificar')->assertRedirect();
        $this->usuario();
        DB::table('piezas')->insert(['cod' => '909010', 'activa' => true, 'imagen_ruta' => 'piezas/referencia/909010.jpg']);
        DB::table('piezas')->insert(['cod' => '1013004', 'activa' => true]);
        Storage::disk('local')->put('piezas/referencia/909010.jpg', base64_decode(self::JPG));

        $this->get('/piezas/identificar')->assertOk()->assertSee('Identificar pieza')->assertSee('2 piezas activas')->assertSee('1 con imagen')
            ->assertSee('capture="environment"', false)->assertSee('Sacar foto de la pieza');
        $this->get('/piezas/referencia/909010')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/piezas/referencia/0909010')->assertOk();
        $this->get('/piezas/referencia/1013004')->assertNotFound();
        $this->get('/piezas/referencia/999')->assertNotFound();
    }

    public function test_usuario_inactivo_no_accede(): void
    {
        $this->usuario(false);
        $this->get('/piezas/identificar')->assertForbidden();
    }
}
