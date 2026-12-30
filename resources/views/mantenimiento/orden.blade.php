@extends('layouts.app')
@section('content')
@php
    $M = \App\Http\Controllers\MantenimientoController::class;
    $dtl = fn ($v) => $v ? substr(str_replace(' ', 'T', (string) $v), 0, 16) : '';
    $activos = $repuestos->whereNull('anulado_en');
    $paradaSinFin = $o->equipo_parado && !$o->parada_fin;
    $estadoClase = ['pendiente' => 'bg-warning text-dark', 'en_proceso' => 'bg-primary', 'finalizada' => 'bg-success', 'anulada' => 'bg-secondary'][$o->estado] ?? 'bg-secondary';
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <h1 class="mb-2">OT #{{ $o->id }} · {{ $o->titulo }}</h1>
    <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.ordenes.informe', $o->id) }}" target="_blank" rel="noopener">Informe para imprimir</a>
</div>
@include('mantenimiento.nav')

{{-- Resumen --}}
<div class="card card-body mb-3">
    <p class="mb-2">
        <span class="badge {{ $estadoClase }}">{{ str_replace('_', ' ', $o->estado) }}</span>
        · {{ $o->tipo ? $M::TIPOS_ORDEN[$o->tipo] ?? $o->tipo : 'Tipo: sin dato' }}
        · Prioridad {{ $o->prioridad }}
        · @if($m)<a href="{{ route('mantenimiento.maquinas.ver', $m->id) }}">{{ $m->numero }} · {{ $m->nombre }}</a>@else General de planta @endif
    </p>
    <p style="white-space:pre-wrap">{{ $o->descripcion }}</p>
    <p class="mb-1">Registró: {{ $o->autor_nombre }} · Responsable: {{ $o->responsable_nombre ?: 'Sin asignar' }}</p>
    <p class="mb-0">Compromiso: {{ $o->fecha_compromiso ?: 'Sin definir' }} · Inicio real: {{ $o->fecha_inicio ?: '—' }} · Fin real: {{ $o->fecha_fin ?: '—' }}</p>
</div>
@if($m && $m->bloqueo)
    <div class="alert alert-danger">
        El equipo está <strong>{{ $m->bloqueo === 'frenada' ? 'frenado' : 'en reparación' }}</strong> desde {{ substr((string) $m->bloqueo_desde, 0, 16) }}.
        Volver a habilitarlo es una decisión aparte: se toma en la <a href="{{ route('mantenimiento.maquinas.ver', $m->id) }}">ficha del equipo</a>.
    </div>
@endif

<div class="row g-2 mb-3">
    <div class="col-4"><div class="card card-body h-100 p-2 p-md-3">
        <span class="text-body-secondary small">Parada del equipo</span>
        <strong class="fs-5">
            @if($o->equipo_parado === null) Sin dato
            @elseif(!$o->equipo_parado) Sin parada
            @else {{ number_format($paradaHoras, 1, ',', '.') }} h @endif
        </strong>
        @if($paradaSinFin)<span class="text-danger small">Sigue parado</span>@endif
    </div></div>
    <div class="col-4"><div class="card card-body h-100 p-2 p-md-3">
        <span class="text-body-secondary small">Horas-hombre</span>
        <strong class="fs-5">{{ number_format($horasHombre, 1, ',', '.') }} h</strong>
        <span class="small text-body-secondary d-none d-md-block">Suma de las intervenciones</span>
    </div></div>
    <div class="col-4"><div class="card card-body h-100 p-2 p-md-3">
        <span class="text-body-secondary small">Repuestos</span>
        <strong class="fs-5">{{ $activos->count() }}</strong>
        <span class="small text-body-secondary d-none d-md-block">{{ $activos->count() === 1 ? 'ítem cargado' : 'ítems cargados' }}</span>
    </div></div>
</div>

