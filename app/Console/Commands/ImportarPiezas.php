<?php

namespace App\Console\Commands;

use App\Models\Pieza;
use App\Support\LectorXlsx;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportarPiezas extends Command
{
    protected $signature = 'piezas:importar {archivo : Ruta al .xlsx (Destinos_Estiquetas_IA.xlsx)} {--hoja=Destinos : Nombre de la hoja}';
    protected $description = 'Importa el catálogo de piezas y sus destinos desde el Excel (reemplaza los destinos; conserva imágenes y descriptores).';

    /** campo => encabezado del Excel. Se busca por nombre, no por letra. */
    public const COLUMNAS = [
        'cod' => 'Cod',
        'descripcion' => 'Desc',
        'cod_madre' => 'Cod-Madre',
        'desc_madre' => 'Desc-Madre',
        'espesor' => 'Esp',
        'destino' => 'Dest',
        'cod_conjunto' => 'Cod-Conj',
        'conjunto' => 'Conj',
        'nota_control' => 'Control (revisar)',
    ];
    private const OBLIGATORIAS = ['cod', 'descripcion'];
    private const LARGOS = ['cod_madre' => 30, 'desc_madre' => 255, 'descripcion' => 255, 'espesor' => 50, 'destino' => 100, 'cod_conjunto' => 30, 'conjunto' => 255, 'nota_control' => 500];

    public function handle(): int
    {
        $archivo = $this->argument('archivo');
        if (!is_file($archivo)) { $this->error("No existe el archivo: $archivo"); return self::FAILURE; }
        try {
            $lector = new LectorXlsx($archivo);
            $filas = $lector->filas($this->option('hoja'));
            if (!$filas->valid()) { $this->error('La hoja está vacía.'); return self::FAILURE; }
            $mapa = $this->mapear($filas->current());
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->table(['Campo', 'Encabezado', 'Columna'], collect(self::COLUMNAS)
            ->map(fn ($h, $campo) => [$campo, $h, $mapa[$campo] ?? '— no encontrada —'])->values()->all());
        if ($faltan = array_diff(self::OBLIGATORIAS, array_keys($mapa))) {
            $this->error('Faltan columnas obligatorias: '.implode(', ', array_map(fn ($c) => self::COLUMNAS[$c], $faltan)));
            return self::FAILURE;
        }
        if (!$this->confirm('¿Los encabezados son correctos? Se reemplazarán todos los destinos importados', true)) return self::FAILURE;

        $destinos = []; $sinCodigo = 0;
        for ($filas->next(); $filas->valid(); $filas->next()) {
            $f = $filas->current();
            $cod = Pieza::normalizarCodigo($f[$mapa['cod']] ?? null);
            if ($cod === null) {
                if (array_filter($f, fn ($v) => trim((string) $v) !== '')) $sinCodigo++;
                continue;
            }
            $d = ['cod' => $cod, 'fila_excel' => $filas->key()];
            foreach (self::LARGOS as $campo => $largo) {
                $v = isset($mapa[$campo]) ? trim(preg_replace('/\s+/u', ' ', (string) ($f[$mapa[$campo]] ?? ''))) : '';
                $d[$campo] = $v === '' ? null : mb_substr($v, 0, $largo);
            }
            $destinos[] = $d;
        }
        if (!$destinos) { $this->error('No se encontró ninguna fila con código.'); return self::FAILURE; }

        $codigos = array_values(array_unique(array_column($destinos, 'cod')));
        DB::transaction(function () use ($destinos, $codigos) {
            $ahora = now();
            foreach (array_chunk($codigos, 500) as $lote) {
                DB::table('piezas')->upsert(
                    array_map(fn ($c) => ['cod' => $c, 'activa' => true, 'created_at' => $ahora, 'updated_at' => $ahora], $lote),
                    ['cod'], ['activa', 'updated_at']);
            }
            $presentes = array_flip($codigos);
            $ausentes = DB::table('piezas')->pluck('cod')->reject(fn ($c) => isset($presentes[$c]))->values()->all();
            foreach (array_chunk($ausentes, 500) as $lote) {
                DB::table('piezas')->whereIn('cod', $lote)->update(['activa' => false, 'updated_at' => $ahora]);
            }
            $ids = DB::table('piezas')->pluck('id', 'cod');
            DB::table('pieza_destinos')->delete();
            foreach (array_chunk($destinos, 500) as $lote) {
                DB::table('pieza_destinos')->insert(array_map(function ($d) use ($ids, $ahora) {
                    $d['pieza_id'] = $ids[$d['cod']];
                    unset($d['cod']);
                    return $d + ['created_at' => $ahora, 'updated_at' => $ahora];
                }, $lote));
            }
        });

        $this->info(sprintf('Importadas %d piezas y %d filas de destino.', count($codigos), count($destinos)));
        $this->line(sprintf('Sin Desc-Madre: %d · Sin conjunto: %d · Con nota de Control: %d · Filas sin código salteadas: %d · Piezas que ya no están en el Excel (inactivas): %d',
            count(array_filter($destinos, fn ($d) => $d['desc_madre'] === null)),
            count(array_filter($destinos, fn ($d) => $d['conjunto'] === null)),
            count(array_filter($destinos, fn ($d) => $d['nota_control'] !== null)),
            $sinCodigo,
            DB::table('piezas')->where('activa', false)->count()));
        return self::SUCCESS;
    }

    /** @return array<string,string> campo => letra de columna */
    private function mapear(array $encabezado): array
    {
        $norm = fn ($s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
        $porNombre = [];
        foreach ($encabezado as $letra => $texto) $porNombre[$norm($texto)] ??= $letra;
        $mapa = [];
        foreach (self::COLUMNAS as $campo => $h) {
            if (isset($porNombre[$norm($h)])) $mapa[$campo] = $porNombre[$norm($h)];
        }
        return $mapa;
    }
}
