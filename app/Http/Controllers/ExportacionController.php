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
            ->with('links_nuevos', ['Unidades' => route('exportar.unidades', ['clave' => $clave]), 'Avances' => route('exportar.avances', ['clave' => $clave])]);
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

        $unidades = $this->unidadesConDatos(['avances.etapa', 'planProducto.plan.avances.etapa', 'cliente']);
        $entregas = DB::table('entregas_unidad')->pluck('fecha', 'unidad_produccion_id');
        $estimador = new EstimadorEntrega();
        $hoy = CarbonImmutable::now(EstimadorEntrega::ZONA)->toDateString();

        $filas = [$cabecera];
        foreach ($unidades as $u) {
            $plan = $u->planProducto?->plan;
            $producto = $u->planProducto?->producto;
            [$estadoVenta, $venta] = $this->venta($u);
            $eta = $estimador->calcular($u);

            $fila = [
                $plan?->numero, $plan?->estado, $this->fecha($plan?->fecha_planificada), $plan?->fecha_planificada?->format('Y-m') ?? '',
                $this->fecha($plan?->fecha_fin_planificada), $u->chasis, $u->serie, $u->numero_unidad, $u->estado, $u->color,
                $producto?->codigo, $producto ? trim($producto->nombre) : '', $producto?->familia?->nombre, $this->ue($producto),
                $estadoVenta, $venta?->id, $this->fecha($venta?->fecha), $this->fecha($venta?->fecha_entrega_pactada),
                $venta?->cliente?->nombre ?? $u->cliente?->nombre, $eta['etapa'] ?? '',
            ];
            $avances = $this->avancesPorEtapa($u);
            foreach ($etapas as $etapa) {
                $avance = $avances->get($etapa->id);
                $fila[] = $this->fecha($avance?->fecha_fin_planificada);
                $fila[] = $avance && $avance->estado === 'completada' ? $this->fecha($avance->fecha_fin ?? $avance->fecha_inicio) : '';
            }
            $entregada = $entregas[$u->id] ?? $u->avances->first(fn ($a) => $a->etapa?->codigo === 'ENTREGADO' && $a->estado === 'completada')?->fecha_fin;
            $fila[] = $eta['excluida'] ? '' : ($eta['inmediata'] ? $hoy : ($eta['fecha'] ?? ''));
            $fila[] = $eta['texto'] ?? '';
            $fila[] = $this->fecha($entregada);
            $filas[] = $fila;
        }

        return $this->csv($filas, 'unidades.csv');
    }

    /**
     * Avances: una fila por chasis y etapa registrada, con fechas planificadas y reales, duración y atraso en días hábiles
     * (sin fines de semana ni días no laborables del calendario). Las etapas del plan se repiten en cada unidad
     * (columna Alcance = Plan): para contar planes, filtrar Alcance o tomar Plan + Etapa sin repetir.
     */
    public function avances(Request $request)
    {
        $this->autorizar($request);
        $etapas = $this->etapas()->keyBy('id');
        $estados = ['pendiente' => 'Pendiente', 'en_proceso' => 'En proceso', 'completada' => 'Completada'];
        $hoy = CarbonImmutable::now(EstimadorEntrega::ZONA)->toDateString();

        $registros = [];
        foreach ($this->unidadesConDatos(['avances', 'planProducto.plan.avances']) as $u) {
            $plan = $u->planProducto?->plan;
            $producto = $u->planProducto?->producto;
            [$estadoVenta] = $this->venta($u);
            $base = [$plan?->numero, $plan?->estado, $u->chasis, $u->numero_unidad, $u->estado, $producto?->codigo,
                $producto ? trim($producto->nombre) : '', $producto?->familia?->nombre, $this->ue($producto), $estadoVenta];
            foreach ($this->avancesPorEtapa($u) as $etapaId => $a) {
                $etapa = $etapas->get($etapaId);
                if (!$etapa) continue; // etapa desactivada
                $completada = $a->estado === 'completada';
                $registros[] = [$base, $etapa, $a->estado, $this->fecha($a->fecha_inicio_planificada), $this->fecha($a->fecha_fin_planificada),
                    $this->fecha($a->fecha_inicio), $completada ? $this->fecha($a->fecha_fin ?? $a->fecha_inicio) : '',
                    $a->modalidad_ejecucion === 'tercero' ? 'Tercero' : 'Interno', $a->proveedor_tercero];
            }
        }

        // Días hábiles acumulados por fecha: la diferencia entre dos fechas da los días hábiles entre ellas.
        $todas = [$hoy];
        foreach ($registros as $r) array_push($todas, ...array_filter([$r[3], $r[4], $r[5], $r[6]]));
        $acumulado = $this->habilesAcumulados(min($todas), max($todas));
        $habiles = fn (string $desde, string $hasta) => $acumulado[$hasta] - $acumulado[$desde];

        $filas = [['Plan', 'Estado plan', 'Chasis', 'Unidad n°', 'Estado unidad', 'Código', 'Producto', 'Familia', 'UE', 'Venta',
            'Etapa', 'Orden etapa', 'Alcance', 'Estado etapa', 'Inicio plan', 'Fin plan', 'Inicio real', 'Fin real', 'Mes fin real',
            'Duración (días hábiles)', 'Atraso (días hábiles)', 'Situación', 'Modalidad', 'Tercero']];
        usort($registros, fn ($a, $b) => [$a[0][0], $a[0][3], $a[0][2], $a[1]->orden, $a[1]->id] <=> [$b[0][0], $b[0][3], $b[0][2], $b[1]->orden, $b[1]->id]);
        foreach ($registros as [$base, $etapa, $estado, $inicioPlan, $finPlan, $inicioReal, $finReal, $modalidad, $tercero]) {
            // Atraso: terminada, fin real contra fin planificado (negativo = adelantada); sin terminar, solo si el plan ya venció.
            // Sin terminar en un plan anulado o unidad cancelada, o en una unidad ya entregada (historial que no registró la etapa): sin atraso.
            [$atraso, $situacion] = match (true) {
                $finReal === '' && ($base[1] === 'cancelado' || $base[4] === 'cancelada') => ['', 'Anulada'],
                $finReal === '' && $base[4] === 'entregada' => ['', 'Sin registrar (entregada)'],
                !$finPlan => ['', 'Sin plan'],
                $finReal !== '' => [$d = $habiles($finPlan, $finReal), $d > 0 ? 'Terminada con atraso' : ($d < 0 ? 'Terminada antes' : 'A tiempo')],
                $finPlan < $hoy => [$habiles($finPlan, $hoy), 'Vencida'],
                default => ['', 'En plazo'],
            };
            $filas[] = [...$base, $etapa->nombre, $etapa->orden, $etapa->alcance === 'plan' ? 'Plan' : 'Unidad', $estados[$estado] ?? $estado,
                $inicioPlan, $finPlan, $inicioReal, $finReal, $finReal !== '' ? substr($finReal, 0, 7) : '',
                $inicioReal !== '' && $finReal !== '' && $finReal >= $inicioReal ? $habiles($inicioReal, $finReal) : '',
                $atraso, $situacion, $modalidad, $tercero];
        }

        return $this->csv($filas, 'avances.csv');
    }

    /** Todas las unidades con plan, producto, familia y venta vigente, ordenadas por plan y número de unidad. */
    private function unidadesConDatos(array $relaciones)
    {
        return UnidadProduccion::query()
            ->with([...$relaciones, 'planProducto.plan', 'planProducto.producto.familia',
                'asignaciones' => fn ($q) => $q->whereIn('estado', ['asignada', 'reservada'])->with('detalle.venta.cliente')])
            ->get()
            ->sortBy(fn ($u) => [$u->planProducto?->plan?->numero ?? 0, $u->planProducto?->id ?? 0, $u->numero_unidad ?? 0, $u->id])
            ->values();
    }

    /** [Vendida | Reservada | Sin venta | Sin dato, venta vigente]: asignada o reservada de una venta no anulada. */
    private function venta(UnidadProduccion $u): array
    {
        $asignacion = $u->asignaciones->filter(fn ($a) => $a->detalle?->venta && $a->detalle->venta->estado !== 'anulada')
            ->sortBy(fn ($a) => $a->estado === 'asignada' ? 0 : 1)->first();
        // Entregada sin venta ni cliente en la app (historial importado): no se sabe, queda "Sin dato".
        $estado = $asignacion ? ($asignacion->estado === 'asignada' ? 'Vendida' : 'Reservada')
            : ($u->cliente_id ? 'Vendida' : ($u->estado === 'entregada' ? 'Sin dato' : 'Sin venta'));

        return [$estado, $asignacion?->detalle?->venta];
    }

    /** Avances de la unidad por etapa: las de alcance "plan" (Corte, Plegado…) se registran en el plan y valen para todas sus unidades. */
    private function avancesPorEtapa(UnidadProduccion $u)
    {
        $plan = $u->planProducto?->plan;
        $generales = $plan ? ($this->avancesPlan[$plan->id] ??= $plan->avances->whereNull('unidad_produccion_id')
            ->filter(fn ($a) => ($this->alcances()[$a->etapa_id] ?? null) === 'plan')->keyBy('etapa_id')) : collect();

        return $generales->union($u->avances->filter(fn ($a) => ($this->alcances()[$a->etapa_id] ?? null) === 'unidad')->keyBy('etapa_id'));
    }

    private array $avancesPlan = [];

    private ?array $alcances = null;

    /** Etapa => alcance ("plan" o "unidad"). */
    private function alcances(): array
    {
        return $this->alcances ??= EtapaProduccion::query()->pluck('alcance', 'id')->all();
    }

    /** Fecha => días hábiles acumulados desde $desde (el primer día vale 0). */
    private function habilesAcumulados(string $desde, string $hasta): array
    {
        $estimador = new EstimadorEntrega();
        $dia = CarbonImmutable::parse($desde, EstimadorEntrega::ZONA);
        $fin = CarbonImmutable::parse($hasta, EstimadorEntrega::ZONA);
        $acumulado = [$dia->toDateString() => 0];
        $n = 0;
        while ($dia->lessThan($fin)) {
            $dia = $dia->addDay();
            if ($estimador->habil($dia)) $n++;
            $acumulado[$dia->toDateString()] = $n;
        }
        return $acumulado;
    }

    private function fecha($valor): string
    {
        return !$valor ? '' : ($valor instanceof \DateTimeInterface ? $valor->format('Y-m-d') : substr((string) $valor, 0, 10));
    }

    private function ue($producto): string
    {
        return $producto?->ue_produccion !== null ? str_replace('.', ',', (string) (float) $producto->ue_produccion) : '';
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