{{-- Parada del equipo --}}
<div class="card card-body mb-3">
    <h2 class="h5">Parada del equipo</h2>
    @if($o->equipo_parado === null)
        <p class="text-body-secondary mb-2">Sin dato: todavía no se indicó si el equipo quedó parado.</p>
    @elseif(!$o->equipo_parado)
        <p class="mb-2">El equipo no quedó parado por esta falla.</p>
    @else
        <p class="mb-2">Parado desde <strong>{{ substr($o->parada_inicio, 0, 16) }}</strong>
            @if($o->parada_fin) hasta <strong>{{ substr($o->parada_fin, 0, 16) }}</strong> · {{ number_format($paradaHoras, 1, ',', '.') }} h
            @else · <span class="text-danger">sigue parado ({{ number_format($paradaHoras, 1, ',', '.') }} h hasta ahora)</span>@endif
        </p>
    @endif
    @if($trabajar)
        <details @if($errors->hasAny(['parada_inicio', 'equipo_parado'])) open @endif>
            <summary>{{ $o->equipo_parado === null ? 'Indicar si el equipo quedó parado' : 'Corregir la parada' }}</summary>
            <form method="post" action="{{ route('mantenimiento.ordenes.parada', $o->id) }}" class="row g-2 mt-2">
                @csrf<input type="hidden" name="version" value="{{ $o->version }}">
                <div class="col-12">
                    @php($paradoSel = (string) old('equipo_parado', $o->equipo_parado === null ? ($m && $m->bloqueo ? '1' : '') : (int) $o->equipo_parado))
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="equipo_parado" id="parado-si" value="1" required @checked($paradoSel === '1')><label class="form-check-label" for="parado-si">Sí, quedó parado</label></div>
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="equipo_parado" id="parado-no" value="0" @checked($paradoSel === '0')><label class="form-check-label" for="parado-no">No, siguió funcionando</label></div>
                </div>
                <div class="col-md-4"><label class="form-label" for="parada_inicio">Desde</label><input class="form-control" type="datetime-local" id="parada_inicio" name="parada_inicio" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('parada_inicio', $dtl($o->parada_inicio ?: ($m && $m->bloqueo ? $m->bloqueo_desde : null))) }}">
                    @if(!$o->parada_inicio && $m && $m->bloqueo)<small class="text-body-secondary">Propuesto: cuando se frenó el equipo. Corregilo si no es así.</small>@endif</div>
                <div class="col-md-4"><label class="form-label" for="parada_fin">Hasta (vacío si sigue parado)</label><input class="form-control" type="datetime-local" id="parada_fin" name="parada_fin" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('parada_fin', $dtl($o->parada_fin)) }}"></div>
                <div class="col-md-4"><label class="form-label" for="parada_detalle">Comentario (opcional)</label><input class="form-control" id="parada_detalle" name="detalle" maxlength="2000"></div>
                <div class="col-12"><button class="btn btn-outline-primary">Guardar parada</button></div>
            </form>
        </details>
    @endif
</div>

