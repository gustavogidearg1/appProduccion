@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
@php($base = $borrador ?? $vigente ?? $revisiones->first())
@php($cont = $base ? json_decode($base->contenido, true) : ['items' => []])
<div class="d-flex justify-content-between flex-wrap gap-2">
<div><h1 class="h3">{{ $c->nombre }}</h1><p class="mb-2">Puntos de control del checklist · {{ $cont['tipo']['nombre'] ?? 'Sin tipo de registro' }} · {{ $C::periodicidad($cont['tipo'] ?? []) }}</p></div>
<div><a class="btn btn-primary" href="{{ route('mantenimiento.config.puntos.nuevo',$c->id) }}">Nuevo punto</a> <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.config') }}">Volver a configuración</a></div>
</div>
@include('mantenimiento.nav',['editarMant'=>true])
<div class="alert alert-info mt-3">
@if($borrador)
Estás trabajando en la copia de trabajo (revisión {{ $borrador->numero }}, preparó {{ $borrador->preparado_nombre }}).
@elseif($vigente)
Configuración vigente (revisión {{ $vigente->numero }}, aprobó {{ $vigente->aprobado_nombre }}). Al guardar el primer cambio se preparará una copia de trabajo.
@else
Todavía no hay revisión vigente: cargá los puntos y publicá la revisión para que se pueda usar.
@endif
Podés guardar tantos cambios como necesites; la revisión y el motivo se completan una sola vez al publicar. Los controles ya firmados conservan su versión.
</div>
<div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Orden</th><th>Punto a controlar</th><th>Tipo de respuesta</th><th>Fallas frecuentes</th><th>Obligatorio</th><th>Legal</th><th></th></tr></thead><tbody>
@forelse($cont['items'] ?? [] as $i => $it)
<tr><td>{{ $i + 1 }}</td><td>{{ $it['texto'] }}@if(!empty($it['ayuda_que']))<small class="d-block text-body-secondary">{{ \Illuminate\Support\Str::limit($it['ayuda_que'], 90) }}</small>@endif</td>
<td>{{ $C::TIPOS_ITEM[$it['tipo']] ?? $it['tipo'] }}@if($it['tipo']==='medicion')<small class="d-block text-body-secondary">{{ $it['min'] ?? '—' }} a {{ $it['max'] ?? '—' }} {{ $it['unidad'] }}</small>@endif</td>
<td>@if(!empty($it['fallas'])){{ implode(' · ', $it['fallas']) }}@else<span class="text-body-secondary">Solo «Otro»</span>@endif</td>
<td>{{ !empty($it['obligatorio']) ? 'Sí' : 'No' }}</td><td>@if(!empty($it['es_ley']))<span class="badge bg-danger">Legal</span>@else No @endif</td>
<td><a class="btn btn-sm btn-warning" href="{{ route('mantenimiento.config.puntos.editar',[$c->id,$it['clave']]) }}">Editar</a></td></tr>
@empty<tr><td colspan="7">Todavía no hay puntos. Tocá «Nuevo punto» para cargar el primero.</td></tr>@endforelse
</tbody></table></div>
@if($borrador)
<div class="card border-success mb-4"><div class="card-body">
<h2 class="h5">Publicar la revisión {{ $borrador->numero }}</h2>
<form method="post" action="{{ route('mantenimiento.config.revisiones.publicar',$borrador->id) }}" class="row g-2">@csrf<input type="hidden" name="version" value="{{ $borrador->version }}">
<div class="col-md-9"><input class="form-control" name="motivo" required minlength="3" placeholder="Motivo de la revisión (ej.: Alta inicial del control diario)"></div>
<div class="col-md-3"><button class="btn btn-success w-100">Publicar como vigente</button></div>
<div class="col-12"><small class="text-body-secondary">Al publicar, la revisión vigente anterior pasa a obsoleta y los controles nuevos usan esta.</small></div></form>
</div></div>
@endif
<details class="card p-3 mb-3"><summary>Datos y alcance del checklist</summary>
<form method="post" action="{{ route('mantenimiento.config.checklists.guardar',$c->id) }}" class="row g-2 mt-1">@csrf<input type="hidden" name="version" value="{{ $c->version }}">
<div class="col-md-4"><label class="form-label small">Nombre</label><input class="form-control" name="nombre" required maxlength="160" value="{{ $c->nombre }}"></div>
<div class="col-md-4"><label class="form-label small">Tipo de registro</label><select class="form-select" name="tipo_registro_id">@foreach($tiposRegistro as $t)<option value="{{ $t->id }}" @selected($c->tipo_registro_id==$t->id)>{{ $t->nombre }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label small">Se aplica a</label><select class="form-select" name="alcance"><option value="tipo_maquina" @selected($c->alcance==='tipo_maquina')>Un tipo de máquina</option><option value="maquina" @selected($c->alcance==='maquina')>Una máquina</option></select></div>
<div class="col-md-6"><select class="form-select" name="tipo_maquina_id" aria-label="Tipo de máquina"><option value="">Tipo de máquina</option>@foreach($tiposMaquina as $tm)<option value="{{ $tm->id }}" @selected($c->tipo_maquina_id==$tm->id)>{{ $tm->nombre }}</option>@endforeach</select></div>
<div class="col-md-6"><select class="form-select" name="maquina_id" aria-label="Máquina"><option value="">Máquina</option>@foreach($maquinas as $mq)<option value="{{ $mq->id }}" @selected($c->maquina_id==$mq->id)>{{ $mq->numero }} · {{ $mq->nombre }}</option>@endforeach</select></div>
<div class="col-12"><input type="hidden" name="activo" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="activo" value="1" id="cl-activo" @checked($c->activo)><label class="form-check-label" for="cl-activo">Activo</label></div></div>
@if($c->alcance==='tipo_maquina')<div class="col-12 small text-body-secondary">Máquinas de este tipo hoy: {{ $maquinas->where('tipo_maquina_id',$c->tipo_maquina_id)->map(fn($m)=>$m->numero)->implode(', ') ?: 'ninguna' }}</div>@endif
<div class="col-12"><button class="btn btn-primary">Guardar datos</button></div></form></details>
<h2 class="h5">Revisiones</h2>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Rev.</th><th>Estado</th><th>Puntos</th><th>Motivo</th><th>Preparó / aprobó</th><th>Vigente desde</th></tr></thead><tbody>
@foreach($revisiones as $r)<tr><td>{{ $r->numero }}</td><td>{{ $r->estado }}</td><td>{{ count(json_decode($r->contenido,true)['items'] ?? []) }}</td><td>{{ $r->motivo }}</td><td>{{ $r->preparado_nombre }} / {{ $r->aprobado_nombre ?: '—' }}</td><td>{{ $r->vigente_desde ?: '—' }}</td></tr>@endforeach
</tbody></table></div>
@if($borrador && $vigente)<details class="mb-3"><summary>Ver puntos de la revisión vigente ({{ $vigente->numero }})</summary><ol class="mt-2">@foreach(json_decode($vigente->contenido,true)['items'] ?? [] as $it)<li>{{ $it['texto'] }}</li>@endforeach</ol></details>@endif
<details class="mb-4"><summary>Historial</summary><ul class="small mt-2">@foreach($historial as $h)<li>{{ $h->created_at }} · {{ $h->user_nombre }} · {{ str_replace('_',' ',$h->accion) }} {{ $h->detalle ? '· '.$h->detalle : '' }}</li>@endforeach</ul></details>
@endsection
