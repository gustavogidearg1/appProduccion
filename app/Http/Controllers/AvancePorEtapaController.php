<?php
namespace App\Http\Controllers;

use App\Models\{EtapaProduccion, UnidadProduccion};
use App\Services\{AvancesUnidad, EstimadorEntrega, FechasRealesUnidad};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Carga de fechas reales de una misma etapa para varios chasis a la vez.
 * Cada chasis se guarda con FechasRealesUnidad::guardar, así se aplican las mismas
 * reglas que en el avance individual (etapas previas, fechas, OK Calidad, entregas).
 */
class AvancePorEtapaController extends Controller
{
    private function etapas()
    {
        return EtapaProduccion::where('activo', true)->where('alcance', 'unidad')->where('codigo', '!=', 'ENTREGADO')->orderBy('orden')->get();
    }

    private function unidades(?int $numeroPlan)
    {
        $entregadas = DB::table('entregas_unidad')->pluck('unidad_produccion_id');
        return UnidadProduccion::with(['avances.etapa', 'planProducto.producto', 'planProducto.plan.avances.etapa'])
            ->whereNotIn('estado', ['entregada', 'cancelada'])
            ->whereNotIn('id', $entregadas)
            ->whereHas('planProducto.plan', fn ($q) => $q->where('estado', '!=', 'cancelado')
                ->when($numeroPlan, fn ($q) => $q->where('numero', $numeroPlan)))
            ->get();
    }