{{-- Repuestos --}}
<div class="card card-body mb-3">
    <h2 class="h5">Repuestos usados</h2>
    @if($repuestos->isEmpty())
        <p class="text-body-secondary">Sin repuestos cargados.</p>
    @else
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th class="d-none d-md-table-cell">Fecha</th><th class="d-none d-md-table-cell">Código</th><th>Repuesto</th><th class="text-end">Cantidad</th><th class="d-none d-md-table-cell">Cargó</th><th></th></tr></thead>
            <tbody>
            @foreach($repuestos as $r)
                <tr @class(['text-body-secondary' => $r->anulado_en])>
                    <td class="d-none d-md-table-cell">{{ $r->fecha }}</td>
                    <td class="d-none d-md-table-cell">{{ $r->codigo ?: '—' }}</td>
                    <td>@if($r->anulado_en)<s>{{ $r->descripcion }}</s><br><small>Quitado por {{ $r->anulado_nombre }}: {{ $r->anulado_motivo }}</small>@else{{ $r->descripcion }}@endif</td>
                    <td class="text-end">{{ rtrim(rtrim(number_format((float) $r->cantidad, 2, ',', '.'), '0'), ',') }} {{ $M::UNIDADES[$r->unidad] ?? $r->unidad }}</td>
                    <td class="d-none d-md-table-cell">{{ $r->autor_nombre }}</td>
                    <td>@if($trabajar && !$r->anulado_en)
                        <details><summary class="small">Quitar</summary>
                            <form method="post" action="{{ route('mantenimiento.ordenes.repuestos.quitar', [$o->id, $r->id]) }}" class="d-flex gap-1 mt-1">@csrf
                                <input class="form-control form-control-sm" name="motivo" required minlength="3" placeholder="Motivo"><button class="btn btn-sm btn-outline-danger">Quitar</button>
                            </form>
                        </details>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
    @if($trabajar)
        <form method="post" action="{{ route('mantenimiento.ordenes.repuestos', $o->id) }}" class="row g-2 align-items-end">@csrf
            <div class="col-md-5"><label class="form-label" for="rep_desc">Repuesto *</label><input class="form-control" id="rep_desc" name="descripcion" maxlength="255" required value="{{ old('descripcion') }}" placeholder="Ej.: rodamiento 6204"></div>
            <div class="col-md-2"><label class="form-label" for="rep_cod">Código (opcional)</label><input class="form-control" id="rep_cod" name="codigo" maxlength="60" value="{{ old('codigo') }}"></div>
            <div class="col-4 col-md-1"><label class="form-label" for="rep_cant">Cantidad *</label><input class="form-control" id="rep_cant" type="number" name="cantidad" min="0.01" step="0.01" required value="{{ old('cantidad', 1) }}"></div>
            <div class="col-4 col-md-2"><label class="form-label" for="rep_uni">Unidad</label><select class="form-select" id="rep_uni" name="unidad">@foreach($M::UNIDADES as $k => $v)<option value="{{ $k }}" @selected(old('unidad', 'u') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-4 col-md-2"><label class="form-label" for="rep_fecha">Fecha</label><input class="form-control" id="rep_fecha" type="date" name="fecha" max="{{ today()->toDateString() }}" value="{{ old('fecha', today()->toDateString()) }}" required></div>
            <div class="col-12"><button class="btn btn-outline-primary">Agregar repuesto</button></div>
        </form>
    @endif
</div>

{{-- Servicios de proveedores externos --}}
@if($servicios->isNotEmpty() || $proveedores !== null)
<div class="card card-body mb-3">
    <h2 class="h5"><i class="bi bi-truck"></i> Trabajo de proveedores externos</h2>
    @forelse($servicios as $s)
        <div @class(['border rounded p-2 mb-2', 'text-body-secondary' => $s->anulado_en])>
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <strong>@if($s->anulado_en)<s>{{ $s->proveedor_nombre }}</s>@else{{ $s->proveedor_nombre }}@endif</strong>
                    <span class="text-body-secondary small">· {{ \Carbon\Carbon::parse($s->fecha)->format('d/m/Y') }} · cargó {{ $s->autor_nombre }}</span>
                    <p class="mb-1" style="white-space:pre-wrap">{{ $s->trabajo }}</p>
                    <div class="small">
                        @if($s->remito)Remito / informe: {{ $s->remito }}@endif
                        @if($s->archivo_ruta)@if($s->remito) · @endif<a href="{{ route('mantenimiento.ordenes.servicios.archivo', [$o->id, $s->id]) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark"></i> {{ $s->archivo_nombre }}</a>@endif
                    </div>
                    @if($s->salio_el)
                        <div class="small">Fuera de planta: desde el {{ \Carbon\Carbon::parse($s->salio_el)->format('d/m/Y') }}
                            @if($s->volvio_el) hasta el {{ \Carbon\Carbon::parse($s->volvio_el)->format('d/m/Y') }} ({{ \Carbon\Carbon::parse($s->salio_el)->diffInDays(\Carbon\Carbon::parse($s->volvio_el)) }} días)
                            @else <span class="text-warning-emphasis fw-semibold">· todavía no volvió</span>@endif</div>
                    @endif
                    @if($s->anulado_en)<small>Quitado por {{ $s->anulado_nombre }}: {{ $s->anulado_motivo }}</small>@endif
                </div>
                @if($trabajar && !$s->anulado_en)
                <div class="d-flex flex-column gap-1">
                    @if($s->salio_el && !$s->volvio_el)
                    <details><summary class="small">Registrar vuelta</summary>
                        <form method="post" action="{{ route('mantenimiento.ordenes.servicios.vuelta', [$o->id, $s->id]) }}" class="d-flex gap-1 mt-1">@csrf
                            <input class="form-control form-control-sm" type="date" name="volvio_el" required min="{{ $s->salio_el }}" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Volvió el"><button class="btn btn-sm btn-outline-primary">Guardar</button>
                        </form>
                    </details>
                    @endif
                    <details><summary class="small">Quitar</summary>
                        <form method="post" action="{{ route('mantenimiento.ordenes.servicios.quitar', [$o->id, $s->id]) }}" class="d-flex gap-1 mt-1">@csrf
                            <input class="form-control form-control-sm" name="motivo" required minlength="3" placeholder="Motivo"><button class="btn btn-sm btn-outline-danger">Quitar</button>
                        </form>
                    </details>
                </div>
                @endif
            </div>
        </div>
    @empty
        <p class="text-body-secondary">Ningún proveedor externo trabajó en esta orden.</p>
    @endforelse
    @if($proveedores !== null)
        @if($proveedores->isEmpty())
            <p class="small mb-0">Para cargar un servicio externo primero tiene que estar el proveedor en
                @if(auth()->user()?->puedeVerRuta('proveedores.create'))<a href="{{ route('proveedores.create') }}">ABM › Proveedores</a>@else ABM › Proveedores (pedíselo a Mantenimiento)@endif.</p>
        @else
        <details class="mt-1" @if($errors->hasAny(['proveedor_id', 'trabajo', 'remito', 'archivo', 'salio_el', 'volvio_el'])) open @endif>
            <summary class="btn btn-outline-primary btn-sm"><i class="bi bi-plus-lg"></i> Agregar trabajo de un proveedor</summary>
            <form method="post" action="{{ route('mantenimiento.ordenes.servicios', $o->id) }}" enctype="multipart/form-data" class="row g-2 mt-1">@csrf
                <div class="col-md-6"><label class="form-label" for="srv_prov">Proveedor *</label>
                    <select class="form-select" id="srv_prov" name="proveedor_id" required><option value="">Elegí…</option>
                        @foreach($proveedores as $p)<option value="{{ $p->id }}" @selected((string) old('proveedor_id') === (string) $p->id)>{{ $p->nombre }}{{ $p->rubro ? ' · '.$p->rubro : '' }}</option>@endforeach
                    </select>
                    @if(auth()->user()?->puedeVerRuta('proveedores.create'))<a class="small" href="{{ route('proveedores.create') }}" target="_blank" rel="noopener">+ Cargar un proveedor nuevo</a>@endif
                </div>
                <div class="col-6 col-md-3"><label class="form-label" for="srv_fecha">Fecha del trabajo *</label><input class="form-control" id="srv_fecha" type="date" name="fecha" required max="{{ today()->toDateString() }}" value="{{ old('fecha', today()->toDateString()) }}"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="srv_remito">Remito / N° de informe</label><input class="form-control" id="srv_remito" name="remito" maxlength="60" value="{{ old('remito') }}"></div>
                <div class="col-12"><label class="form-label" for="srv_trabajo">Qué hizo el proveedor *</label><textarea class="form-control" id="srv_trabajo" name="trabajo" rows="2" required minlength="3" maxlength="5000" placeholder="Ej.: cambió rodamientos y retenes del cabezal">{{ old('trabajo') }}</textarea></div>
                <div class="col-md-6"><label class="form-label" for="srv_archivo">Informe del proveedor (PDF o foto)</label><input class="form-control" id="srv_archivo" type="file" name="archivo" accept=".pdf,image/*"><small class="text-body-secondary">Queda en la orden y en el historial del equipo.</small></div>
                <div class="col-md-6 align-self-center"><input type="hidden" name="fuera_planta" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" id="srv_fuera" name="fuera_planta" value="1" @checked(old('fuera_planta')) data-srv-fuera><label class="form-check-label" for="srv_fuera">El equipo o la pieza salió de la planta (se reparó en el taller del proveedor)</label></div></div>
                <div class="col-6 col-md-3" data-srv-fechas @if(!old('fuera_planta')) hidden @endif><label class="form-label" for="srv_salio">Salió el *</label><input class="form-control" id="srv_salio" type="date" name="salio_el" max="{{ today()->toDateString() }}" value="{{ old('salio_el') }}"></div>
                <div class="col-6 col-md-3" data-srv-fechas @if(!old('fuera_planta')) hidden @endif><label class="form-label" for="srv_volvio">Volvió el</label><input class="form-control" id="srv_volvio" type="date" name="volvio_el" max="{{ today()->toDateString() }}" value="{{ old('volvio_el') }}"><small class="text-body-secondary">Si todavía no volvió, dejalo vacío.</small></div>
                <div class="col-12"><button class="btn btn-outline-primary">Agregar trabajo del proveedor</button></div>
            </form>
        </details>
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const c = document.querySelector('[data-srv-fuera]'); if (!c) return;
            const f = () => document.querySelectorAll('[data-srv-fechas]').forEach(d => { d.hidden = !c.checked; d.querySelector('input').disabled = !c.checked; d.querySelector('#srv_salio')?.toggleAttribute('required', c.checked); });
            c.addEventListener('change', f); f();
        });
        </script>
        @endif
    @endif
