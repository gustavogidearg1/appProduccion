@php($tipo = json_decode($x->tipo_registro, true) ?: [])
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Control #{{ $x->id }} · {{ $m->numero }} · {{ $x->fecha }}</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#111827;font-size:13px}
.hoja{max-width:800px;margin:0 auto;padding:20px}
.barra{display:flex;gap:10px;margin-bottom:16px}
.barra button,.barra a{font:inherit;font-size:15px;padding:8px 14px;border-radius:8px;border:1px solid #9CA3AF;background:#fff;color:#111827;text-decoration:none;cursor:pointer}
.barra button{background:#1D4ED8;color:#fff;border-color:#1D4ED8}
h1{font-size:20px;margin:0 0 4px}
.sub{color:#374151;margin:0 0 12px}
table{width:100%;border-collapse:collapse;margin:10px 0}
th,td{border:1px solid #9CA3AF;padding:5px 7px;text-align:left;vertical-align:top}
th{background:#F3F4F6}
.datos td:first-child{width:28%;font-weight:600;background:#F9FAFB}
.mal{color:#991B1B;font-weight:700}.ok{color:#166534;font-weight:700}
.anulado{border:2px solid #991B1B;color:#991B1B;padding:8px;font-weight:700;margin:8px 0}
.firma{margin-top:16px;border-top:1px solid #9CA3AF;padding-top:8px}
@media print{.barra{display:none}.hoja{padding:0}}
</style>
</head>
<body>
<div class="hoja">
<div class="barra"><button type="button" onclick="window.print()">Imprimir</button><a href="{{ route('mantenimiento.controles.ver',$x->id) }}">Volver al control</a></div>
<h1>{{ $c->nombre }}</h1>
<p class="sub">Registro de control #{{ $x->id }} · Revisión {{ $x->revision_numero }} del checklist{{ !empty($tipo['norma']) ? ' · '.$tipo['norma'] : '' }}</p>
@if($x->estado === 'anulada')<div class="anulado">ANULADO el {{ $x->anulado_en }} por {{ $x->anulado_nombre }}. Motivo: {{ $x->motivo_anulacion }}</div>@endif
<table class="datos">
<tr><td>Equipo</td><td>{{ $m->numero }} · {{ $m->nombre }}{{ $m->serie ? ' · Serie '.$m->serie : '' }}</td></tr>
<tr><td>Fecha y hora</td><td>{{ $x->fecha }} {{ $x->hora ? substr($x->hora,0,5) : '' }}</td></tr>
<tr><td>Horómetro</td><td>{{ $x->horometro !== null ? number_format($x->horometro,1,',','.').' h' : 'sin dato' }}</td></tr>
<tr><td>Resultado</td><td class="{{ $x->resultado === 'no_ok' ? 'mal' : 'ok' }}">{{ $x->resultado === 'no_ok' ? 'Con fallas (No OK)' : 'Todo OK' }}{{ $x->equipo_frenado ? ' · Equipo frenado por el operador' : '' }}</td></tr>
@if(!empty($x->corrige_id))<tr><td>Corrige</td><td>Control #{{ $x->corrige_id }}</td></tr>@endif
</table>
<table>
<thead><tr><th style="width:5%">#</th><th>Punto controlado</th><th style="width:14%">Resultado</th><th style="width:34%">Observación</th></tr></thead>
<tbody>
@foreach($contenido['items'] ?? [] as $i => $it)@php($r = $respuestas[$it['clave']] ?? null)
<tr><td>{{ $i + 1 }}</td><td>{{ $it['texto'] }}</td>
<td class="{{ ($r->respuesta ?? null) === 'no_ok' ? 'mal' : '' }}">@if($r && $r->valor !== null){{ $r->valor }} {{ $it['unidad'] ?? '' }}<br>@endif{{ ['ok' => 'Bien', 'no_ok' => 'Mal', 'no_aplica' => 'No aplica'][$r->respuesta ?? ''] ?? 'Sin respuesta' }}</td>
<td>{{ $r->observacion ?? '' }}{{ ($r->foto_ruta ?? null) ? ' (con foto)' : '' }}</td></tr>
@endforeach
</tbody></table>
@if($x->observaciones)<p><strong>Observaciones:</strong> {{ $x->observaciones }}</p>@endif
@if($ordenes->isNotEmpty())<p><strong>Órdenes de trabajo:</strong> @foreach($ordenes as $o)OT-{{ $o->id }} ({{ $o->estado }})@if(!$loop->last), @endif @endforeach</p>@endif
@if($decisiones->isNotEmpty())<p><strong>Decisión del supervisor:</strong> @foreach($decisiones as $d){{ \App\Services\ChecklistMantenimiento::DECISIONES[$d->decision] ?? $d->decision }} · {{ $d->user_nombre }} · {{ $d->decidido_en }} · {{ $d->motivo }}@if(!$loop->last); @endif @endforeach</p>@endif
<div class="firma">Firmado electrónicamente por <strong>{{ $x->firmado_nombre ?: $x->user_nombre }}</strong> el {{ $x->firmado_en ?: 'sin dato' }}.{{ $x->declaracion ? ' Declaró que hizo el control y que lo registrado es lo que vio.' : '' }}</div>
<p class="sub" style="margin-top:12px">Impreso el {{ now()->format('Y-m-d H:i') }} por {{ auth()->user()->name }}.</p>
</div>
</body>
</html>
