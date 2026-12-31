<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaAsignacion;
use App\Models\Familia;
use App\Models\UnidadProduccion;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VentaController extends Controller
{
    public function index(Request $request)
    {
        $busqueda = $request->validate([
            'buscar_cliente' => ['nullable', 'string', 'max:255'],
            'buscar_producto' => ['nullable', 'string', 'max:255'],
        ]);
        $filtros = [
            'buscar_cliente' => trim($busqueda['buscar_cliente'] ?? ''),
            'buscar_producto' => trim($busqueda['buscar_producto'] ?? ''),
            'cliente_id' => $request->input('cliente_id'),
            'producto_id' => $request->input('producto_id'),
            'chasis' => $request->input('chasis'),
            'estado' => $request->input('estado', 'confirmadas_pendientes'),
            'asignacion' => $request->input('asignacion'),
            'fecha_desde' => $request->input('fecha_desde'),
            'fecha_hasta' => $request->input('fecha_hasta'),
        ];

        $consulta = Venta::query()
            ->with([
                'cliente',
                'detalles.producto.tipo',
                'detalles.asignaciones.unidad.avances.etapa',
                'detalles.asignaciones.unidad.planProducto.plan.avances.etapa',
            ]);

        if ($filtros['buscar_cliente'] !== '') {
            $texto = '%'.$filtros['buscar_cliente'].'%';
            $consulta->whereHas('cliente', fn ($query) => $query
                ->where('nombre', 'like', $texto)
                ->orWhere('CodSistema', 'like', $texto)
                ->orWhere('cuit', 'like', $texto));
        } elseif ($filtros['cliente_id']) {
            $consulta->where('cliente_id', $filtros['cliente_id']);
        }

        if ($filtros['buscar_producto'] !== '') {
            $texto = '%'.$filtros['buscar_producto'].'%';
            // El catálogo está en la conexión del Cotizador.
            $ids = Producto::where('nombre', 'like', $texto)->orWhere('codigo', 'like', $texto)->pluck('id');
            $consulta->whereHas('detalles', fn ($query) => $query->whereIn('producto_id', $ids));
        } elseif ($filtros['producto_id']) {
            $consulta->whereHas('detalles', fn ($query) => $query->where('producto_id', $filtros['producto_id']));
        }
        if ($filtros['chasis']) {
            $consulta->whereHas(
                'detalles.asignaciones.unidad',
                function ($query) use ($filtros) {
                    $query->where(
                        'chasis',
                        'like',
                        '%' . $filtros['chasis'] . '%'
                    );
                }
            );
        }

        if ($filtros['estado'] === 'confirmadas_pendientes') {
            $implementos=Producto::whereHas('tipo',fn($q)=>$q->whereRaw('LOWER(TRIM(nombre)) = ?', ['implemento']))->pluck('id')->all();
            $consulta->where('estado','confirmada')->where(function($q)use($implementos){
                // Una entrega parcial mantiene la venta pendiente. Accesorios no requieren chasis propio.
                $q->whereDoesntHave('detalles',fn($d)=>$d->whereIn('producto_id',$implementos))
                  ->orWhereHas('detalles',fn($d)=>$d->whereIn('producto_id',$implementos)->whereRaw("cantidad > (select count(distinct va.unidad_produccion_id) from venta_asignacions va join unidades_produccion u on u.id = va.unidad_produccion_id where va.venta_detalle_id = venta_detalles.id and va.estado in ('reservada','asignada') and (u.estado = 'entregada' or exists (select 1 from avances_produccion ap join etapas_produccion ep on ep.id = ap.etapa_id where ap.unidad_produccion_id = u.id and ap.estado = 'completada' and ep.codigo = 'ENTREGADO')))") );
            });
        } elseif ($filtros['estado']) {
            $consulta->where('estado', $filtros['estado']);
        }

        if ($filtros['fecha_desde']) {
            $consulta->whereDate(
                'fecha',
                '>=',
                $filtros['fecha_desde']
            );
        }

        if ($filtros['fecha_hasta']) {
            $consulta->whereDate(
                'fecha',
                '<=',
                $filtros['fecha_hasta']
            );
        }

        if ($filtros['asignacion'] === 'sin_asignar') {
            $consulta->whereDoesntHave(
                'detalles.asignaciones',
                function ($query) {
                    $query->whereIn(
                        'estado',
                        ['reservada', 'asignada']
                    );
                }
            );
        }

        if (in_array($filtros['asignacion'], ['reservada', 'asignada'])) {
            $consulta->whereHas(
                'detalles.asignaciones',
                function ($query) use ($filtros) {
                    $query->where(
                        'estado',
                        $filtros['asignacion']
                    );
                }
            );
        }

        $ventas = $consulta
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $estimadorVentas = new \App\Services\EstimadorEntrega;
        foreach ($ventas as $venta) {
            foreach($venta->detalles as $detalle)foreach($detalle->asignaciones as $a){
                if($a->unidad && in_array($a->estado,['reservada','asignada']))$a->unidad->setAttribute('estimacion_entrega',$estimadorVentas->calcular($a->unidad));
            }
            $venta->setRelation(
                'detalles',
                $venta->detalles
                    ->sortBy(
                        fn($detalle) =>
                        $this->ordenProducto($detalle->producto)
                    )
                    ->values()
            );
        }

        $familias = Familia::query()
            ->orderBy('nombre')
            ->get();

        $filtrosDisponibilidad = [
            'familia_id' => $request->input('familia_id'),
            'producto_id' => $request->input('disponibilidad_producto_id'),
        ];

        $productosDisponibles = Producto::query()
            ->with(['familia', 'tipo'])
            ->where('activo', true)
            ->when(
                $filtrosDisponibilidad['familia_id'],
                fn($query, $familiaId) =>
                $query->where('familia_id', $familiaId)
            )
            ->when(
                $filtrosDisponibilidad['producto_id'],
                fn($query, $productoId) =>
                $query->whereKey($productoId)
            )
            ->orderBy('nombre')
            ->get();

        $productoIdsDisponibles = $productosDisponibles
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $unidadesDisponibles = UnidadProduccion::query()
            ->sinUsados()
            ->whereNotIn('estado', ['entregada', 'cancelada'])
            ->whereHas('planProducto.plan',fn($q)=>$q->where('estado','!=','cancelado'))
            ->whereDoesntHave('avances', fn ($q) => $q->where('estado', 'completada')->whereHas('etapa', fn ($e) => $e->where('codigo', 'ENTREGADO')))
            ->with([
                'planProducto.plan.avances.etapa',
                'planProducto.producto.familia',
                'planProducto.producto.tipo',
                'avances.etapa',
                'asignaciones',
            ])
            ->whereDoesntHave('asignaciones', function ($query) {
                $query->whereIn('estado', ['reservada', 'asignada']);
            })
            ->when(
                count($productoIdsDisponibles) > 0,
                fn($query) =>
                $query->whereHas(
                    'planProducto',
                    fn($subQuery) =>
                    $subQuery->whereIn(
                        'producto_id',
                        $productoIdsDisponibles
                    )
                ),
                fn($query) =>
                $query->whereRaw('1 = 0')
            )
            ->get()
            ->sortBy(function ($unidad) {
                return $this->ordenProducto(
                    $unidad->planProducto?->producto
                );
            })
            ->values();

        $estimador = new \App\Services\EstimadorEntrega();
        foreach ($unidadesDisponibles as $unidadDisponible) {
            $unidadDisponible->setAttribute('estimacion_entrega', $estimador->calcular($unidadDisponible));
        }

        return view(
            'ventas.index',
            compact(
                'ventas',
                'filtros',
                'familias',
                'productosDisponibles',
                'unidadesDisponibles',
                'filtrosDisponibilidad'
            )
        );
    }

    public function create(Request $request)
    {
        $clientes = Cliente::query()
            ->orderBy('nombre')
            ->get();

        $productos = Producto::query()
            ->where('activo', true)
            ->with(['tipo','familia'])
            ->orderBy('nombre')
            ->get();

        $request->validate([
            'producto_id' => ['nullable', 'integer'],
            'unidad_id' => ['nullable', 'integer'],
        ]);

        $productoSeleccionado = null;
        $unidadSeleccionada = null;

        if ($request->filled('producto_id')) {
            $productoSeleccionado = $productos
                ->firstWhere('id', (int) $request->producto_id);
        }

        if ($request->filled('unidad_id')) {
            $unidadSeleccionada = UnidadProduccion::with('planProducto')
                ->find($request->unidad_id);

            if (
                !$unidadSeleccionada ||
                !$productoSeleccionado ||
                $unidadSeleccionada->planProducto?->producto_id !==
                $productoSeleccionado->id
            ) {
                abort(404);
            }
        }

        if ($unidadSeleccionada) {
            abort_unless($unidadSeleccionada->planProducto?->producto?->esImplemento(), 422, 'Solo se asignan chasis a implementos.');
            abort_if($unidadSeleccionada->esUsada(), 422, 'El chasis está clasificado como usado.');
            abort_if($unidadSeleccionada->planProducto?->plan?->estado==='cancelado',422,'El plan está anulado.');
            abort_if(in_array($unidadSeleccionada->estado, ['entregada','cancelada']) || $unidadSeleccionada->avances()->where('estado','completada')->whereHas('etapa',fn($q)=>$q->where('codigo','ENTREGADO'))->exists(),422,'La unidad no está disponible.');
        }

        $detallesIniciales = old('detalles', [[
            'producto_id' => $productoSeleccionado?->id,
            'unidad_produccion_id' => $unidadSeleccionada?->id,
            'cantidad' => 1,
            'precio_unitario' => 1,
        ]]);
        $unidadesFormulario = UnidadProduccion::query()
            ->whereIn('id', collect($detallesIniciales)->pluck('unidad_produccion_id')->filter())
            ->get()->keyBy('id');

        $estimador = new \App\Services\EstimadorEntrega();
        foreach ($unidadesFormulario as $unidadFormulario) {
            $unidadFormulario->setAttribute('estimacion_entrega', $estimador->calcular($unidadFormulario));
            $unidadFormulario->setAttribute('color_venta_editable', \App\Services\ColorVenta::editable($unidadFormulario));
        }

        $colores = DB::connection('cotizador')->table('colores')->orderBy('nombre')->get(['nombre','descripcion']);

        return view('ventas.create', compact(
            'clientes',
            'productos',
            'colores',
            'productoSeleccionado',
            'unidadSeleccionada',
            'detallesIniciales',
            'unidadesFormulario'
        ));
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'cliente_id' => [
                'required',
                'integer',
                'exists:clientes,id',
            ],

            'fecha' => [
                'required',
                'date',
            ],

            'fecha_entrega_pactada' => ['nullable','date'],
            'estado' => [
                'required',
                'string',
                'in:borrador,confirmada,entregada,anulada',
            ],

            'observaciones' => [
                'nullable',
                'string',
            ],

            'detalles' => [
                'required',
                'array',
                'min:1',
            ],

            'detalles.*.producto_id' => [
                'required',
                'integer',
                Rule::exists(Producto::class, 'id')->where('activo', true),
            ],

            'detalles.*.unidad_produccion_id' => [
                'nullable',
                'integer',
                'distinct',
                Rule::exists(UnidadProduccion::class, 'id'),
            ],

            'detalles.*.cantidad' => [
                'required',
                'numeric',
                'min:0.01',
            ],

            'detalles.*.color' => ['nullable','string','max:100', Rule::exists('cotizador.colores','nombre')],
            'detalles.*.color_original' => ['nullable','string','max:100'],

            'detalles.*.precio_unitario' => [
                'required',
                'numeric',
                'min:0',
            ],
        ]);

        $venta = DB::transaction(function () use ($datos) {
            $usuarioId = $this->usuarioIdValido();
            // Lock units in a stable order before checking active reservations.
            $unidades = UnidadProduccion::query()
                ->whereIn('id', collect($datos['detalles'])->pluck('unidad_produccion_id')->filter())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $total = 0;

            $venta = Venta::create([
                'cliente_id' => $datos['cliente_id'],
                'fecha' => $datos['fecha'],
                'fecha_entrega_pactada' => $datos['fecha_entrega_pactada'] ?? null,
                'estado' => $datos['estado'],
                'observaciones' => $datos['observaciones'] ?? null,
                'total' => 0,
            ]);

            foreach ($datos['detalles'] as $indice => $detalle) {
                $cantidad = (float) $detalle['cantidad'];
                $precio = (float) $detalle['precio_unitario'];
                $subtotal = $cantidad * $precio;

                $unidad = null;
                if (!empty($detalle['unidad_produccion_id'])) {
                    $unidad = $unidades->get($detalle['unidad_produccion_id']);
                    $error = null;
                    if (!$unidad || (int) $unidad->planProducto?->producto_id !== (int) $detalle['producto_id']) {
                        $error = 'El chasis no corresponde al producto seleccionado.';
                    } elseif (!$unidad->planProducto?->producto?->esImplemento()) {
                        $error = 'Solo se asignan chasis a implementos.';
                    } elseif ($unidad->esUsada()) {
                        $error = 'El chasis está clasificado como usado.';
                    } elseif ($unidad->planProducto?->plan?->estado==='cancelado') {
                        $error = 'El plan de esta unidad está anulado.';
                    } elseif (in_array($unidad->estado, ['entregada','cancelada']) || $unidad->avances()->where('estado','completada')->whereHas('etapa',fn($q)=>$q->where('codigo','ENTREGADO'))->exists()) {
                        $error = 'La unidad no está disponible para vender.';
                    } elseif ($cantidad !== 1.0) {
                        $error = 'Una unidad concreta debe venderse con cantidad 1.';
                    } elseif ($datos['estado'] === 'anulada') {
                        $error = 'No se puede reservar un chasis en una venta anulada.';
                    } elseif ($unidad->asignaciones()->whereIn('estado', ['reservada', 'asignada'])->lockForUpdate()->first()) {
                        $error = 'El chasis ya fue reservado o asignado. Seleccioná otro.';
                    }
                    if ($error) {
                        throw ValidationException::withMessages([
                            "detalles.{$indice}.unidad_produccion_id" => $error,
                        ]);
                    }
                }

                if (!$unidad && !empty($detalle['color'])) {
                    throw ValidationException::withMessages(["detalles.$indice.color"=>'Asigna un chasis antes de indicar su color.']);
                }

                $ventaDetalle = $venta->detalles()->create([
                    'producto_id' => $detalle['producto_id'],
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precio,
                    'subtotal' => $subtotal,
                ]);

                if ($unidad) {
                    \App\Services\ColorVenta::aplicar($unidad, $detalle['color'] ?? null, $detalle['color_original'] ?? null, $venta, $ventaDetalle->id, $usuarioId, "detalles.$indice.color");
                    VentaAsignacion::create([
                        'venta_detalle_id' => $ventaDetalle->id,
                        'unidad_produccion_id' => $unidad->id,
                        'estado' => 'reservada',
                        'fecha_reserva' => now(),
                        'user_id' => $usuarioId,
                        'observaciones' => null,
                    ]);
                    $venta->historial()->create([
                        'user_id' => $usuarioId,
                        'accion' => 'unidad_asignada',
                        'datos' => [
                            'venta_detalle_id' => $ventaDetalle->id,
                            'unidad_produccion_id' => $unidad->id,
                            'chasis' => $unidad->chasis,
                        ],
                    ]);
                }

                $total += $subtotal;
            }

            $venta->update([
                'total' => $total,
            ]);
            $venta->historial()->create([
                'user_id' => $usuarioId,
                'accion' => 'venta_creada',
                'datos' => ['total' => $total, 'estado' => $venta->estado],
            ]);
            return $venta;
        });

        return redirect()
            ->route('ventas.show', $venta)
            ->with('success', 'Venta creada correctamente.');
    }

    public function show(Venta $venta)
    {
        $venta->load([
            'cliente',
            'detalles.producto.tipo',
            'detalles.asignaciones.unidad.avances.etapa',
            'detalles.asignaciones.unidad.planProducto.plan.avances.etapa',
        ]);

        $venta->setRelation(
            'detalles',
            $venta->detalles
                ->sortBy(fn($detalle) => $this->ordenProducto($detalle->producto))
                ->values()
        );

        $estimador = new \App\Services\EstimadorEntrega();
        foreach ($venta->detalles as $detalleVenta) {
            foreach ($detalleVenta->asignaciones as $asignacion) {
                if ($asignacion->unidad && in_array($asignacion->estado, ['reservada', 'asignada'])) {
                    $asignacion->unidad->setAttribute('estimacion_entrega', $estimador->calcular($asignacion->unidad));
                }
            }
        }

        return view('ventas.show', compact('venta'));
    }

    public function edit(Venta $venta)
    {
        abort_if($venta->estado === 'anulada', 422, 'No se puede editar una venta anulada.');

        $venta->load([
            'cliente',
            'detalles.producto.tipo',
            'detalles.asignaciones.unidad.avances.etapa',
            'detalles.asignaciones.unidad.planProducto.plan.avances.etapa',
        ]);

        $venta->setRelation(
            'detalles',
            $venta->detalles
                ->sortBy(fn($detalle) => $this->ordenProducto($detalle->producto))
                ->values()
        );

        $estimador = new \App\Services\EstimadorEntrega();
        foreach ($venta->detalles as $detalleVenta) {
            foreach ($detalleVenta->asignaciones as $asignacion) {
                if ($asignacion->unidad && in_array($asignacion->estado, ['reservada', 'asignada'])) {
                    $asignacion->unidad->setAttribute('estimacion_entrega', $estimador->calcular($asignacion->unidad));
                }
            }
        }

        $clientes = Cliente::query()
            ->orderBy('nombre')
            ->get();

        $productos = Producto::query()
            ->with('tipo')
            ->where('activo', true)
            ->get([
                'id',
                'codigo',
                'nombre',
                'tipo_id',
            ])
            ->sortBy(fn($producto) => $this->ordenProducto($producto))
            ->values();

        return view(
            'ventas.edit',
            compact('venta', 'clientes', 'productos')
        );
    }

    public function update(Request $request, Venta $venta)
    {
        abort_if($venta->estado === 'anulada', 422, 'No se puede editar una venta anulada.');

        $datos = $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'fecha' => ['required', 'date'],
            'fecha_entrega_pactada' => ['nullable','date'],
            'estado' => ['required', 'in:borrador,confirmada,entregada,anulada'],
            'observaciones' => ['nullable', 'string'],

            'quitar_detalles' => ['nullable', 'array'],
            'quitar_detalles.*' => ['integer', 'min:1', 'distinct'],

            'detalles' => ['nullable', 'array'],
            'detalles.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'detalles.*.precio_unitario' => ['required', 'numeric', 'min:0'],

            'nuevos_productos' => ['nullable', 'array'],
            'nuevos_productos.*.producto_id' => ['required', 'integer'],
            'nuevos_productos.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'nuevos_productos.*.precio_unitario' => ['required', 'numeric', 'min:0'],
        ]);

        abort_if($datos['estado'] === 'anulada',422,'Para anular, usá el botón Anular venta y conservar la liberación e historial.');

        DB::transaction(function () use ($datos, $venta) {
            $venta = Venta::whereKey($venta->id)->lockForUpdate()->firstOrFail();
            abort_if($venta->estado === 'anulada', 422, 'No se puede editar una venta anulada.');

            $idsQuitar = $datos['quitar_detalles'] ?? [];
            $detallesQuitar = $venta->detalles()->whereKey($idsQuitar)->lockForUpdate()->get();
            if ($detallesQuitar->count() !== count($idsQuitar)) {
                throw ValidationException::withMessages(['quitar_detalles' => 'Alguno de los productos seleccionados ya no pertenece a esta venta.']);
            }
            if ($idsQuitar && $venta->detalles()->count() === count($idsQuitar) && empty($datos['nuevos_productos'])) {
                throw ValidationException::withMessages(['quitar_detalles' => 'La venta debe conservar al menos un producto.']);
            }
            foreach ($detallesQuitar as $detalle) {
                if ($detalle->asignaciones()->exists()) {
                    throw ValidationException::withMessages(['quitar_detalles' => 'No se puede quitar un producto con historial de asignación de chasis.']);
                }
                $detalle->delete();
            }
            $venta->update([
                'cliente_id' => $datos['cliente_id'],
                'fecha' => $datos['fecha'],
                'fecha_entrega_pactada' => $datos['fecha_entrega_pactada'] ?? null,
                'estado' => $datos['estado'],
                'observaciones' => $datos['observaciones'] ?? null,
            ]);

            foreach (array_diff_key($datos['detalles'] ?? [], array_flip($idsQuitar)) as $detalleId => $detalleDatos) {
                $detalle = $venta->detalles()
                    ->whereKey($detalleId)
                    ->with('asignaciones')
                    ->firstOrFail();

                $cantidadAsignada = $detalle->asignaciones
                    ->whereIn('estado', ['reservada', 'asignada'])
                    ->count();

                if ((float) $detalleDatos['cantidad'] < $cantidadAsignada) {
                    abort(
                        422,
                        "La cantidad del producto {$detalle->producto?->nombre} no puede ser menor a las unidades asignadas."
                    );
                }

                $cantidad = (float) $detalleDatos['cantidad'];
                $precio = (float) $detalleDatos['precio_unitario'];

                $detalle->update([
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precio,
                    'subtotal' => $cantidad * $precio,
                ]);
            }

            foreach ($datos['nuevos_productos'] ?? [] as $nuevoProducto) {
                $producto = Producto::query()
                    ->whereKey($nuevoProducto['producto_id'])
                    ->where('activo', true)
                    ->firstOrFail();

                $cantidad = (float) $nuevoProducto['cantidad'];
                $precio = (float) $nuevoProducto['precio_unitario'];

                $venta->detalles()->create([
                    'producto_id' => $producto->id,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precio,
                    'subtotal' => $cantidad * $precio,
                ]);
            }

            $venta->update([
                'total' => $venta->detalles()->sum('subtotal'),
            ]);

            $venta->historial()->create([
                'user_id' => $this->usuarioIdValido(),
                'accion' => 'venta_editada',
                'valor_nuevo' => json_encode([
                    'productos_quitados' => $detallesQuitar->pluck('producto_id')->all(),
                    'productos_agregados' => count($datos['nuevos_productos'] ?? []),
                    'total' => $venta->total,
                ]),
            ]);
        });

        return redirect()
            ->route('ventas.show', $venta)
            ->with('success', 'Venta actualizada correctamente.');
    }

    public function anular(Venta $venta)
    {
        if ($venta->estado === 'anulada') {
            return redirect()
                ->route('ventas.show', $venta)
                ->with('success', 'La venta ya estaba anulada.');
        }

        DB::transaction(function () use ($venta) {
            $venta = Venta::whereKey($venta->id)->lockForUpdate()->firstOrFail();
            abort_if($venta->detalles()->whereHas('asignaciones.unidad',fn($q)=>$q->where('estado','entregada'))->exists(),422,'No se puede anular una venta con unidades entregadas.');

            $venta->update([
                'estado' => 'anulada',
            ]);

            VentaAsignacion::query()
                ->whereHas(
                    'detalle',
                    fn($query) => $query->where('venta_id', $venta->id)
                )
                ->whereIn('estado', ['reservada', 'asignada'])
                ->update([
                    'estado' => 'liberada',
                ]);

            $venta->historial()->create([
                'user_id' => $this->usuarioIdValido(),
                'accion' => 'venta_anulada',
                'valor_anterior' => 'activa',
                'valor_nuevo' => 'anulada',
            ]);
        });

        return redirect()
            ->route('ventas.show', $venta)
            ->with('success', 'Venta anulada y unidades liberadas correctamente.');
    }

    private function ordenProducto(?Producto $producto): int
    {
        $tipo = mb_strtolower(
            trim($producto?->tipo?->nombre ?? '')
        );

        return $tipo === 'implemento' ? 0 : 1;
    }

    private function usuarioIdValido(): ?int
    {
        $usuarioId = auth()->id();

        if (
            $usuarioId &&
            DB::table('users')->where('id', $usuarioId)->exists()
        ) {
            return $usuarioId;
        }

        return null;
    }

    /**
     * Stock disponible para la venta: unidades sin venta activa (ni reservada ni asignada) y sin cliente,
     * agrupadas por familia › producto › plan y ubicadas por su entrega estimada (EstimadorEntrega:
     * si la previsión ya pasó, se recalcula desde hoy más el plazo del producto).
     */
    public function stock(Request $request)
    {
        $f = $request->validate([
            'familia_id' => ['nullable', 'integer', 'min:1'],
            'buscar_producto' => ['nullable', 'string', 'max:255'],
            'plan' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'desde' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:2100-12-31'],
            'vista' => ['nullable', 'in:semana,mes'],
        ]);
        $zona = \App\Services\EstimadorEntrega::ZONA;
        $hoy = \Carbon\CarbonImmutable::now($zona)->startOfDay();
        // Las fechas estimadas nunca quedan antes de hoy: por defecto arranca en la semana actual (lunes).
        $desde = !empty($f['desde']) ? \Carbon\CarbonImmutable::parse($f['desde'], $zona) : $hoy->startOfWeek(\Carbon\CarbonInterface::MONDAY);
        $hasta = !empty($f['hasta']) ? \Carbon\CarbonImmutable::parse($f['hasta'], $zona) : $desde->startOfMonth()->addMonthsNoOverflow(3)->endOfMonth();
        if ($hasta->lessThan($desde)) {
            throw ValidationException::withMessages(['hasta' => 'La fecha Hasta debe ser igual o posterior a Desde.']);
        }
        if ($desde->diffInDays($hasta) > 731) {
            throw ValidationException::withMessages(['hasta' => 'El período puede abarcar hasta dos años.']);
        }
        $filtros = ['familia_id' => $f['familia_id'] ?? null, 'buscar_producto' => trim($f['buscar_producto'] ?? ''), 'plan' => $f['plan'] ?? null,
            'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(), 'vista' => $f['vista'] ?? 'semana'];

        $consulta = UnidadProduccion::query()
            ->whereNotIn('estado', ['entregada', 'cancelada'])
            ->whereNull('cliente_id')
            ->whereHas('planProducto.plan', function ($q) use ($filtros) {
                $q->where('estado', '!=', 'cancelado');
                if ($filtros['plan']) $q->where('numero', $filtros['plan']);
            })
            ->whereDoesntHave('asignaciones', fn ($q) => $q->whereIn('estado', ['reservada', 'asignada'])
                ->whereHas('detalle.venta', fn ($v) => $v->where('estado', '!=', 'anulada')));
        if ($filtros['familia_id'] || $filtros['buscar_producto'] !== '') {
            // El catálogo está en la conexión del Cotizador: primero los productos, después las unidades.
            $productos = Producto::query();
            if ($filtros['familia_id']) $productos->where('familia_id', $filtros['familia_id']);
            if ($filtros['buscar_producto'] !== '') {
                $texto = '%'.$filtros['buscar_producto'].'%';
                $productos->where(fn ($q) => $q->where('nombre', 'like', $texto)->orWhere('codigo', 'like', $texto));
            }
            $ids = $productos->pluck('id');
            $consulta->whereHas('planProducto', fn ($q) => $q->whereIn('producto_id', $ids));
        }
        $unidades = $consulta->with(['avances.etapa', 'planProducto.plan.avances.etapa', 'planProducto.producto.familia'])->get();

        // Meses y semanas del período, numeradas como NUM.DE.SEMANA(fecha; 2) de Excel (igual que la matriz de /planes).
        $periodo = app(\App\Services\PlanificacionSemanal::class)->agrupar(collect(), collect(), $filtros['desde'], $filtros['hasta']);
        $columnas = $periodo['columnas'];
        $meses = $periodo['meses'];

        $estimador = new \App\Services\EstimadorEntrega();
        $familias = [];
        $totales = [];
        $total = 0;
        $sumar = function (array &$nodo, string $clave, string $chasis) {
            $nodo['celdas'][$clave] = ($nodo['celdas'][$clave] ?? 0) + 1;
            $nodo['chasis'][$clave][] = $chasis;
            $nodo['total']++;
        };
        foreach ($unidades as $u) {
            $eta = $estimador->calcular($u);
            if ($eta['excluida']) continue;
            if ($eta['inmediata']) {
                $clave = 'ya';
            } elseif (!$eta['fecha']) {
                $clave = 'sin';
            } else {
                $fecha = \Carbon\CarbonImmutable::parse($eta['fecha'], $zona);
                $clave = $fecha->lessThan($desde) ? 'antes'
                    : ($fecha->greaterThan($hasta) ? 'despues' : $fecha->format('Y-m').'-'.\App\Services\PlanificacionSemanal::semana($fecha));
            }
            $linea = $u->planProducto;
            $producto = $linea?->producto;
            $plan = $linea?->plan;
            $chasis = $u->chasis ?: 'Unidad '.$u->id;
            $fid = 'f'.($producto?->familia_id ?? 0);
            $pid = 'p'.($producto?->id ?? 0);
            $lid = 'l'.$linea?->id;
            $familias[$fid] ??= ['nombre' => $producto?->familia?->nombre ?? 'Sin familia', 'celdas' => [], 'chasis' => [], 'total' => 0, 'productos' => []];
            $familias[$fid]['productos'][$pid] ??= ['nombre' => $producto ? trim($producto->nombre).' · '.$producto->codigo : 'Producto no disponible', 'celdas' => [], 'chasis' => [], 'total' => 0, 'planes' => []];
            $familias[$fid]['productos'][$pid]['planes'][$lid] ??= ['numero' => $plan?->numero, 'url' => $plan && $linea ? route('planes.productos.unidades', [$plan, $linea]) : null, 'celdas' => [], 'chasis' => [], 'total' => 0];
            $sumar($familias[$fid], $clave, $chasis);
            $sumar($familias[$fid]['productos'][$pid], $clave, $chasis);
            $sumar($familias[$fid]['productos'][$pid]['planes'][$lid], $clave, $chasis);
            $totales[$clave] = ($totales[$clave] ?? 0) + 1;
            $total++;
        }
        uasort($familias, fn ($a, $b) => strnatcasecmp($a['nombre'], $b['nombre']));
        foreach ($familias as &$familia) {
            uasort($familia['productos'], fn ($a, $b) => strnatcasecmp($a['nombre'], $b['nombre']));
            foreach ($familia['productos'] as &$producto) {
                uasort($producto['planes'], fn ($a, $b) => ($a['numero'] ?? 0) <=> ($b['numero'] ?? 0));
            }
            unset($producto);
        }
        unset($familia);
        // Solo las semanas con unidades (según los filtros); un mes sin ninguna semana con stock no se muestra.
        $meses = collect($meses)->map(function ($mes) use ($totales) {
            $mes['keys'] = array_values(array_filter($mes['keys'], fn ($key) => ($totales[$key] ?? 0) > 0));
            return $mes;
        })->filter(fn ($mes) => $mes['keys'] !== [])->values()->all();
        $familiasFiltro = Familia::query()->orderBy('nombre')->get(['id', 'nombre']);

        return view('ventas.stock', compact('familias', 'columnas', 'meses', 'totales', 'total', 'filtros', 'familiasFiltro'));
    }
}
