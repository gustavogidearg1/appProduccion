<?php

namespace App\Http\Controllers;

use App\Models\Pieza;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PiezaIdentificacionController extends Controller
{
    private function empresa(Request $q): int
    {
        abort_unless($q->user()->activo && $q->user()->company_id, 403);
        return (int) $q->user()->company_id;
    }

    public function index(Request $q)
    {
        $this->empresa($q);
        $catalogo = DB::table('piezas')->where('activa', true)
            ->selectRaw('count(*) as total, sum(case when imagen_ruta is not null then 1 else 0 end) as con_imagen')->first();
        return view('piezas.identificar', ['catalogo' => $catalogo]);
    }

    public function referencia(Request $q, string $cod)
    {
        $this->empresa($q);
        $pieza = Pieza::where('cod', Pieza::normalizarCodigo($cod))->first();
        abort_unless($pieza && $pieza->imagen_ruta && Storage::disk('local')->exists($pieza->imagen_ruta), 404);
        return Storage::disk('local')->response($pieza->imagen_ruta, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
