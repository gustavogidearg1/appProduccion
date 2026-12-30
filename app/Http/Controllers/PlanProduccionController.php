<?php

namespace App\Http\Controllers;

use App\Models\EtapaProduccion;
use App\Models\FamiliaControlCalidad;
use App\Models\Familia;
use App\Models\PlanProduccion;
use App\Models\PlanProducto;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\ProductoControlCalidad;
use App\Models\UnidadComponente;
use App\Models\UnidadControlCalidad;
use App\Models\UnidadProduccion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlanProduccionController extends Controller
{
    public function index(Request $request)
    {
        $semanal = $request->validate([
            'semanal_desde'=>['nullable','date_format:Y-m-d'],
            'semanal_hasta'=>['nullable','date_format:Y-m-d'],
            'semanal_etapa'=>['nullable',Rule::in(['corte','prepintura'])],
            'semanal_estado'=>['nullable',Rule::in(['abierto','cerrado','todos'])],
            'semanal_familia'=>['nullable','integer',Rule::exists(Familia::class,'id')],
            'semanal_producto'=>['nullable','integer',Rule::exists(Producto::class,'id')],
            'semanal_buscar'=>['nullable','string','max:255'],
            'semanal_plan'=>['nullable','integer','min:1','max:4294967295'],
        ]);
        $semanal = array_replace($semanal, \App\Services\PlanificacionSemanal::periodo($semanal));
        $semanal['semanal_etapa'] = $semanal['semanal_etapa'] ?? 'corte';
        $semanal['semanal_estado'] = $semanal['semanal_estado'] ?? 'abierto';

        $etapas = EtapaProduccion::query()
            ->where('alcance', 'unidad')
            ->where('activo', true)
            ->orderBy('orden')
            ->get();

        $etapaIds = $etapas
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if (is_string($request->input('chasis'))) $request->merge(['chasis' => trim($request->input('chasis'))]);
        $filtros = $request->validate([
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'numero_plan' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'buscar_producto' => ['nullable', 'string', 'max:255'],
            'familia_id' => ['nullable', 'integer', Rule::exists(Familia::class, 'id')],
            'producto_id' => ['nullable', 'integer', Rule::exists(Producto::class, 'id')],
            'chasis' => ['nullable', 'string', 'max:100'],
            'fecha_desde' => [
                'nullable',
                'date',
            ],

            'fecha_hasta' => [
                'nullable',
                'date',
                'after_or_equal:fecha_desde',
            ],

            'estado' => [
                'nullable',
                'string',
                'in:abierto,cerrado,cancelado',
            ],

            'etapa_id' => [
                'nullable',
                Rule::in(
                    array_merge(
                        ['planificada', 'entregada'],
                        $etapaIds
                    )
                ),
            ],
        ]);

        if (!$request->has('estado')) {
            $filtros['estado'] = 'abierto';
        }

        $consulta = PlanProduccion::with([
            'avances.etapa',
            'planProductos.producto',
            'planProductos.unidadesProduccion.avances.etapa',
            'planProductos.unidadesProduccion.asignaciones' => fn ($query) => $query
                ->whereIn('estado', ['reservada', 'asignada'])
                ->whereHas('detalle.venta', fn ($venta) => $venta->where('estado', '!=', 'anulada'))
                ->orderByDesc('id'),
        ]);

        if (!empty($filtros['numero_plan'])) {
            $consulta->where('numero', $filtros['numero_plan']);
        } elseif (!empty($filtros['plan_id'])) {
            $filtros['numero_plan'] = PlanProduccion::whereKey($filtros['plan_id'])->value('numero');
            $consulta->whereKey($filtros['plan_id']);
        }

        if (!empty($filtros['fecha_desde'])) {
            $consulta->whereDate(
                'fecha_planificada',
                '>=',
                $filtros['fecha_desde']
            );
        }

        if (!empty($filtros['fecha_hasta'])) {
            $consulta->whereDate(
                'fecha_planificada',
                '<=',
                $filtros['fecha_hasta']
            );
        }

        if (!empty($filtros['estado'])) {
            $consulta->where(
                'estado',
                $filtros['estado']
            );
        }

        // Los productos pertenecen a cotizador: primero resolvemos sus IDs allí.
        $familias = Familia::orderBy('nombre')->get(['id','nombre']);
        $productosFiltro = Producto::with(['familia','tipo'])->orderBy('nombre')->get();
        $textoProducto = trim($filtros['buscar_producto'] ?? '');
        $idsTexto = $textoProducto !== '' && empty($filtros['producto_id'])
            ? Producto::where('nombre', 'like', '%'.$textoProducto.'%')
                ->orWhere('codigo', 'like', '%'.$textoProducto.'%')->pluck('id')->flip()
            : null;
        $filtraProducto = !empty($filtros['familia_id']) || !empty($filtros['producto_id']) || $idsTexto !== null;
        $productoIds = $productosFiltro->filter(fn ($producto) =>
            (empty($filtros['familia_id']) || (int)$producto->familia_id === (int)$filtros['familia_id']) &&
            (empty($filtros['producto_id']) || (int)$producto->id === (int)$filtros['producto_id']) && ($idsTexto === null || $idsTexto->has($producto->id))
        )->pluck('id')->all();
        $filtrarUnidad = function ($query) use ($filtros) {
            if (!empty($filtros['chasis'])) $query->where('chasis','like','%'.$filtros['chasis'].'%');
            if (!empty($filtros['etapa_id'])) {
                if ($filtros['etapa_id'] === 'planificada') {
                    $query->where('estado','planificada')->whereDoesntHave('avances');
                } elseif ($filtros['etapa_id'] === 'entregada') {
                    $query->where('estado','entregada');
                } else {
                    $query->whereHas('avances',fn ($avance) => $avance->where('etapa_id',$filtros['etapa_id'])->where('estado','en_proceso'));
                }
            }
        };
        $filtrarLinea = function ($query) use ($filtros, $filtraProducto, $productoIds, $filtrarUnidad) {
            if ($filtraProducto) $query->whereIn('producto_id',$productoIds);
            if (!empty($filtros['chasis']) || !empty($filtros['etapa_id'])) $query->whereHas('unidadesProduccion',$filtrarUnidad);
        };
        if ($filtraProducto || !empty($filtros['chasis']) || !empty($filtros['etapa_id'])) {
            $consulta->whereHas('planProductos',$filtrarLinea);
        }

        $planes = $consulta
            ->orderByRaw('fecha_planificada IS NULL')
            ->orderBy('fecha_planificada')
            ->orderBy('numero')
            ->paginate(20)
            ->withQueryString();

        $destinos = PlanProducto::whereIn('plan_produccion_id',$planes->pluck('id'))->where($filtrarLinea)->orderBy('id')->get(['id','plan_produccion_id'])->groupBy('plan_produccion_id');

        $estimadorEstados = new \App\Services\EstimadorEntrega;
        foreach ($planes as $plan) {
            $plan->setAttribute('producto_destino_id', $destinos->get($plan->id)?->first()?->id);
            $resumenPlan = ['reservadas' => 0, 'asignadas' => 0, 'total' => 0];
            foreach ($plan->planProductos as $productoPlan) {
                $productoPlan->setRelation('plan', $plan);
                $resumen = ['reservadas' => 0, 'asignadas' => 0, 'total' => 0];
                foreach ($productoPlan->unidadesProduccion as $unidadPlan) {
                    $unidadPlan->setRelation('planProducto', $productoPlan);
                    $unidadPlan->setAttribute('estimacion_entrega', $estimadorEstados->calcular($unidadPlan));
                    // Una unidad se cuenta una sola vez, por su vínculo activo más reciente.
                    $asignacion = $unidadPlan->asignaciones->first();
                    if ($asignacion) {
                        $resumen[$asignacion->estado === 'reservada' ? 'reservadas' : 'asignadas']++;
                        $resumen['total']++;
                    }
                }
                $productoPlan->setAttribute('resumen_ventas', $resumen);
                foreach ($resumen as $clave => $cantidad) {
                    $resumenPlan[$clave] += $cantidad;
                }
            }
            $plan->setAttribute('resumen_ventas', $resumenPlan);
        }

        $matrizSemanal = app(\App\Services\PlanificacionSemanal::class)->consultar($semanal, $productosFiltro);

        return view(
            'produccion.planes.index',
            compact('planes', 'filtros', 'etapas', 'familias', 'productosFiltro', 'semanal', 'matrizSemanal')
        );
    }

    public function create()
    {
        $productos = Producto::query()
            ->where('activo', true)
            ->with(['familia','tipo'])
            ->orderBy('nombre')
            ->get([
                'id',
                'codigo',
                'nombre',
                'ue_produccion',
                'familia_id',
                'tipo_id',
            ]);

        return view(
            'produccion.planes.create',
            compact('productos')
        );
    }

    public function show(PlanProduccion $plan)
    {
        $planProducto = $plan->planProductos()->orderBy('id')->first();
        if (!$planProducto) {
            return redirect()->route('planes.index')
                ->with('error', 'El plan no tiene productos cargados.');
        }

        return redirect()->route('planes.productos.unidades', [$plan, $planProducto]);
    }

    /** Informe imprimible del plan: cronograma planificado vs. real, y por unidad su proceso, entrega y calidad. */
    public function informe(Request $request, PlanProduccion $plan)
    {
        $detalle = $request->boolean('detalle');
        $plan->load([
            'avances.etapa',
            'planProductos.producto',
            'planProductos.unidadesProduccion' => fn ($q) => $q->orderBy('numero_unidad')->orderBy('id'),
            'planProductos.unidadesProduccion.avances.etapa',
            'planProductos.unidadesProduccion.cliente',
            'planProductos.unidadesProduccion.controlesCalidad.control',
            'planProductos.unidadesProduccion.asignaciones.detalle.venta.cliente',
        ]);
        $calendario = new \App\Services\EstimadorEntrega;
        $plazos = DB::table('producto_plazos_entrega')->where('activo', true)
            ->whereIn('producto_id', $plan->planProductos->pluck('producto_id'))->get()
            ->keyBy(fn ($r) => $r->producto_id.':'.$r->etapa_id);

        $etapasPlan = \App\Services\SectoresProduccion::ordenar(EtapaProduccion::where('activo', true)->where('alcance', 'plan')->get());
        $avancesPlan = $plan->avances->whereNull('unidad_produccion_id')->keyBy('etapa_id');
        $cronograma = $etapasPlan->map(function ($etapa) use ($avancesPlan, $calendario) {
            $a = $avancesPlan->get($etapa->id);
            $desvio = null;
            if ($a?->fecha_fin_planificada && $a?->fecha_fin) {
                $desvio = $this->habilesConSigno($calendario, $a->fecha_fin_planificada->format('Y-m-d'), $a->fecha_fin->format('Y-m-d'));
            }
            return ['etapa' => $etapa, 'avance' => $a, 'desvio' => $desvio];
        });
        $prepintura = $etapasPlan->firstWhere('codigo', 'PREPINTURA');
        $finPrepintura = $prepintura ? ($avancesPlan->get($prepintura->id)?->fecha_fin_planificada ?? $avancesPlan->get($prepintura->id)?->fecha_inicio_planificada) : null;

        $etapasUnidad = EtapaProduccion::where('activo', true)->where('alcance', 'unidad')->orderBy('orden')->get();
        $unidades = collect();
        foreach ($plan->planProductos as $linea) {
            $linea->setRelation('plan', $plan);
            $diasPrepintura = $prepintura ? $plazos->get($linea->producto_id.':'.$prepintura->id)?->dias_habiles : null;
            foreach ($linea->unidadesProduccion as $unidad) {
                $unidad->setRelation('planProducto', $linea);
                $efectivos = \App\Services\AvancesUnidad::efectivos($unidad)->keyBy('etapa_id');
                $etapas = $etapasUnidad->map(function ($etapa) use ($efectivos, $plazos, $linea, $finPrepintura, $diasPrepintura, $calendario) {
                    // Fin previsto según el cronograma: fin de Prepintura + (plazo de Prepintura - plazo restante de la etapa).
                    $previsto = null;
                    if ($finPrepintura && $diasPrepintura !== null && $etapa->codigo !== 'ENTREGADO') {
                        $restantes = $etapa->codigo === 'OK_CALIDAD' ? 0 : $plazos->get($linea->producto_id.':'.$etapa->id)?->dias_habiles;
                        if ($restantes !== null && $restantes <= $diasPrepintura) {
                            $previsto = $calendario->sumarHabiles($finPrepintura->format('Y-m-d'), (int) $diasPrepintura - (int) $restantes);
                        }
                    }
                    return ['etapa' => $etapa, 'avance' => $efectivos->get($etapa->id), 'previsto' => $previsto];
                });
                $asignacion = $unidad->asignaciones->filter(fn ($a) => in_array($a->estado, ['reservada', 'asignada']) && $a->detalle?->venta && $a->detalle->venta->estado !== 'anulada')->sortByDesc('id')->first();
                $controles = $unidad->controlesCalidad;
                $calidad = [
                    'total' => $controles->count(),
                    'aprobado' => $controles->where('resultado', 'aprobado')->count(),
                    'no_aplica' => $controles->where('resultado', 'no_aplica')->count(),
                    'observado' => $controles->where('resultado', 'observado')->count(),
                    'pendiente' => $controles->where('resultado', 'pendiente')->count(),
                    'obligatorios_pendientes' => $controles->filter(fn ($r) => !empty(\App\Services\CalidadDocumental::definicion($r)['obligatorio']) && !in_array($r->resultado, ['aprobado', 'no_aplica']))->count(),
                    'revision' => \App\Services\CalidadDocumental::revision($unidad->calidad_revision_id),
                    'observados' => $controles->where('resultado', 'observado')->values(),
                ];
                $unidades->push([
                    'unidad' => $unidad,
                    'linea' => $linea,
                    'estimacion' => $calendario->calcular($unidad),
                    'etapas' => $etapas,
                    'venta' => $asignacion?->detalle?->venta,
                    'reserva' => $asignacion?->estado,
                    'cliente' => $asignacion?->detalle?->venta?->cliente ?? $unidad->cliente,
                    'calidad' => $calidad,
                ]);
            }
        }

        return view('produccion.planes.informe', compact('plan', 'cronograma', 'unidades', 'detalle'));
    }

    /** Edita las fechas planificadas del plan y, si se pide, corre las etapas del plan que no empezaron. */
    public function actualizarFechas(Request $request, PlanProduccion $plan)
    {
        $datos = $request->validate([
            'fecha_planificada' => ['nullable', 'date_format:Y-m-d'],
            'fecha_fin_planificada' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_planificada'],
            'correr_etapas' => ['nullable', 'boolean'],
        ], [
            'fecha_fin_planificada.after_or_equal' => 'La finalización planificada no puede ser anterior a la fecha planificada.',
        ]);
        if ($plan->estado === 'cancelado') {
            throw ValidationException::withMessages(['fecha_planificada' => 'El plan está anulado: no se pueden cambiar sus fechas.']);
        }
        $movidas = DB::transaction(function () use ($plan, $datos) {
            $plan = PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $anterior = $plan->fecha_planificada?->format('Y-m-d');
            $nueva = $datos['fecha_planificada'] ?? null;
            $movidas = 0;
            if (!empty($datos['correr_etapas']) && $anterior && $nueva && $anterior !== $nueva) {
                $calendario = new \App\Services\EstimadorEntrega;
                $delta = $this->habilesConSigno($calendario, $anterior, $nueva);
                $avances = $plan->avances()->whereNull('unidad_produccion_id')->where('estado', 'pendiente')
                    ->whereNull('fecha_inicio')->lockForUpdate()->get();
                foreach ($avances as $avance) {
                    $cambios = [];
                    foreach (['fecha_inicio_planificada', 'fecha_fin_planificada'] as $campo) {
                        if ($avance->$campo) {
                            $cambios[$campo] = $this->moverHabiles($calendario, $avance->$campo->format('Y-m-d'), $delta);
                        }
                    }
                    if ($cambios) {
                        $avance->update($cambios);
                        $movidas++;
                    }
                }
            }
            $plan->update(['fecha_planificada' => $nueva, 'fecha_fin_planificada' => $datos['fecha_fin_planificada'] ?? null]);
            return $movidas;
        });

        return back()->with('success', 'Fechas del plan actualizadas.'.($movidas ? " Se corrieron $movidas etapas del plan que no habían empezado." : ''));
    }

    /** Días hábiles de $desde a $hasta: positivo si $hasta es posterior, negativo si es anterior. */
    private function habilesConSigno(\App\Services\EstimadorEntrega $calendario, string $desde, string $hasta): int
    {
        $signo = $hasta > $desde ? 1 : -1;
        $f = \Carbon\CarbonImmutable::parse($desde);
        $fin = \Carbon\CarbonImmutable::parse($hasta);
        $n = 0;
        while (!$f->equalTo($fin)) {
            $f = $f->addDays($signo);
            if ($calendario->habil($f)) $n++;
        }
        return $signo * $n;
    }

    /** Mueve una fecha $dias hábiles (hacia atrás si es negativo). */
    private function moverHabiles(\App\Services\EstimadorEntrega $calendario, string $fecha, int $dias): string
    {
        $f = \Carbon\CarbonImmutable::parse($fecha);
        $paso = $dias >= 0 ? 1 : -1;
        for ($restantes = abs($dias); $restantes > 0; ) {
            $f = $f->addDays($paso);
            if ($calendario->habil($f)) $restantes--;
        }
        return $f->toDateString();
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'numero' => [
                'required',
                'integer',
                'min:1',
                'unique:planes_produccion,numero',
            ],

            'fecha_planificada' => [
                'nullable',
                'date',
            ],

            'fecha_fin_planificada' => [
                'nullable',
                'date',
                'after_or_equal:fecha_planificada',
            ],

            'prioridad' => [
                'nullable',
                'integer',
                'min:0',
                'max:255',
            ],

            'observaciones_plan' => [
                'nullable',
                'string',
            ],

            'producto_id' => [
                'required',
                'array',
                'min:1',
            ],

            'producto_id.*' => [
                'required',
                'integer',
                'distinct',
            ],

            'cantidad' => [
                'required',
                'array',
                'min:1',
            ],

            'cantidad.*' => [
                'required',
                'numeric',
                'min:0.01',
            ],

            'chasis_inicial'=>['nullable','array'],
            'chasis_inicial.*'=>['nullable','string','regex:/^[0-9]{1,12}$/'],
            'observaciones' => [
                'nullable',
                'array',
            ],

            'observaciones.*' => [
                'nullable',
                'string',
            ],
        ]);

        $productosActivos = Producto::query()
            ->whereIn('id', $datos['producto_id'])
            ->where('activo', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $productosSolicitados = array_map(
            fn ($id) => (int) $id,
            $datos['producto_id']
        );

        if (count($productosActivos) !== count($productosSolicitados)) {
            throw ValidationException::withMessages([
                'producto_id' =>
                    'Uno o más productos no existen o están inactivos.',
            ]);
        }

        DB::transaction(function () use ($datos) {
            $plan = PlanProduccion::create([
                'numero' => $datos['numero'],
                'estado' => 'abierto',
                'fecha_planificada' =>
                    $datos['fecha_planificada'] ?? null,
                'fecha_fin_planificada' =>
                    $datos['fecha_fin_planificada'] ?? null,
                'prioridad' => $datos['prioridad'] ?? 0,
                'observaciones' =>
                    $datos['observaciones_plan'] ?? null,
            ]);

            foreach ($datos['producto_id'] as $indice => $productoId) {
                $linea = PlanProducto::create([
                    'plan_produccion_id' => $plan->id,
                    'producto_id' => $productoId,
                    'cantidad' => $datos['cantidad'][$indice],
                    'observaciones' =>
                        $datos['observaciones'][$indice] ?? null,
                ]);
                if(isset($datos['chasis_inicial'][$indice]) && $datos['chasis_inicial'][$indice]!=='')\App\Services\GenerarUnidadesPlan::generar($plan,$linea,$datos['chasis_inicial'][$indice]);
            }
            \App\Services\PrecargarPlanificacion::crear($plan);
        });

        return redirect()
            ->route('planes.index')
            ->with(
                'success',
                'Plan de producción creado correctamente.'
            );
    }

    /**
     * Cambia el producto de una línea del plan. Solo mientras la línea no tenga unidades generadas:
     * con chasis ya creados (ventas, calidad, avances) hay que anular el plan y hacer uno nuevo.
     */
    public function cambiarProducto(Request $request, PlanProduccion $plan, PlanProducto $planProducto)
    {
        abort_unless($planProducto->plan_produccion_id === $plan->id, 404);
        $datos = $request->validate([
            'producto_nuevo_id' => ['required', 'integer'],
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'producto_nuevo_id.required' => 'Elegí el producto nuevo.',
            'motivo.required' => 'Indicá el motivo del cambio.',
            'motivo.min' => 'El motivo tiene que tener al menos 5 caracteres.',
        ]);
        $error = fn (string $m) => throw ValidationException::withMessages(['producto_nuevo_id' => $m]);
        $nuevo = Producto::query()->whereKey($datos['producto_nuevo_id'])->where('activo', true)->first(['id', 'codigo', 'nombre']);
        if (!$nuevo) $error('El producto elegido no existe o está inactivo.');

        DB::transaction(function () use ($plan, $planProducto, $nuevo, $datos, $error, $request) {
            $plan = PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $linea = PlanProducto::whereKey($planProducto->id)->lockForUpdate()->firstOrFail();
            if ($plan->estado === 'cancelado') $error('El plan está anulado: reactivalo antes de cambiar el producto.');
            if ($linea->unidadesProduccion()->exists()) $error('Este producto ya tiene unidades generadas: no se puede cambiar. Anulá el plan y creá uno nuevo con el producto correcto.');
            if ((int) $linea->producto_id === (int) $nuevo->id) $error('Es el mismo producto que ya tiene la línea.');
            if (PlanProducto::where('plan_produccion_id', $plan->id)->where('producto_id', $nuevo->id)->exists()) $error('Ese producto ya está en este plan.');
            $anterior = Producto::query()->whereKey($linea->producto_id)->first(['id', 'codigo', 'nombre']);
            DB::table('plan_producto_cambios')->insert([
                'plan_produccion_id' => $plan->id,
                'plan_producto_id' => $linea->id,
                'producto_anterior_id' => $linea->producto_id,
                'producto_anterior_nombre' => $anterior ? trim($anterior->codigo.' · '.$anterior->nombre) : 'Producto #'.$linea->producto_id,
                'producto_nuevo_id' => $nuevo->id,
                'producto_nuevo_nombre' => trim($nuevo->codigo.' · '.$nuevo->nombre),
                'motivo' => trim($datos['motivo']),
                'usuario_id' => $request->user()?->id,
                'usuario_nombre' => $request->user()?->name ?? 'sin dato',
                'created_at' => now(),
            ]);
            $linea->update(['producto_id' => $nuevo->id]);
        });

        return redirect()->route('planes.productos.unidades', [$plan, $planProducto])
            ->with('success', 'Producto cambiado. Revisá las fechas de las etapas en Avances del plan: no se recalculan solas.');
    }

    public function unidades(
        PlanProduccion $plan,
        PlanProducto $planProducto
    ) {
        if ($planProducto->plan_produccion_id !== $plan->id) {
            abort(404);
        }

        $plan->load(['planProductos' => fn ($query) => $query->orderBy('id')->with('producto')->withCount('unidadesProduccion')]);

        $planProducto->load([
            'producto',
            'unidadesProduccion.cliente',
            'unidadesProduccion.asignaciones' => fn ($query) => $query
                ->whereIn('estado', ['reservada', 'asignada'])
                ->whereHas('detalle.venta', fn ($venta) => $venta->where('estado', '!=', 'anulada'))
                ->with('detalle.venta.cliente')
                ->orderByDesc('id'),
            'unidadesProduccion.componentes',
            'unidadesProduccion.controlesCalidad',
            'unidadesProduccion.avances.etapa',
        ]);

        $plan->loadMissing('avances.etapa');
        $planProducto->setRelation('plan', $plan);
        $estimador = new \App\Services\EstimadorEntrega();
        foreach ($planProducto->unidadesProduccion as $unidadPlan) {
            $unidadPlan->setRelation('planProducto', $planProducto);
            $unidadPlan->setAttribute('estimacion_entrega', $estimador->calcular($unidadPlan));
        }

        $controlesFamiliaIds = FamiliaControlCalidad::query()
            ->where(
                'familia_id',
                $planProducto->producto?->familia_id
            )
            ->where('activo', true)
            ->pluck('control_calidad_id');

        $hayCambios = \Illuminate\Support\Facades\Schema::hasTable('plan_producto_cambios');
        $cambiosProducto = $hayCambios
            ? DB::table('plan_producto_cambios')->where('plan_producto_id', $planProducto->id)->orderByDesc('id')->get()
            : collect();
        // Solo se ofrece cambiar el producto mientras la línea no tenga unidades y el plan siga vigente.
        $productosCambio = $hayCambios && $plan->estado !== 'cancelado' && $planProducto->unidadesProduccion->isEmpty()
            ? Producto::query()->where('activo', true)
                ->whereNotIn('id', $plan->planProductos->pluck('producto_id'))
                ->orderBy('nombre')->get(['id', 'codigo', 'nombre'])
            : null;

        return view(
            'produccion.planes.unidades',
            compact(
                'plan',
                'planProducto',
                'controlesFamiliaIds',
                'cambiosProducto',
                'productosCambio'
            )
        );
    }

    public function showUnidad(
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad
    ) {
        if (
            $planProducto->plan_produccion_id !== $plan->id ||
            $unidad->plan_producto_id !== $planProducto->id
        ) {
            abort(404);
        }

        $unidad->load([
            'planProducto.producto',
            'cliente',
            'componentes.producto',
            'controlesCalidad.control',
            'avances.etapa',
        ]);

        $asignacionVenta = $unidad->asignaciones()
            ->whereIn('estado', ['reservada', 'asignada'])
            ->whereHas('detalle.venta', fn ($query) => $query->where('estado', '!=', 'anulada'))
            ->with([
                'detalle.producto',
                'detalle.venta.cliente',
                'detalle.venta.detalles.producto.tipo',
            ])
            ->orderByDesc('id')
            ->first();
        $ventaVinculada = $asignacionVenta?->detalle?->venta;
        $otrosDetallesVenta = $ventaVinculada
            ? $ventaVinculada->detalles->reject(fn ($detalle) => $detalle->id === $asignacionVenta->venta_detalle_id)
            : collect();

        $unidad->setAttribute('estimacion_entrega', (new \App\Services\EstimadorEntrega())->calcular($unidad));

        return view(
            'produccion.planes.unidad-show',
            compact(
                'plan',
                'planProducto',
                'unidad',
                'asignacionVenta',
                'ventaVinculada',
                'otrosDetallesVenta'
            )
        );
    }

    public function editUnidad(
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad
    ) {
        if (
            $planProducto->plan_produccion_id !== $plan->id ||
            $unidad->plan_producto_id !== $planProducto->id
        ) {
            abort(404);
        }

        $colores = DB::connection('cotizador')
            ->table('colores')
            ->orderBy('nombre')
            ->get([
                'id',
                'nombre',
                'descripcion',
            ]);

        return view(
            'produccion.planes.unidad-edit',
            compact(
                'plan',
                'planProducto',
                'unidad',
                'colores'
            )
        );
    }

    public function updateUnidad(
        Request $request,
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad
    ) {
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificarlo.');

        if (
            $planProducto->plan_produccion_id !== $plan->id ||
            $unidad->plan_producto_id !== $planProducto->id
        ) {
            abort(404);
        }

        if ($unidad->estado === 'entregada') {
            return back()->with(
                'error',
                'No se puede modificar una unidad que ya fue entregada.'
            );
        }

        $datos = $request->validate([
            'chasis' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique(
                    'unidades_produccion',
                    'chasis'
                )->ignore($unidad->id),
            ],

            'serie' => ['sometimes', 'nullable', 'string', 'max:100'],

            'estado' => [
                'required',
                'string',
                'in:planificada,en_produccion,terminada,entregada,cancelada',
            ],

            'color' => [
                'nullable',
                'string',
                'max:100',
            ],

            'observaciones' => [
                'nullable',
                'string',
            ],
        ]);

        abort_if($datos['estado'] === 'entregada',422,'Registrá la entrega desde el control de salida de la unidad.');

        $unidad->update($datos);

        return redirect()
            ->route(
                'planes.productos.unidades',
                [$plan, $planProducto]
            )
            ->with(
                'success',
                'Unidad actualizada correctamente.'
            );
    }

    public function generarUnidades(Request $request, PlanProduccion $plan, PlanProducto $planProducto)
    {
        $d=$request->validate(['chasis_inicial'=>['nullable','string','regex:/^[0-9]{1,12}$/'],'cantidad'=>['nullable','integer','min:1','max:10000']]);
        \App\Services\GenerarUnidadesPlan::generar($plan,$planProducto,$d['chasis_inicial']??null,isset($d['cantidad'])?(int)$d['cantidad']:null);
        return back()->with('success','Unidades, chasis, componentes y controles de calidad generados correctamente.');
    }
}
