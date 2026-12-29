<!doctype html>
<html lang="es"><meta charset="utf-8">
<body style="font-family:Arial,sans-serif;color:#233343;background:#f3f5f7;margin:0;padding:16px">
<div style="max-width:640px;margin:auto;background:#ffffff;padding:24px">
<h1 style="background:{{ $tipo === 'resuelto' ? '#2e7d32' : ($tipo === 'anulado' ? '#6c757d' : '#244e69') }};color:#ffffff;padding:20px;margin:0 0 16px;font-size:22px">{{ $titular }}</h1>
<p>Hola, {{ $nombre }}:</p>
@if($tipo === 'recibido')
<p>Mantenimiento recibió el hallazgo que cargaste. Quedó registrado como la orden <strong>OT-{{ $orden->id }}</strong>.</p>
@elseif($tipo === 'resuelto')
<p>El hallazgo que cargaste (<strong>OT-{{ $orden->id }}</strong>) quedó resuelto: Mantenimiento terminó el trabajo y la prueba de funcionamiento salió bien.</p>
@else
<p>El hallazgo que cargaste (<strong>OT-{{ $orden->id }}</strong>) fue anulado por Mantenimiento. Si el problema sigue, volvé a avisarlo.</p>
@endif
<h2 style="font-size:18px;margin:16px 0 4px">{{ $orden->titulo }}</h2>
<p style="margin:0 0 12px;color:#5b6770">@if($maquina)Equipo: {{ $maquina->numero }} · {{ $maquina->nombre }}<br>@endif Cargado el {{ \Carbon\Carbon::parse($orden->created_at)->format('d/m/Y H:i') }}</p>
@if($tipo === 'recibido')
<p style="white-space:pre-wrap;background:#f3f5f7;padding:12px">{{ $orden->descripcion }}</p>
<p>Prioridad: {{ $orden->prioridad }}@if($orden->responsable_nombre)<br>Responsable: {{ $orden->responsable_nombre }}@endif</p>
@elseif($tipo === 'resuelto')
<p><strong>Qué se hizo:</strong></p>
<p style="white-space:pre-wrap;background:#f3f5f7;padding:12px">{{ $orden->solucion ?: 'Sin dato' }}</p>
<p>Prueba: {{ $orden->prueba_funcionamiento ?: 'Sin dato' }}<br>Liberó: {{ $orden->liberado_nombre ?: 'Sin dato' }}@if($orden->liberado_en) · {{ \Carbon\Carbon::parse($orden->liberado_en)->format('d/m/Y') }}@endif</p>
@else
<p><strong>Motivo:</strong></p>
<p style="white-space:pre-wrap;background:#f3f5f7;padding:12px">{{ $detalle ?: 'Sin dato' }}</p>
@endif
<p><a href="{{ route('mantenimiento.mis-ordenes') }}" style="color:#244e69">Ver mis órdenes de mantenimiento</a> · <a href="{{ route('mantenimiento.ordenes.ver', $orden->id) }}" style="color:#244e69">Ver la orden OT-{{ $orden->id }}</a></p>
<p style="color:#5b6770;font-size:13px">Ingresá con tu usuario de App Producción. Este correo es automático: no hace falta responderlo.</p>
</div>
</body></html>