</div>
@endif

{{-- Causa y solución --}}
@if($o->causa_categoria || $o->solucion)
<div class="card card-body mb-3">
    <h2 class="h5">Causa y solución</h2>
    <p class="mb-1"><strong>Causa:</strong> {{ $M::CAUSAS[$o->causa_categoria] ?? 'Sin dato' }}@if($o->causa_detalle) · {{ $o->causa_detalle }}@endif</p>
    <p class="mb-1" style="white-space:pre-wrap"><strong>Trabajo realizado:</strong> {{ $o->solucion ?: 'Sin dato' }}</p>
    <p class="mb-0" style="white-space:pre-wrap"><strong>Para que no se repita:</strong> {{ $o->accion_preventiva ?: '—' }}</p>
</div>
@endif

{{-- Liberación --}}
<div class="card card-body mb-3"><h2 class="h5">Prueba de funcionamiento y liberación</h2>
@if($o->estado_liberacion === 'pendiente')<p class="text-warning fw-bold">Trabajo finalizado · pendiente de prueba y liberación por Mantenimiento o un administrador.</p>
@elseif($o->estado_liberacion === 'liberada')<p class="text-success fw-bold">Equipo / trabajo liberado</p>
@elseif($o->estado_liberacion === 'rechazada')<p class="text-danger fw-bold">Prueba no satisfactoria · devuelto a reparación</p>
@else<p class="text-muted">Sin liberación registrada. Para trabajos anteriores a esta mejora no se presume una verificación.</p>@endif
@if($o->prueba_funcionamiento)<p style="white-space:pre-wrap">{{ $o->prueba_funcionamiento }}</p><p>Registró: {{ $o->liberado_nombre }} · Fecha: {{ $o->liberado_en }}</p>@endif
<p class="small text-muted mb-0">Esta liberación registra la conformidad del trabajo. La disponibilidad general de la máquina se administra en su ficha.</p></div>

