<?php

namespace App\Console\Commands;

use App\Models\Pieza;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SincronizarImagenesPiezas extends Command
{
    protected $signature = 'piezas:sincronizar-imagenes {carpeta : Carpeta con un JPG por pieza (nombre = código)}';
    protected $description = 'Copia las imágenes de referencia de las piezas a storage y las vincula al catálogo. Si una imagen cambia, borra su descriptor para que se vuelva a describir.';

    public const DIRECTORIO = 'piezas/referencia';

    public function handle(): int
    {
        $carpeta = rtrim($this->argument('carpeta'), '\\/');
        if (!is_dir($carpeta)) { $this->error("No existe la carpeta: $carpeta"); return self::FAILURE; }
        if (!DB::table('piezas')->exists()) { $this->error('El catálogo está vacío: corré primero piezas:importar.'); return self::FAILURE; }

        $disco = Storage::disk('local');
        $piezas = Pieza::query()->get(['id', 'cod', 'imagen_ruta', 'imagen_hash'])->keyBy('cod');
        $porCodigo = []; $ignoradas = []; $sinPieza = []; $invalidas = [];

        foreach (scandir($carpeta) as $nombre) {
            $ruta = $carpeta.DIRECTORY_SEPARATOR.$nombre;
            if (!is_file($ruta)) continue;
            $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            $base = pathinfo($nombre, PATHINFO_FILENAME);
            if (!in_array($ext, ['jpg', 'jpeg'], true) || !preg_match('/^\d+$/', $base)) {
                if (!in_array($ext, ['xlsx', 'xls', 'ini', 'db'], true)) $ignoradas[] = $nombre;
                continue;
            }
            $info = @getimagesize($ruta);
            if (!$info || $info[2] !== IMAGETYPE_JPEG) { $invalidas[] = $nombre; continue; }
            $cod = Pieza::normalizarCodigo($base);
            if (!$piezas->has($cod)) { $sinPieza[] = $nombre; continue; }
            if (isset($porCodigo[$cod])) $this->warn("$nombre y {$porCodigo[$cod]} son la misma pieza ($cod): se usa $nombre.");
            $porCodigo[$cod] = $nombre;
        }

        $nuevas = 0; $cambiadas = 0; $iguales = 0;
        foreach ($porCodigo as $cod => $nombre) {
            $origen = $carpeta.DIRECTORY_SEPARATOR.$nombre;
            $hash = hash_file('sha256', $origen);
            $destino = self::DIRECTORIO."/$cod.jpg";
            $pieza = $piezas[$cod];
            if ($pieza->imagen_hash === $hash && $pieza->imagen_ruta === $destino && $disco->exists($destino)) { $iguales++; continue; }
            $disco->put($destino, file_get_contents($origen));
            $cambio = ['imagen_ruta' => $destino, 'imagen_hash' => $hash, 'updated_at' => now()];
            if ($pieza->imagen_hash !== null && $pieza->imagen_hash !== $hash) {
                $cambio += ['descriptor_json' => null, 'descriptor_texto' => null];
                $cambiadas++;
            } elseif ($pieza->imagen_hash === null) {
                $nuevas++;
            } else {
                $iguales++;
            }
            DB::table('piezas')->where('id', $pieza->id)->update($cambio);
        }

        $this->info(sprintf('Imágenes: %d nuevas, %d cambiadas (descriptor borrado), %d sin cambios.', $nuevas, $cambiadas, $iguales));
        if ($sinPieza) $this->warn(count($sinPieza).' imágenes sin pieza en el catálogo (no se copiaron): '.implode(', ', $sinPieza));
        if ($invalidas) $this->warn('No son JPEG válidos: '.implode(', ', $invalidas));
        if ($ignoradas) $this->line('Ignorados (nombre o formato no esperado): '.implode(', ', $ignoradas));
        $this->line(sprintf('Piezas activas con imagen: %d de %d.',
            DB::table('piezas')->where('activa', true)->whereNotNull('imagen_ruta')->count(),
            DB::table('piezas')->where('activa', true)->count()));
        return self::SUCCESS;
    }
}
