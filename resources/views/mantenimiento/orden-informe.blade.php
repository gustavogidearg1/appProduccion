@php($M = \App\Http\Controllers\MantenimientoController::class)
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>OT-{{ $o->id }} · {{ $o->titulo }}</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111827;font-size:13px}
.hoja{max-width:800px;margin:0 auto;padding:20px}
.barra{display:flex;gap:10px;margin-bottom:16px}
.barra button,.barra a{font:inherit;font-size:15px;padding:8px 14px;border-radius:8px;border:1px solid #9CA3AF;background:#fff;color:#111827;text-decoration:none;cursor:pointer}
.barra button{background:#1D4ED8;color:#fff;border-color:#1D4ED8}
h1{font-size:20px;margin:0 0 4px}h2{font-size:15px;margin:16px 0 4px}
.sub{color:#374151;margin:0 0 12px}
table{width:100%;border-collapse:collapse;margin:6px 0}
th,td{border:1px solid #9CA3AF;padding:5px 7px;text-align:left;vertical-align:top}
th{background:#F3F4F6}
.datos td:first-child{width:28%;font-weight:600;background:#F9FAFB}
.pre{white-space:pre-wrap}.num{text-align:right}.tachado{text-decoration:line-through;color:#6B7280}
.pie{margin-top:16px;border-top:1px solid #9CA3AF;padding-top:8px;color:#374151}
@media print{.barra{display:none}.hoja{padding:0}@page{size:A4;margin:14mm}}
</style>
</head>
<body>
<div class="hoja">
<div class="barra"><button type="button" onclick="window.print()">Imprimir</button><a href="{{ route('mantenimiento.ordenes.ver', $o->id) }}">Volver a la orden</a></div>
<h1>Orden de trabajo OT-{{ $o->id }}</h1>
<p class="sub">{{ $o->titulo }}</p>

<table class="datos">
<tr><td>Equipo</td><td>{{ $m ? $m->numero.' · '.$m->nombre : 'General de planta' }}</td></tr>
<tr><td>Tipo · prioridad</td><td>{{ $o->tipo ? $M::TIPOS_ORDEN[$o->tipo] ?? $o->tipo : 'Tipo sin dato' }} · {{ $o->prioridad }}</td></tr>
<tr><td>Estado</td><td>{{ str_replace('_', ' ', $o->estado) }}@if($o->estado_liberacion) · liberación {{ $o->estado_liberacion }}@endif</td></tr>
<tr><td>Registró · responsable</td><td>{{ $o->autor_nombre }} · {{ $o->responsable_nombre ?: 'Sin asignar' }}</td></tr>
<tr><td>Fechas</td><td>Alta {{ substr((string) $o->created_at, 0, 10) }} · Compromiso {{ $o->fecha_compromiso ?: 'sin definir' }} · Inicio {{ $o->fecha_inicio ?: '—' }} · Fin {{ $o->fecha_fin ?: '—' }}</td></tr>
<tr><td>Parada del equipo</td><td>
    @if($o->equipo_parado === null) sin dato
    @elseif(!$o->equipo_parado) sin parada
    @else desde {{ substr($o->parada_inicio, 0, 16) }} {{ $o->parada_fin ? 'hasta '.substr($o->parada_fin, 0, 16) : '(sigue parado)' }} · {{ number_format($paradaHoras, 1, ',', '.') }} h @endif
</td></tr>
<tr><td>Horas-hombre</td><td>{{ number_format($horasHombre, 1, ',', '.') }} h</td></tr>
</table>

<h2>Falla informada</h2>
<p class="pre">{{ $o->descripcion }}</p>

<h2>Causa y solución</h2>
<table class="datos">
<tr><td>Causa</td><td>{{ $M::CAUSAS[$o->causa_categoria] ?? 'sin dato' }}@if($o->causa_detalle) · {{ $o->causa_detalle }}@endif</td></tr>
<tr><td>Trabajo realizado</td><td class="pre">{{ $o->solucion ?: 'sin dato' }}</td></tr>
<tr><td>Para que no se repita</td><td class="pre">{{ $o->accion_preventiva ?: '—' }}</td></tr>
<tr><td>Prueba y liberación</td><td class="pre">{{ $o->prueba_funcionamiento ? $o->prueba_funcionamiento.' ('.$o->liberado_nombre.', '.$o->liberado_en.')' : 'sin registrar' }}</td></tr>
</table>

<h2>Repuestos</h2>
@if($repuestos->isEmpty())<p>Sin repuestos cargados.</p>@else
<table>
<tr><th>Fecha</th><th>Código</th><th>Repuesto</th><th class="num">Cantidad</th><th>Cargó</th></tr>
@foreach($repuestos as $r)
<tr @class(['tachado' => $r->anulado_en])><td>{{ $r->fecha }}</td><td>{{ $r->codigo ?: '—' }}</td><td>{{ $r->descripcion }}@if($r->anulado_en) (quitado: {{ $r->anulado_motivo }})@endif</td><td class="num">{{ rtrim(rtrim(number_format((float) $r->cantidad, 2, ',', '.'), '0'), ',') }} {{ $M::UNIDADES[$r->unidad] ?? $r->unidad }}</td><td>{{ $r->autor_nombre }}</td></tr>
@endforeach
</table>@endif

@if($servicios->isNotEmpty())
<h2>Proveedores externos</h2>
<table>
<tr><th>Fecha</th><th>Proveedor</th><th>Qué hizo</th><th>Remito / informe</th><th>Fuera de planta</th></tr>
@foreach($servicios as $s)
<tr @class(['tachado' => $s->anulado_en])><td>{{ \Carbon\Carbon::parse($s->fecha)->format('d/m/Y') }}</td><td>{{ $s->proveedor_nombre }}</td><td class="pre">{{ $s->trabajo }}@if($s->anulado_en) (quitado: {{ $s->anulado_motivo }})@endif</td><td>{{ $s->remito ?: '—' }}{{ $s->archivo_nombre ? ' · '.$s->archivo_nombre : '' }}</td>
<td>@if($s->salio_el){{ \Carbon\Carbon::parse($s->salio_el)->format('d/m/Y') }}{{ $s->volvio_el ? ' al '.\Carbon\Carbon::parse($s->volvio_el)->format('d/m/Y') : ', sin volver todavía' }}@else — @endif</td></tr>
@endforeach
</table>
@endif

<h2>Historial</h2>
<table>
<tr><th>Fecha</th><th>Acción</th><th>Detalle</th><th class="num">Horas</th><th>Quién</th></tr>
@foreach($movimientos->sortBy('id') as $v)
<tr><td>{{ $v->fecha }}</td><td>{{ str_replace('_', ' ', $v->accion) }}</td><td class="pre">{{ $v->detalle }}@if($v->repuestos)
Repuestos: {{ $v->repuestos }}@endif</td><td class="num">{{ $v->horas ?? '' }}</td><td>{{ $v->autor_nombre }}</td></tr>
@endforeach
</table>

<p class="pie">Impreso el {{ now()->format('Y-m-d H:i') }} por {{ auth()->user()->name }}.</p>
</div>
</body>
</html>