{{-- Seguimiento --}}
@if($editar)
<details class="card p-3 mb-3" open><summary>Registrar seguimiento</summary>
<form method="post" enctype="multipart/form-data" class="mt-3" action="{{ route('mantenimiento.ordenes.actualizar', $o->id) }}">@csrf<input type="hidden" name="version" value="{{ $o->version }}">
<div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="mant-accion">Acción</label><select id="mant-accion" name="accion" class="form-select"><option value="nota">Agregar nota</option>
        @if(in_array($o->estado, ['pendiente', 'en_proceso']))
            @if($gestionar)<option value="planificar">Asignar responsable / compromiso</option>@endif
            @if($o->estado === 'pendiente')<option value="iniciar">Iniciar trabajo</option>@else<option value="finalizar" @selected(old('accion') === 'finalizar')>Trabajo realizado · cerrar y enviar a liberación</option>@endif
            @if($gestionar)<option value="anular">Anular hallazgo / orden</option>@endif
        @else
            @if($gestionar && $o->estado_liberacion === 'pendiente')<option value="liberar">Prueba satisfactoria · liberar</option><option value="rechazar">Prueba no satisfactoria · volver a reparación</option>@endif
            @if($gestionar)<option value="reabrir">Reabrir orden</option>@endif
        @endif
    </select></div>
    <div class="col-md-6"><label class="form-label" for="mant-fecha">Fecha real de la acción</label><input id="mant-fecha" class="form-control" name="fecha" type="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></div>
    <div class="col-12" id="mant-prueba" hidden><label class="form-label">Prueba de funcionamiento y resultado *</label><textarea name="prueba_funcionamiento" class="form-control" maxlength="10000" rows="3" placeholder="Indicá condiciones de prueba, mediciones, criterios de aceptación y resultado.">{{ old('prueba_funcionamiento') }}</textarea></div>
    <div class="col-12"><label class="form-label" id="mant-detalle-label" for="mant-detalle" data-normal="Detalle del trabajo / motivo *" data-cierre="Trabajo realizado (cómo se solucionó) *">Detalle del trabajo / motivo *</label><textarea id="mant-detalle" class="form-control" name="detalle" required minlength="3" rows="3">{{ old('detalle') }}</textarea></div>
    <div class="col-12" id="mant-cierre" hidden>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="causa_categoria">Causa de la falla *</label><select class="form-select" id="causa_categoria" name="causa_categoria"><option value="">Elegí la causa…</option>@foreach($M::CAUSAS as $k => $v)<option value="{{ $k }}" @selected(old('causa_categoria', $o->causa_categoria) === $k)>{{ $v }}</option>@endforeach</select><small class="text-body-secondary">Si no se sabe, elegí «Sin determinar»: no se inventa.</small></div>
            <div class="col-md-6"><label class="form-label" for="causa_detalle">Qué la provocó (opcional)</label><input class="form-control" id="causa_detalle" name="causa_detalle" maxlength="5000" value="{{ old('causa_detalle', $o->causa_detalle) }}"></div>
            <div class="col-md-6"><label class="form-label" for="accion_preventiva">Qué hacer para que no se repita (opcional)</label><textarea class="form-control" id="accion_preventiva" name="accion_preventiva" maxlength="5000" rows="2">{{ old('accion_preventiva', $o->accion_preventiva) }}</textarea></div>
            @if($paradaSinFin)<div class="col-md-6"><label class="form-label" for="cierre_parada_fin">El equipo volvió a funcionar el *</label><input class="form-control" type="datetime-local" id="cierre_parada_fin" name="parada_fin" min="{{ $dtl($o->parada_inicio) }}" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('parada_fin') }}"><small class="text-body-secondary">Figura parado desde {{ substr($o->parada_inicio, 0, 16) }}.</small></div>@endif
        </div>
    </div>
    <div class="col-md-6">@include('mantenimiento.usuario')</div>
    <div class="col-md-6"><label class="form-label">Compromiso (al planificar)</label><input class="form-control" name="fecha_compromiso" type="date" value="{{ $o->fecha_compromiso }}"></div>
    <div class="col-md-6"><label class="form-label" for="mant-horas">Horas-hombre de esta intervención</label><input id="mant-horas" class="form-control" type="number" step="0.01" min="0" name="horas"><small class="text-body-secondary">Si trabajaron 2 personas 3 horas, son 6.</small></div>
    <div class="col-md-6"><label class="form-label">Fotos (opcionales, hasta 10 de 5 MB)</label><input class="form-control" type="file" name="fotos[]" multiple accept="image/jpeg,image/png,image/webp"><small>Al cerrar se guardan como reparación terminada. En las demás acciones, como estado inicial.</small></div>
