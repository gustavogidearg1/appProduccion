@extends('layouts.app')

@section('content')
    <div class="container-fluid py-4">

        <div
            class="d-flex flex-column flex-md-row
                justify-content-between align-items-start
                gap-3 mb-4">

            <div>
                <h1 class="mb-1">Plan de producción #{{ $plan->numero }}</h1>

                <p class="text-muted mb-0">
                    Plan #{{ $plan->numero }} -
                    {{ $planProducto->producto?->nombre ?? 'Producto no disponible' }}
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('planes.index') }}" class="btn btn-outline-secondary">
                    Volver a planes
                </a>
                <a href="{{ route('demoras.index', $plan) }}" class="btn btn-outline-warning">Demoras del plan</a>
                <a href="{{ route('planes.avances', $plan) }}" class="btn btn-success">
                    Avances del plan
                </a>
                <a href="{{ route('planes.informe', $plan) }}" target="_blank" class="btn btn-outline-primary">
                    <i class="bi bi-printer me-1"></i>Informe del plan
                </a>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4"><strong>Estado del plan</strong><div><span class="badge bg-primary">{{ ucfirst(str_replace('_', ' ', $plan->estado)) }}</span></div></div>
                    <div class="col-md-4"><strong>Fecha planificada</strong><div>{{ $plan->fecha_planificada?->format('d/m/Y') ?? '-' }}</div></div>
                    <div class="col-md-4"><strong>Finalización planificada</strong><div>{{ $plan->fecha_fin_planificada?->format('d/m/Y') ?? '-' }}</div></div>
                    <div class="col-12"><strong>Observaciones generales</strong><div style="white-space: pre-line">{{ $plan->observaciones ?: '-' }}</div></div>
                </div>
                @if ($plan->estado !== 'cancelado')
                    <details class="mt-3" id="editar-fechas-plan" @if ($errors->hasAny(['fecha_planificada', 'fecha_fin_planificada'])) open @endif>
                        <summary class="btn btn-sm btn-outline-primary">Editar fechas del plan</summary>
                        <form method="POST" action="{{ route('planes.fechas', $plan) }}" class="border rounded p-3 mt-2">
                            @csrf
                            @method('PUT')
                            @if ($errors->hasAny(['fecha_planificada', 'fecha_fin_planificada']))
                                <div class="alert alert-danger py-2">{{ $errors->first('fecha_planificada') ?: $errors->first('fecha_fin_planificada') }}</div>
                            @endif
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4"><label class="form-label" for="plan-fecha-inicio">Fecha planificada</label>
                                    <input class="form-control" type="date" id="plan-fecha-inicio" name="fecha_planificada" value="{{ old('fecha_planificada', $plan->fecha_planificada?->format('Y-m-d')) }}"></div>
                                <div class="col-md-4"><label class="form-label" for="plan-fecha-fin">Finalización planificada</label>
                                    <input class="form-control" type="date" id="plan-fecha-fin" name="fecha_fin_planificada" value="{{ old('fecha_fin_planificada', $plan->fecha_fin_planificada?->format('Y-m-d')) }}"></div>
                                <div class="col-md-4"><button class="btn btn-primary">Guardar fechas</button></div>
                                <div class="col-12"><div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="correr_etapas" value="1" id="correr-etapas" @checked(old('correr_etapas', true))>
                                    <label class="form-check-label" for="correr-etapas">Correr también las fechas planificadas de las etapas del plan que todavía no empezaron (la misma cantidad de días hábiles que se mueve la fecha planificada).</label>
                                </div></div>
                            </div>
                            <p class="small text-muted mb-0 mt-2">Las fechas reales no se modifican. Las fechas de cada etapa también se pueden ajustar una por una desde «Avances del plan».</p>
                        </form>
                    </details>
                @endif
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-header"><h2 class="h5 mb-0">Productos del plan</h2></div>
            <div class="card-body">
                @if ($plan->planProductos->count() > 1)
                    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Productos del plan">
                        @foreach ($plan->planProductos as $linea)
                            <a href="{{ route('planes.productos.unidades', [$plan, $linea]) }}"
                               class="btn btn-sm {{ $linea->id === $planProducto->id ? 'btn-primary' : 'btn-outline-primary' }}"
                               @if ($linea->id === $planProducto->id) aria-current="page" @endif>
                                {{ $linea->producto?->nombre ?? 'Producto no disponible' }}
                                ({{ $linea->unidades_produccion_count }} unidades)
                            </a>
                        @endforeach
                    </nav>
                @endif
                <div class="row g-3">
                    <div class="col-md-6"><strong>Producto seleccionado</strong><div>{{ $planProducto->producto?->nombre ?? 'Producto no disponible' }}</div></div>
                    <div class="col-md-2"><strong>Código</strong><div>{{ $planProducto->producto?->codigo ?? '-' }}</div></div>
                    <div class="col-md-2"><strong>UE producción</strong><div>{{ $planProducto->producto?->ue_produccion ?? '-' }}</div></div>
                    <div class="col-md-2"><strong>Cantidad planificada</strong><div>{{ number_format((float) $planProducto->cantidad, 2, ',', '.') }}</div></div>
                    <div class="col-12"><strong>Observaciones del producto</strong><div style="white-space: pre-line">{{ $planProducto->observaciones ?: '-' }}</div></div>
                </div>
                @if ($productosCambio !== null)
                    <details class="mt-3" @if ($errors->hasAny(['producto_nuevo_id', 'motivo'])) open @endif>
                        <summary class="btn btn-sm btn-outline-secondary">Cambiar producto</summary>
                        <form method="POST" action="{{ route('planes.productos.cambiar', [$plan, $planProducto]) }}" class="row g-2 mt-1">
                            @csrf @method('PUT')
                            <div class="col-md-6"><label class="form-label" for="producto-nuevo">Producto nuevo *</label>
                                <select class="form-select" id="producto-nuevo" name="producto_nuevo_id" required>
                                    <option value="">Elegí…</option>
                                    @foreach ($productosCambio as $p)<option value="{{ $p->id }}" @selected((string) old('producto_nuevo_id') === (string) $p->id)>{{ $p->nombre }} · {{ $p->codigo }}</option>@endforeach
                                </select>
                                @error('producto_nuevo_id')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6"><label class="form-label" for="motivo-cambio">Motivo *</label>
                                <input class="form-control" id="motivo-cambio" name="motivo" required minlength="5" maxlength="2000" value="{{ old('motivo') }}" placeholder="Ej.: el cliente pidió TA-30 en lugar de TA-35">
                                @error('motivo')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>
                            <p class="small text-muted mb-1">Se mantienen la cantidad, las observaciones y las fechas del plan. El cambio queda registrado con tu nombre y el motivo.</p>
                            <div class="col-12"><button class="btn btn-sm btn-primary">Cambiar producto</button></div>
                        </form>
                    </details>
                @elseif ($planProducto->unidadesProduccion->isNotEmpty())
                    <p class="small text-muted mt-3 mb-0">El producto no se puede cambiar porque ya tiene unidades generadas. Si cambió, anulá el plan y creá uno nuevo.</p>
                @endif
                @if ($cambiosProducto->isNotEmpty())
                    <div class="mt-3">
                        <strong class="small">Cambios de producto</strong>
                        <ul class="small mb-0">
                            @foreach ($cambiosProducto as $c)
                                <li>{{ \Carbon\Carbon::parse($c->created_at)->format('d/m/Y H:i') }} · {{ $c->usuario_nombre }}: de <em>{{ $c->producto_anterior_nombre }}</em> a <em>{{ $c->producto_nuevo_nombre }}</em>. Motivo: {{ $c->motivo }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($planProducto->unidadesProduccion->isEmpty())
                    <form method="POST" action="{{ route('planes.productos.generar-unidades', [$plan, $planProducto]) }}" class="mt-3">
                        @csrf
                        <div class="row g-3 mb-3"><div class="col-md-3"><label class="form-label w-100">Cantidad a generar<input class="form-control" type="number" min="1" max="10000" step="1" name="cantidad" value="{{ old('cantidad',(int)$planProducto->cantidad) }}" required></label></div><div class="col-md-3"><label class="form-label w-100">Chasis inicial (opcional)<input class="form-control" name="chasis_inicial" inputmode="numeric" pattern="[0-9]{1,12}" value="{{ old('chasis_inicial') }}" placeholder="Ej.: 20499"></label></div></div><p class="text-primary" id="rango-generacion" aria-live="polite"></p><p class="small text-muted">Si corregís la cantidad, también se actualizará la cantidad del producto en el plan. Sin chasis inicial, las unidades se generan sin numerar.</p>
                        <button type="submit" class="btn btn-primary">Generar unidades</button>
                    </form>
                    <script>document.addEventListener('DOMContentLoaded',()=>{const out=document.getElementById('rango-generacion');const f=out.closest('form')||out.parentElement.querySelector('form');const inicio=f.querySelector('[name="chasis_inicial"]');const cantidad=f.querySelector('[name="cantidad"]');function mostrar(){const n=Number(cantidad.value);out.textContent=inicio.value && Number.isInteger(n)&&n>0?`${n} unidades: chasis ${inicio.value} a ${String(Number(inicio.value)+n-1).padStart(inicio.value.length,'0')}`:'';}f.addEventListener('input',mostrar);mostrar();});</script>
                @endif
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header">
                <h2 class="h4 mb-0">
                    {{ $planProducto->unidadesProduccion->count() }} unidades
                </h2>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>Chasis</th>
                                <th>Serie</th>
                                <th>Cliente</th>
                                <th>Estado</th>
                                <th>Entrega estimada</th>
                                <th>Color</th>
                                <th>Observaciones</th>
                                <th>Componentes</th>
                                <th>Calidad</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse ($planProducto->unidadesProduccion as $unidad)
                                @php
                                    $asignacionVenta = $unidad->asignaciones->first();
                                    $ventaVinculada = $asignacionVenta?->detalle?->venta;
                                    $cantidadComponentes = $unidad->componentes?->count() ?? 0;

                                    $avanceActual = $unidad->avances
                                        ->where('estado', 'en_proceso')
                                        ->sortBy(fn($avance) => $avance->etapa?->orden ?? 999)
                                        ->first();

                                    $controles = ($unidad->controlesCalidad ?? collect())->whereIn(
                                        'control_calidad_id',
                                        $controlesFamiliaIds,
                                    );

                                    $aprobados = $controles->whereIn('resultado', ['aprobado', 'no_aplica'])->count();

                                    $pendientes = $controles->where('resultado', 'pendiente')->count();

                                    $observados = $controles->whereIn('resultado', ['observado', 'rechazado'])->count();

                                    $estado = str_replace('_', ' ', $unidad->estado);

                                    $nombreEstado = $unidad->estimacion_entrega['excluida'] ? $unidad->estimacion_entrega['texto'] : $unidad->estimacion_entrega['etapa'];
                                @endphp

                                <tr>
                                    <td class="fw-semibold">
                                        {{ $unidad->chasis ?? '-' }}
                                    </td>

                                    <td>
                                        {{ $unidad->serie ?: 'Sin cargar' }}
                                    </td>

                                    <td>
                                        {{ $ventaVinculada ? ($ventaVinculada->cliente?->nombre ?? 'Cliente no disponible') : ($unidad->cliente?->nombre ?? '-') }}
                                        @if ($ventaVinculada)
                                            <div class="small mt-1">
                                                <a href="{{ route('ventas.show', $ventaVinculada) }}">Venta #{{ $ventaVinculada->id }}</a>
                                                <span class="badge bg-success">{{ ucfirst($asignacionVenta->estado) }}</span>
                                            </div>
                                        @endif
                                    </td>

                                    <td>
                                        @if (!$unidad->estimacion_entrega['excluida'] && $unidad->avances->contains(fn ($avance) => $avance->estado === 'completada' && $avance->etapa?->codigo === 'OK_CALIDAD'))
                                            <span class="badge bg-success">OK Calidad</span>
                                        @elseif ($avanceActual?->etapa)
                                            <span class="badge bg-warning text-dark">
                                                {{ $nombreEstado }}
                                            </span>
                                        @elseif ($unidad->estado === 'entregada')
                                            <span class="badge bg-success">
                                                Entregada
                                            </span>
                                        @elseif ($unidad->estado === 'terminada')
                                            <span class="badge bg-primary">
                                                Terminada
                                            </span>
                                        @elseif ($unidad->estado === 'cancelada')
                                            <span class="badge bg-danger">
                                                Cancelada
                                            </span>
                                        @else
                                            <span class="badge bg-secondary">
                                                {{ ucfirst($nombreEstado) }}
                                            </span>
                                            @if (!$unidad->estimacion_entrega['excluida'] && $unidad->estimacion_entrega['origen'] === 'plan')<div class="small text-muted">Etapa del plan</div>@endif
                                        @endif
                                    </td>

                                    <td>
                                        @include('planificacion.estimacion', ['estimacion'=>$unidad->estimacion_entrega])
                                    </td>
                                    <td>
                                        {{ $unidad->color ?? '-' }}
                                    </td>

                                    <td>
                                        {{ $unidad->observaciones ?: '-' }}
                                    </td>

                                    <td>
                                        <a href="{{ route('planes.productos.unidades.componentes.index', [$plan, $planProducto, $unidad]) }}"
                                            class="btn btn-sm btn-primary">
                                            Componentes
                                            <span class="badge bg-light text-dark">
                                                {{ $cantidadComponentes }}
                                            </span>
                                        </a>
                                    </td>

                                    <td>
                                        @if ($controles->count() === 0)
                                            <span class="badge bg-secondary">
                                                Sin controles
                                            </span>
                                        @elseif ($pendientes > 0)
                                            <span class="badge bg-warning text-dark">
                                                Pendientes: {{ $pendientes }}
                                            </span>
                                        @elseif ($observados > 0)
                                            <span class="badge bg-danger">
                                                Observados: {{ $observados }}
                                            </span>
                                        @else
                                            <span class="badge bg-success">
                                                OK: {{ $aprobados }}
                                            </span>
                                        @endif
                                    </td>

                                    <td>
                                        <div class="d-flex flex-wrap gap-1">

                                            <a href="{{ route('planes.productos.unidades.show', [$plan, $planProducto, $unidad]) }}"
                                                class="btn btn-sm btn-outline-dark">
                                                <i class="bi bi-file-earmark-text me-1"></i>
                                                Ficha
                                            </a>

                                            <a href="{{ route('demoras.index', [$plan, 'unidad_id'=>$unidad->id]) }}" class="btn btn-sm btn-outline-warning">Demoras</a>
                                            <a href="{{ route('entregas.index', $unidad) }}" class="btn btn-sm btn-outline-success">Entrega</a>
                                            @if ($unidad->estado !== 'entregada')
                                                <a href="{{ route('planes.productos.unidades.edit', [$plan, $planProducto, $unidad]) }}"
                                                    class="btn btn-sm btn-warning">
                                                    Editar
                                                </a>
                                            @endif

                                            <a href="{{ route('planes.productos.unidades.avances', [$plan, $planProducto, $unidad]) }}"
                                                class="btn btn-sm btn-success">
                                                Avances
                                            </a>

                                            <a href="{{ route('planes.productos.unidades.calidad', [$plan, $planProducto, $unidad]) }}"
                                                class="btn btn-sm btn-success">
                                                Calidad
                                            </a>



                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center py-4 text-muted">
                                        No hay unidades generadas.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                    </table>
                </div>
            </div>
        </div>

    </div>
<details class="border rounded p-3 mt-4 mb-4">
    <summary class="text-muted" style="cursor:pointer">Administración del plan</summary>
    <div class="mt-3">
        <a href="{{ route('planes.estado.index', $plan) }}" class="btn btn-sm btn-outline-secondary">{{ $plan->estado === 'cancelado' ? 'Reactivar plan / historial' : 'Anular plan / historial' }}</a>
    </div>
</details>
@endsection