    /** Situación de la etapa elegida para un chasis, o null si ya está completa o no se carga aquí. */
    private function situacion(UnidadProduccion $unidad, EtapaProduccion $etapa, $etapas): ?array
    {
        $efectivos = AvancesUnidad::efectivos($unidad)->keyBy('etapa_id');
        $actual = $efectivos->get($etapa->id);
        if (($actual?->estado ?? 'pendiente') === 'completada' || $actual?->heredado_plan) {
            return null;
        }
        $previas = $etapas->where('orden', '<', $etapa->orden);
        $faltante = $previas->first(fn ($p) => ($efectivos->get($p->id)?->estado ?? 'pendiente') !== 'completada');
        $finPrevio = $previas->map(fn ($p) => $efectivos->get($p->id)?->fecha_fin)->filter()->max();
        return [
            'unidad' => $unidad,
            'actual' => $actual,
            'faltante' => $faltante,
            'fin_previo' => $finPrevio,
        ];
    }

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'etapa' => ['nullable', 'integer', 'min:1'],
            'etapa_nombre' => ['nullable', 'string', 'max:100'],
            'numero_plan' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'producto_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $etapas = $this->etapas();
        $etapa = !empty($filtros['etapa']) ? $etapas->firstWhere('id', (int) $filtros['etapa'])
            : (!empty($filtros['etapa_nombre']) ? $etapas->firstWhere('nombre', $filtros['etapa_nombre']) : null);
        $listos = collect();
        $bloqueados = collect();
        $productos = collect();
        if ($etapa) {
            foreach ($this->unidades($filtros['numero_plan'] ?? null) as $unidad) {
                $fila = $this->situacion($unidad, $etapa, $etapas);
                if (!$fila) {
                    continue;
                }
                $producto = $unidad->planProducto?->producto;
                if ($producto) {
                    $productos->put($producto->id, $producto->nombre);
                }
                if (!empty($filtros['producto_id']) && (int) $unidad->planProducto?->producto_id !== (int) $filtros['producto_id']) {
                    continue;
                }
                $fila['faltante'] ? $bloqueados->push($fila) : $listos->push($fila);
            }
            $orden = fn ($f) => sprintf('%010d-%s', $f['unidad']->planProducto?->plan?->numero, $f['unidad']->chasis ?: 'zz'.$f['unidad']->id);
            $listos = $listos->sortBy($orden, SORT_NATURAL)->values();
            $bloqueados = $bloqueados->sortBy($orden, SORT_NATURAL)->values();
        }
        return view('produccion.avance-etapa.index', [
            'etapas' => $etapas,
            'etapa' => $etapa,
            'filtros' => $filtros,
            'listos' => $listos,
            'bloqueados' => $bloqueados,
            'productos' => $productos->sort(),
            'hoy' => today(EstimadorEntrega::ZONA)->format('Y-m-d'),
        ]);
    }

    public function guardar(Request $request)
    {
        $hoy = today(EstimadorEntrega::ZONA)->format('Y-m-d');
        $datos = $request->validate([
            'etapa_id' => ['required', 'integer', 'min:1'],
            'fecha_inicio' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$hoy],
            'fecha_fin' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$hoy, 'after_or_equal:fecha_inicio'],
            'unidades' => ['required', 'array', 'min:1', 'max:300'],
            'unidades.*' => ['integer', 'distinct', 'min:1'],
            'numero_plan' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'producto_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'unidades.required' => 'Seleccioná al menos un chasis.',
            'fecha_fin.after_or_equal' => 'El fin no puede ser anterior al inicio.',
        ]);
        if (empty($datos['fecha_inicio']) && empty($datos['fecha_fin'])) {
            throw ValidationException::withMessages(['fecha_inicio' => 'Indicá la fecha de inicio, de fin o ambas (Mismo día).']);
        }
        $etapas = $this->etapas();
        $etapa = $etapas->firstWhere('id', (int) $datos['etapa_id']);
        if (!$etapa) {
            throw ValidationException::withMessages(['etapa_id' => 'La etapa elegida no se carga por chasis.']);
        }
        $unidades = UnidadProduccion::with(['avances.etapa', 'planProducto.plan.avances.etapa'])->whereKey($datos['unidades'])->get();
        if ($unidades->count() !== count($datos['unidades'])) {
            throw ValidationException::withMessages(['unidades' => 'Alguno de los chasis seleccionados ya no existe. Recargá la pantalla.']);
        }

        $resultado = DB::transaction(function () use ($unidades, $etapa, $etapas, $datos) {
            $n = ['completadas' => 0, 'iniciadas' => 0, 'sin_cambios' => 0];
            foreach ($unidades as $unidad) {
                $nombre = 'Chasis '.($unidad->chasis ?: 'unidad '.$unidad->numero_unidad).' (plan #'.$unidad->planProducto?->plan?->numero.')';
                $fila = $this->situacion($unidad, $etapa, $etapas);
                if (!$fila) {
                    throw ValidationException::withMessages(['unidades' => "$nombre: {$etapa->nombre} ya está completa o se carga desde el plan. Recargá la pantalla."]);
                }
                $inicioPrevio = $fila['actual']?->fecha_inicio?->format('Y-m-d');
                $inicio = $inicioPrevio ?: ($datos['fecha_inicio'] ?? null);
                $fin = $datos['fecha_fin'] ?? null;
                if (!$inicio) {
                    throw ValidationException::withMessages(['fecha_inicio' => "$nombre: indicá también la fecha de inicio o usá Mismo día."]);
                }
                if ($inicioPrevio && !$fin) {
                    $n['sin_cambios']++;
                    continue;
                }
                if ($fin && $fin < $inicio) {
                    throw ValidationException::withMessages(['fecha_fin' => "$nombre: el fin no puede ser anterior a su inicio del ".\Carbon\Carbon::parse($inicio)->format('d/m/Y').'.']);
                }
                try {
                    FechasRealesUnidad::guardar($unidad, [
                        'version_fechas' => FechasRealesUnidad::pantalla($unidad)['versionFechas'],
                        'motivo_fechas' => 'Carga por etapa en grupo',
                        'fechas' => [$etapa->id => ['fecha_inicio' => $inicio, 'fecha_fin' => $fin]],
                    ]);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['unidades' => $nombre.': '.collect($e->errors())->flatten()->first()]);
                }
                $fin ? $n['completadas']++ : $n['iniciadas']++;
            }
            return $n;
        });

        $partes = [];
        if ($resultado['completadas']) $partes[] = $resultado['completadas'].' completados';
        if ($resultado['iniciadas']) $partes[] = $resultado['iniciadas'].' en proceso';
        if ($resultado['sin_cambios']) $partes[] = $resultado['sin_cambios'].' sin cambios (ya estaban en proceso y no se indicó fin)';
        return redirect()->route('avances.etapa', array_filter([
            'etapa' => $etapa->id,
            'numero_plan' => $datos['numero_plan'] ?? null,
            'producto_id' => $datos['producto_id'] ?? null,
        ]))->with('success', $etapa->nombre.': '.implode(', ', $partes).'.');
    }
}
