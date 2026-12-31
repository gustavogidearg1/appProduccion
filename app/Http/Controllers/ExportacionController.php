<?php

namespace App\Http\Controllers;

use App\Models\EtapaProduccion;
use App\Models\UnidadProduccion;
use App\Models\User;
use App\Services\EstimadorEntrega;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Exportaciones para Excel (Power Query) y Power BI.
 * Cada exportación se baja como CSV desde un link fijo: con la sesión de un administrador
 * o con un link de acceso (clave de solo lectura que se puede revocar).
 * El CSV usa ";" como separador, coma decimal y fechas AAAA-MM-DD (configuración argentina).
 */
class ExportacionController extends Controller
{
    public function index()
    {
        $accesos = DB::table('exportacion_accesos')->orderByRaw('revocado_at is not null')->orderByDesc('id')->get();
        $etapas = $this->etapas();

        return view('exportaciones.index', compact('accesos', 'etapas'));
    }

    public function crearAcceso(Request $request)
    {
        $datos = $request->validate(['nombre' => ['required', 'string', 'max:100']], [], ['nombre' => 'nombre del link']);
        $clave = Str::random(48);
        $usuario = $request->user();
        DB::table('exportacion_accesos')->insert([
            'nombre' => trim($datos['nombre']),
            'token_hash' => hash('sha256', $clave),
            'user_id' => $usuario->id,
            'user_nombre' => $usuario->name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('exportaciones.index')
            ->with('ok', 'Link generado. Copialo ahora: por seguridad no se vuelve a mostrar.')
            ->with('link_nuevo', route('exportar.unidades', ['clave' => $clave]));
    }

    public function revocarAcceso(Request $request, int $acceso)
    {
        $fila = DB::table('exportacion_accesos')->where('id', $acceso)->whereNull('revocado_at')->first();
        abort_unless($fila, 404);
        DB::table('exportacion_accesos')->where('id', $acceso)->update([
            'revocado_at' => now(), 'revocado_por' => $request->user()->name, 'updated_at' => now(),
        ]);

        return redirect()->route('exportaciones.index')->with('ok', 'Link «'.$fila->nombre.'» revocado: deja de funcionar desde ahora.');
    }

    /** Unidades: una fila por chasis con plan, producto, venta, fechas planificadas y reales por etapa y entrega. */
    public function unidades(Request $request)
    {
        $this->autorizar($request);
        $etapas = $this->etapas();
        $cabecera = ['Plan', 'Estado plan', 'Fecha plan', 'Mes plan', 'Fin planificado plan', 'Chasis', 'Serie', 'Unidad n°',
            'Estado unidad', 'Color', 'Código', 'Producto', 'Familia', 'UE', 'Venta', 'Venta n°', 'Fecha venta', 'Entrega pactada',
            'Cliente', 'Etapa actual'];
        foreach ($etapas as $etapa) {
            $cabecera[] = $etapa->nombre.' (plan)';
            $cabecera[] = $etapa->nombre.' (real)';
        }
        array_push($cabecera, 'Entrega estimada', 'Detalle estimación', 'Fecha entregado');

        $unidades = UnidadProduccion::query()
            ->with(['avances.etapa', 'planProducto.plan.avances.etapa', 'planProducto.producto.familia', 'cliente',
                'asignaciones' => fn ($q) => $q->whereIn('estado', ['asignada', 'reservada'])->with('detalle.venta.cliente')])
            ->get()
            ->sortBy(fn ($u) => [$u->planProducto?->plan?->numero ?? 0, $u->planProducto?->id ?? 0, $u->numero_unidad ?? 0, $u->id])
            ->values();
        $entregas = DB::table('entregas_unidad')->pluck('fecha', 'unidad_produccion_id');
        $estimador = new EstimadorEntrega();
        $hoy = CarbonImmutable::now(EstimadorEntrega::ZONA)->toDateString();
        $fecha = fn ($valor) => !$valor ? '' : ($valor instanceof \DateTimeInterface ? $valor->format('Y-m-d') : substr((string) $valor, 0, 10));
        $avancesPlan = []; // por plan: avances generales indexados por etapa

        $filas = [$cabecera];
        foreach ($unidades as $u) {
            $linea = $u->planProducto;
            $plan = $linea?->plan;
            $producto = $linea?->producto;
            // Venta vigente: asignada (vendida) o reservada, de una venta que no esté anulada.
            $asignacion = $u->asignaciones->filter(fn ($a) => $a->detalle?->venta && $a->detalle->venta->estado !== 'anulada')
                ->sortBy(fn ($a) => $a->estado === 'asignada' ? 0 : 1)->first();
            $venta = $asignacion?->detalle?->venta;
            // Entregada sin venta ni cliente en la app (historial importado): no se sabe, queda "Sin dato".
            $estadoVenta = $asignacion ? ($asignacion->estado === 'asignada' ? 'Vendida' : 'Reservada')
                : ($u->cliente_id ? 'Vendida' : ($u->estado === 'entregada' ? 'Sin dato' : 'Sin venta'));
            $eta = $estimador->calcular($u);

            $fila = [
                $plan?->numero, $plan?->estado, $fecha($plan?->fecha_planificada), $plan?->fecha_planificada?->format('Y-m') ?? '',
                $fecha($plan?->fecha_fin_planificada), $u->chasis, $u->serie, $u->numero_unidad, $u->estado, $u->color,
                $producto?->codigo, $producto ? trim($producto->nombre) : '', $producto?->familia?->nombre,
                $producto?->ue_produccion !== null ? str_replace('.', ',', (string) (float) $producto->ue_produccion) : '',
                $estadoVenta, $venta?->id, $fecha($venta?->fecha), $fecha($venta?->fecha_entrega_pactada),
                $venta?->cliente?->nombre ?? $u->cliente?->nombre, $eta['etapa'] ?? '',
            ];
            // Las etapas de alcance "plan" (Corte, Plegado…) se registran en el plan y valen para todas sus unidades.
            $generales = $plan ? ($avancesPlan[$plan->id] ??= $plan->avances->whereNull('unidad_produccion_id')->keyBy('etapa_id')) : collect();
            $propios = $u->avances->keyBy('etapa_id');
            foreach ($etapas as $etapa) {
                $avance = $etapa->alcance === 'plan' ? $generales->get($etapa->id) : $propios->get($etapa->id);
                $fila[] = $fecha($avance?->fecha_fin_planificada);
                $fila[] = $avance && $avance->estado === 'completada' ? $fecha($avance->fecha_fin ?? $avance->fecha_inicio) : '';
            }
            $entregada = $entregas[$u->id] ?? $u->avances->first(fn ($a) => $a->etapa?->codigo === 'ENTREGADO' && $a->estado === 'completada')?->fecha_fin;
            $fila[] = $eta['excluida'] ? '' : ($eta['inmediata'] ? $hoy : ($eta['fecha'] ?? ''));
            $fila[] = $eta['texto'] ?? '';
            $fila[] = $fecha($entregada);
            $filas[] = $fila;
        }

        return $this->csv($filas, 'unidades.csv');
    }

    /** Etapas activas en el orden del proceso (las de igual orden, por id). */
    private function etapas()
    {
        return EtapaProduccion::query()->where('activo', true)->orderBy('orden')->orderBy('id')->get(['id', 'codigo', 'nombre', 'alcance']);
    }

    /** Sirve la sesión de un administrador o un link de acceso vigente cuyo creador siga activo y siendo administrador. */
    private function autorizar(Request $request): void
    {
        if ($request->user()?->puedeVerArea('administrador')) {
            return;
        }
        $clave = (string) $request->query('clave', '');
        abort_if($clave === '', 401, 'Falta la clave del link de exportación.');
        $acceso = DB::table('exportacion_accesos')->where('token_hash', hash('sha256', $clave))->whereNull('revocado_at')->first();
        abort_unless($acceso, 403, 'El link de exportación no es válido o fue revocado.');
        $creador = User::find($acceso->user_id);
        abort_unless($creador && $creador->activo && $creador->puedeVerArea('administrador'), 403, 'Quien generó este link ya no es administrador: hay que generar uno nuevo.');
        DB::table('exportacion_accesos')->where('id', $acceso->id)->update(['ultimo_uso_at' => now(), 'usos' => DB::raw('usos + 1')]);
    }

    private function csv(array $filas, string $nombre)
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF"); // BOM: Excel y Power Query lo leen como UTF-8
        foreach ($filas as $fila) {
            fputcsv($h, array_map(fn ($v) => $v === null ? '' : (string) $v, $fila), ';', '"', '');
        }
        rewind($h);
        $contenido = stream_get_contents($h);
        fclose($h);

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