</div>
<p class="small text-body-secondary mt-2 mb-0">Los repuestos se cargan en el bloque «Repuestos usados».</p>
<button class="btn btn-success mt-3">Guardar seguimiento</button></form></details>
@else<p>Solo consulta. Mantenimiento y administradores pueden gestionar la orden.</p>@endif

@if($gestionar && $o->estado !== 'anulada')
<details class="card p-3 mb-3"><summary>Editar hallazgo</summary><form method="post" action="{{ route('mantenimiento.ordenes.actualizar', $o->id) }}">@csrf<input type="hidden" name="version" value="{{ $o->version }}"><input type="hidden" name="accion" value="editar"><input type="hidden" name="fecha" value="{{ today()->toDateString() }}">
<label class="form-label">Título *</label><input required name="titulo" class="form-control" value="{{ old('titulo', $o->titulo) }}">
<label class="form-label mt-2">Descripción *</label><textarea required class="form-control" name="descripcion">{{ old('descripcion', $o->descripcion) }}</textarea>
<div class="row g-2 mt-1"><div class="col-md-6"><label class="form-label">Tipo de trabajo</label><select class="form-select" name="tipo"><option value="">Sin dato</option>@foreach($M::TIPOS_ORDEN as $k => $v)<option value="{{ $k }}" @selected(old('tipo', $o->tipo) === $k)>{{ $v }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label">Prioridad *</label><select class="form-select" name="prioridad">@foreach(['alta', 'media', 'baja'] as $p)<option @selected($o->prioridad === $p)>{{ $p }}</option>@endforeach</select></div></div>
<label class="form-label mt-2">Motivo del cambio *</label><textarea required minlength="3" name="detalle" class="form-control">{{ old('detalle') }}</textarea><button class="btn btn-primary mt-2">Guardar edición</button></form></details>
@endif

@foreach(['inicio' => 'Estado inicial', 'final' => 'Reparación terminada'] as $tipo => $titulo)<div class="card card-body mb-3"><h2 class="h5">Fotos · {{ $titulo }}</h2><div class="d-flex flex-wrap gap-2">@forelse($fotos->where('tipo', $tipo) as $f)<a href="{{ route('mantenimiento.ordenes.foto', [$o->id, $f->id]) }}" target="_blank" rel="noopener"><img src="{{ route('mantenimiento.ordenes.foto', [$o->id, $f->id]) }}" alt="{{ $titulo }}" style="width:140px;height:110px;object-fit:cover" loading="lazy"></a>@empty<p class="text-muted">Sin fotos.</p>@endforelse</div></div>@endforeach
@if($editar)@include('mantenimiento.usuario-modal')@endif

<h2 class="h4">Historial</h2>
@foreach($movimientos as $v)
    <div class="card card-body mb-2"><strong>{{ $v->fecha }} · {{ str_replace('_', ' ', $v->accion) }} · {{ $v->autor_nombre }}</strong><p class="mb-1" style="white-space:pre-wrap">{{ $v->detalle }}</p>
        @if($v->repuestos || $v->horas !== null)<small>@if($v->repuestos)Repuestos: {{ $v->repuestos }} · @endif Horas-hombre: {{ $v->horas ?? '—' }}</small>@endif</div>
@endforeach
<script>
document.addEventListener('DOMContentLoaded', () => {
    const a = document.getElementById('mant-accion'); if (!a) return;
    const prueba = document.getElementById('mant-prueba'), cierre = document.getElementById('mant-cierre'), etiqueta = document.getElementById('mant-detalle-label');
    const actualizar = () => {
        prueba.hidden = !['liberar', 'rechazar'].includes(a.value);
        prueba.querySelector('textarea').disabled = prueba.hidden; prueba.querySelector('textarea').required = !prueba.hidden;
        const cerrar = a.value === 'finalizar';
        cierre.hidden = !cerrar;
        cierre.querySelectorAll('input,select,textarea').forEach(el => el.disabled = !cerrar);
        cierre.querySelector('#causa_categoria').required = cerrar;
        const fin = cierre.querySelector('#cierre_parada_fin'); if (fin) fin.required = cerrar;
        etiqueta.textContent = cerrar ? etiqueta.dataset.cierre : etiqueta.dataset.normal;
    };
    a.addEventListener('change', actualizar); actualizar();
});
</script>
@endsection
