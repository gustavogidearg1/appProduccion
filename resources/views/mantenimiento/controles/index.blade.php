@extends('layouts.app')
@section('content')
<h1 class="h3">Controles de equipos</h1>
@include('mantenimiento.nav',['editarMant'=>$editar])
@include('mantenimiento.ayuda',['que'=>'Controles con checklist, como el control diario del autoelevador antes de cada turno.','porque'=>'Deja registro firmado de que el equipo se revisó antes de usarlo; ante un No OK se genera una orden correctiva.'])
@if($editar && ($pendientes->isNotEmpty() || $sinDecision->isNotEmpty()))
<div class="card border-warning my-3"><div class="card-body"><h2 class="h5">Esperan decisión del supervisor</h2><ul class="mb-0">
@foreach($pendientes as $p)<li><a href="{{ route('mantenimiento.maquinas.ver',$p->id) }}">{{ $p->numero }} · {{ $p->nombre }}</a> · {{ $p->bloqueo === 'frenada' ? 'Frenado' : 'En reparación' }} desde {{ $p->bloqueo_desde }}</li>@endforeach
@foreach($sinDecision as $s)<li><a href="{{ route('mantenimiento.controles.ver',$s->id) }}">Control #{{ $s->id }} · {{ $s->numero }} · {{ $s->maquina_nombre }}</a> · No OK del {{ $s->fecha }} ({{ $s->user_nombre }})</li>@endforeach
</ul></div></div>
@endif
@if($editar)<div class="d-flex flex-wrap gap-2 my-3"><a class="btn btn-outline-secondary" href="{{ route('mantenimiento.qr.etiquetas') }}"><i class="bi bi-qr-code"></i> Imprimir etiquetas QR</a></div>@endif
@if($borradores->isNotEmpty())<div class="alert alert-info my-3"><strong>Tus borradores:</strong> @foreach($borradores as $b)<a class="ms-2" href="{{ route('mantenimiento.controles.ver',$b->id) }}">{{ $b->numero }} · {{ $b->fecha }}</a>@endforeach</div>@endif
@if($editar)
<h2 class="h5 mt-3">Equipos con control</h2>
<div class="row g-3 mb-4">
@forelse($equipos as $m)
<div class="col-md-6 col-xl-4"><div class="card h-100 {{ $m->bloqueo ? 'border-danger' : '' }}"><div class="card-body">
<h3 class="h6 mb-1"><a href="{{ route('mantenimiento.maquinas.ver',$m->id) }}">{{ $m->numero }} · {{ $m->nombre }}</a></h3>
<small class="text-body-secondary">{{ $m->sector ?: 'Sin sector' }}</small>
@if($m->bloqueo)<div class="text-danger fw-bold my-1"><i class="bi bi-sign-stop"></i> {{ $m->bloqueo === 'frenada' ? 'Frenado: no usar' : 'En reparación' }}</div>@endif
@foreach($m->checklists as $cl)@php($hoy = $hechos[$m->id.'-'.$cl->id] ?? collect())
<div class="mt-2"><div class="small">{{ $cl->nombre }}: @if($hoy->isNotEmpty())<span class="badge {{ $hoy->contains('resultado','no_ok') ? 'bg-danger' : 'bg-success' }}">Hecho hoy ({{ $hoy->count() }})</span>@else<span class="badge bg-warning text-dark">Pendiente hoy</span>@endif</div>
<a class="btn btn-success btn-lg w-100 mt-1" href="{{ route('mantenimiento.controles.nuevo',[$m->id,$cl->id]) }}"><i class="bi bi-clipboard-check"></i> Completar control</a></div>
@endforeach
</div></div></div>
@empty<p class="text-body-secondary">Todavía no hay equipos con checklists vigentes. Publicá un checklist y asigná el tipo de máquina en <a href="{{ route('mantenimiento.config') }}">Configuración</a>.</p>@endforelse
</div>
@else
<p class="my-3"><a class="btn btn-primary" href="{{ route('mantenimiento.controles') }}">Volver a mis controles de hoy</a></p>
@endif
<h2 class="h5">Registro de controles</h2>
<details class="card p-3 mb-3" @if(request()->hasAny(['maquina_id','resultado','estado','desde','hasta','checklist_id','firmo'])) open @endif><summary>Filtros</summary>
<form class="row g-2 mt-1"><div class="col-md-4"><select class="form-select" name="maquina_id"><option value="">Todas las máquinas</option>@foreach($maquinas as $mq)<option value="{{ $mq->id }}" @selected(request('maquina_id')==$mq->id)>{{ $mq->numero }} · {{ $mq->nombre }}</option>@endforeach</select></div>
<div class="col-md-2"><select class="form-select" name="resultado"><option value="">Resultado</option><option value="ok" @selected(request('resultado')==='ok')>OK</option><option value="no_ok" @selected(request('resultado')==='no_ok')>No OK</option></select></div>
<div class="col-md-2"><select class="form-select" name="estado"><option value="">Estado</option><option value="completa" @selected(request('estado')==='completa')>Completos</option><option value="anulada" @selected(request('estado')==='anulada')>Anulados</option></select></div>
<div class="col-md-4"><select class="form-select" name="checklist_id" aria-label="Control"><option value="">Todos los controles</option>@foreach($checklistsFiltro as $cf)<option value="{{ $cf->id }}" @selected(request('checklist_id')==$cf->id)>{{ $cf->nombre }}</option>@endforeach</select></div>
<div class="col-md-4"><input class="form-control" name="firmo" value="{{ request('firmo') }}" placeholder="Quién firmó" aria-label="Quién firmó"></div>
<div class="col-6 col-md-2"><input class="form-control" type="date" name="desde" value="{{ request('desde') }}" title="Desde"></div><div class="col-6 col-md-2"><input class="form-control" type="date" name="hasta" value="{{ request('hasta') }}" title="Hasta"></div>
<div class="col-12"><button class="btn btn-primary">Filtrar</button> <a class="btn btn-link" href="{{ route('mantenimiento.controles') }}">Limpiar</a></div></form></details>
<div class="table-responsive"><table class="table table-sm table-hover align-middle"><thead><tr><th>Fecha</th><th>Máquina</th><th>Control</th><th>Firmó</th><th>Resultado</th><th></th></tr></thead><tbody>
@forelse($lista as $x)<tr><td><a href="{{ route('mantenimiento.controles.ver',$x->id) }}">{{ $x->fecha }} {{ $x->hora ? substr($x->hora,0,5) : '' }}</a></td><td>{{ $x->numero }} · {{ $x->maquina_nombre }}</td><td>{{ $x->checklist_nombre }}</td><td>{{ $x->firmado_nombre ?: $x->user_nombre }}</td>
<td>@if($x->estado==='anulada')<span class="badge bg-secondary">Anulado</span>@elseif($x->resultado==='no_ok')<span class="badge bg-danger">No OK</span>@else<span class="badge bg-success">OK</span>@endif</td>
<td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('mantenimiento.controles.ver',$x->id) }}">Ver</a> <a class="btn btn-sm btn-outline-secondary" href="{{ route('mantenimiento.controles.informe',$x->id) }}" target="_blank">Informe</a></td></tr>
@empty<tr><td colspan="6" class="text-body-secondary">Sin controles registrados.</td></tr>@endforelse</tbody></table></div>
{{ $lista->links() }}
@endsection
