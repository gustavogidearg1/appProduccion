@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
@php($tipo = json_decode($x->tipo_registro, true) ?: [])
<h1 class="h4">Control #{{ $x->id }} · {{ $c->nombre }}</h1>
<p><a href="{{ route('mantenimiento.maquinas.ver',$m->id) }}">{{ $m->numero }} · {{ $m->nombre }}</a> · Rev. {{ $x->revision_numero }} @if(!empty($tipo['es_ley']))<span class="badge bg-danger">Legal</span>@endif</p>
@include('mantenimiento.nav',['editarMant'=>$editar])
<div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-outline-primary" href="{{ route('mantenimiento.controles.informe',$x->id) }}" target="_blank"><i class="bi bi-printer"></i> Informe para imprimir</a><a class="btn btn-outline-secondary" href="{{ route('mantenimiento.controles.registro') }}">Volver al registro</a></div>
@if(!empty($x->corrige_id))<div class="alert alert-info">Este control corrige al <a href="{{ route('mantenimiento.controles.ver',$x->corrige_id) }}">control #{{ $x->corrige_id }}</a>.</div>@endif
<div class="card mb-3"><div class="card-body">
<p class="mb-1"><strong>Fecha y hora:</strong> {{ $x->fecha }} {{ $x->hora ? substr($x->hora,0,5) : '(hora sin dato)' }} · <strong>Horómetro:</strong> {{ $x->horometro ?? 'sin dato' }}</p>
<p class="mb-1"><strong>Resultado:</strong> @if($x->estado==='anulada')<span class="badge bg-secondary">Anulado</span>@elseif($x->resultado==='no_ok')<span class="badge bg-danger">No OK</span>@else<span class="badge bg-success">OK</span>@endif
@if($x->equipo_frenado) · <span class="text-danger">El operador frenó el equipo</span>@endif @if($x->decision_pendiente) · <span class="badge bg-warning text-dark">Espera decisión del supervisor</span>@endif</p>
<p class="mb-1"><strong>Firma electrónica:</strong> {{ $x->firmado_nombre ?: $x->user_nombre }} · {{ $x->firmado_en ?: 'sin firma' }} · {{ $x->declaracion ? 'con declaración' : 'sin declaración' }}</p>
@if($x->observaciones)<p class="mb-1" style="white-space:pre-wrap"><strong>Observaciones:</strong> {{ $x->observaciones }}</p>@endif
@if($x->adjunto_ruta)<p class="mb-1"><a href="{{ route('mantenimiento.controles.adjunto',$x->id) }}">Adjunto: {{ $x->adjunto_nombre }}</a></p>@endif
@if($x->estado==='anulada')<p class="text-danger mb-0">Anulado por {{ $x->anulado_nombre }} el {{ $x->anulado_en }}: {{ $x->motivo_anulacion }}</p>@endif
</div></div>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Ítem</th><th>Respuesta</th><th>Observación</th></tr></thead><tbody>
@foreach($contenido['items'] ?? [] as $item)@php($r = $respuestas[$item['clave']] ?? null)
<tr class="{{ ($r->respuesta ?? '')==='no_ok' ? 'table-danger' : '' }}"><td>{{ $item['texto'] }} @if(!empty($item['es_ley']))<span class="badge bg-danger">Legal</span>@endif</td>
<td>{{ ['ok'=>'OK','no_ok'=>'No OK','no_aplica'=>'No aplica'][$r->respuesta ?? ''] ?? 'Sin respuesta' }}@if($r && $r->valor !== null) · {{ $r->valor }} {{ $item['unidad'] ?? '' }}@endif</td>
<td>{{ $r->observacion ?? '' }}@if($r && $r->foto_ruta) <a href="{{ route('mantenimiento.controles.foto',[$x->id,$r->id]) }}" target="_blank">Ver foto</a>@endif</td></tr>
@endforeach</tbody></table></div>
@if($ordenes->isNotEmpty())<h2 class="h5">Órdenes correctivas</h2><ul>@foreach($ordenes as $o)<li><a href="{{ route('mantenimiento.ordenes.ver',$o->id) }}">OT-{{ $o->id }} · {{ $o->titulo }}</a> ({{ str_replace('_',' ',$o->estado) }})</li>@endforeach</ul>@endif
@if($editar && $x->decision_pendiente)
<div class="card border-warning mb-3"><div class="card-body"><h2 class="h5">Decisión del supervisor</h2>
<form method="post" action="{{ route('mantenimiento.maquinas.decision',$m->id) }}">@csrf<input type="hidden" name="ejecucion_id" value="{{ $x->id }}">
<div class="btn-group flex-wrap mb-2">@foreach(['usar','reparacion'] as $k)<input type="radio" class="btn-check" name="decision" id="d-{{ $k }}" value="{{ $k }}" required><label class="btn btn-outline-primary btn-lg" for="d-{{ $k }}">{{ $C::DECISIONES[$k] }}</label>@endforeach</div>
<textarea class="form-control" name="motivo" required minlength="3" placeholder="Motivo de la decisión"></textarea><button class="btn btn-primary mt-2">Registrar con mi nombre, fecha y hora</button></form></div></div>
@endif
@if($decisiones->isNotEmpty())<h2 class="h5">Decisiones</h2><ul>@foreach($decisiones as $dc)<li>{{ $dc->decidido_en }} · <strong>{{ $C::DECISIONES[$dc->decision] ?? $dc->decision }}</strong> · {{ $dc->user_nombre }}: {{ $dc->motivo }}</li>@endforeach</ul>@endif
<details class="mb-3"><summary>Historial</summary><ul class="small mt-2">@foreach($historial as $h)<li>{{ $h->created_at }} · {{ $h->user_nombre }} · {{ str_replace('_',' ',$h->accion) }} {{ $h->detalle ? '· '.$h->detalle : '' }}</li>@endforeach</ul></details>
@if($editar && $x->estado === 'completa')<details class="mb-3"><summary class="text-primary">Corregir este control</summary><form method="post" action="{{ route('mantenimiento.controles.corregir',$x->id) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $x->version }}">
<p class="small text-body-secondary mb-1">Se anula este control con el motivo y se abre una copia en borrador con los mismos datos para corregirla y volver a firmarla. Los dos quedan en el historial; si había una orden de trabajo, se sigue con la misma.</p>
<input class="form-control" name="motivo" required minlength="3" placeholder="Motivo de la corrección"><button class="btn btn-outline-primary mt-2">Corregir</button></form></details>@endif
@if($editar && $x->estado !== 'anulada')<details class="mb-4"><summary class="text-danger">Anular control por error</summary><form method="post" action="{{ route('mantenimiento.controles.anular',$x->id) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $x->version }}"><input class="form-control" name="motivo" required minlength="3" placeholder="Motivo"><button class="btn btn-outline-danger mt-2">Anular conservando el historial</button></form></details>@endif
@endsection
