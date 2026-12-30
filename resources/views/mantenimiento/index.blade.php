@extends('layouts.app')
@section('content')
<h1>Mantenimiento</h1><p class="text-muted">Plan preventivo, intervenciones y seguimiento de fallas.</p>
@include('mantenimiento.nav')
@php($a = $alertas)
@php($hayAlertas = $a['frenados']->isNotEmpty() || $a['sinDecision']->isNotEmpty() || $a['fallas']->isNotEmpty() || $a['pendientesHoy']->isNotEmpty() || $a['ordenesAlta']->isNotEmpty() || $a['vencimientos']->isNotEmpty() || $a['documentosVencen']->isNotEmpty() || $a['proveedoresVencen']->isNotEmpty())
<h2 class="h5 mt-3">Alertas de la maquinaria</h2>
@if(!$hayAlertas)
<div class="alert alert-success">Sin alertas: no hay equipos frenados, fallas en los últimos 30 días ni controles de hoy pendientes.</div>
@else
<div class="row g-3 mb-4">
@if($a['frenados']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100 border-danger"><div class="card-body"><h3 class="h6 text-danger"><i class="bi bi-sign-stop"></i> No usar ({{ $a['frenados']->count() }})</h3>
<ul class="list-unstyled small mb-0">@foreach($a['frenados'] as $f)<li class="py-1"><a href="{{ route('mantenimiento.maquinas.ver',$f->id) }}">{{ $f->numero }} · {{ $f->nombre }}</a><br><span class="text-body-secondary">{{ $f->bloqueo === 'frenada' ? 'Frenado' : 'En reparación' }} desde {{ \Illuminate\Support\Str::limit((string) $f->bloqueo_desde, 16, '') }} · {{ \Illuminate\Support\Str::limit((string) $f->bloqueo_motivo, 70) }}</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['sinDecision']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100 border-warning"><div class="card-body"><h3 class="h6">Esperan decisión del supervisor ({{ $a['sinDecision']->count() }})</h3>
<ul class="list-unstyled small mb-0">@foreach($a['sinDecision'] as $s)<li class="py-1"><a href="{{ route('mantenimiento.controles.ver',$s->id) }}">{{ $s->numero }} · {{ $s->nombre }}</a><br><span class="text-body-secondary">Control con fallas del {{ $s->fecha }} · {{ $s->user_nombre }}</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['fallas']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6">Fallas en los últimos 30 días</h3>
<ul class="list-unstyled small mb-0">@foreach($a['fallas'] as $f)<li class="py-1"><a href="{{ route('mantenimiento.controles.registro',['maquina_id'=>$f->id,'resultado'=>'no_ok']) }}">{{ $f->numero }} · {{ $f->nombre }}</a> <span class="badge bg-danger">{{ $f->fallas }}</span><br><span class="text-body-secondary">Última: {{ $f->ultima }} · @foreach($f->items as $texto => $n){{ $texto }}{{ $n > 1 ? ' ('.$n.')' : '' }}@if(!$loop->last), @endif @endforeach</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['pendientesHoy']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6">Controles de hoy sin hacer ({{ $a['pendientesHoy']->count() }})</h3>
<ul class="list-unstyled small mb-0">@foreach($a['pendientesHoy']->take(10) as $p)<li class="py-1"><a href="{{ route('mantenimiento.maquinas.ver',$p->id) }}">{{ $p->numero }} · {{ $p->nombre }}</a> <span class="text-body-secondary">· {{ $p->checklist }}</span></li>@endforeach
@if($a['pendientesHoy']->count() > 10)<li class="text-body-secondary">y {{ $a['pendientesHoy']->count() - 10 }} más</li>@endif</ul></div></div></div>
@endif
@if($a['ordenesAlta']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6">Órdenes de prioridad alta abiertas</h3>
<ul class="list-unstyled small mb-0">@foreach($a['ordenesAlta'] as $o)<li class="py-1"><a href="{{ route('mantenimiento.ordenes.ver',$o->id) }}">OT-{{ $o->id }} · {{ \Illuminate\Support\Str::limit($o->titulo, 70) }}</a> <span class="text-body-secondary">· {{ str_replace('_',' ',$o->estado) }}</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['documentosVencen']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6"><i class="bi bi-file-earmark-medical"></i> Documentos de equipos por vencer ({{ $a['documentosVencen']->count() }})</h3>
<ul class="list-unstyled small mb-0">@foreach($a['documentosVencen'] as $d)@php($vencido = $d->vencimiento < today()->toDateString())<li class="py-1"><a href="{{ route('mantenimiento.maquinas.ver',$d->maquina_id) }}">{{ $d->numero }} · {{ $d->nombre }}</a><br><span class="{{ $vencido ? 'text-danger fw-bold' : 'text-body-secondary' }}">{{ $d->titulo }} {{ $vencido ? 'venció' : 'vence' }} el {{ \Carbon\Carbon::parse($d->vencimiento)->format('d/m/Y') }}</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['proveedoresVencen']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6"><i class="bi bi-truck"></i> Documentos de proveedores por vencer ({{ $a['proveedoresVencen']->count() }})</h3>
<ul class="list-unstyled small mb-0">@foreach($a['proveedoresVencen'] as $d)@php($vencido = $d->vencimiento < today()->toDateString())<li class="py-1">@if(auth()->user()?->puedeVerRuta('proveedores.show'))<a href="{{ route('proveedores.show',$d->proveedor_id) }}">{{ $d->nombre }}</a>@else{{ $d->nombre }}@endif<br><span class="{{ $vencido ? 'text-danger fw-bold' : 'text-body-secondary' }}">{{ $d->titulo }} {{ $vencido ? 'venció' : 'vence' }} el {{ \Carbon\Carbon::parse($d->vencimiento)->format('d/m/Y') }}</span></li>@endforeach</ul></div></div></div>
@endif
@if($a['vencimientos']->isNotEmpty())
<div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body"><h3 class="h6">Operadores con vencimientos</h3>
<ul class="list-unstyled small mb-0">@foreach($a['vencimientos'] as $v)<li class="py-1"><strong>{{ $v->nombre }}</strong><br>@foreach($v->items as $it)<span class="{{ $it['estado'] === 'vencido' ? 'text-danger fw-bold' : 'text-body-secondary' }}">{{ $it['etiqueta'] }} {{ $it['estado'] === 'vencido' ? 'vencida' : 'vence' }} el {{ $it['fecha'] }}</span>@if(!$loop->last) · @endif @endforeach</li>@endforeach</ul>
@if($editar)<a class="small" href="{{ route('mantenimiento.operadores',['estado'=>'alertas']) }}">Ver operadores</a>@endif</div></div></div>
@endif
</div>
@endif
<div class="row g-2 mb-3">@foreach($estadisticas as $estado=>$total)<div class="col-6 col-lg-2"><a class="card p-3 text-decoration-none h-100" href="{{ route('mantenimiento.index',['situacion'=>$estado]) }}"><strong class="fs-3">{{ $total }}</strong>{{ $etiquetas[$estado] }}</a></div>@endforeach</div>
<details class="card p-3 mb-3"><summary>Filtros de máquinas</summary><form class="row g-3 mt-1" method="get"><div class="col-md-6"><label class="form-label">Número, máquina, marca o sector</label><input class="form-control" name="buscar" value="{{ request('buscar') }}"></div><div class="col-md-3"><label class="form-label">Criticidad</label><select class="form-select" name="grado"><option value="">Todas</option>@foreach([1,2,3] as $g)<option @selected(request('grado')==$g)>{{ $g }}</option>@endforeach</select></div><div class="col-md-3"><label class="form-label">Situación</label><select class="form-select" name="situacion"><option value="">Todas</option>@foreach($etiquetas as $k=>$v)<option value="{{ $k }}" @selected(request('situacion')==$k)>{{ $v }}</option>@endforeach</select></div><div><label><input type="checkbox" name="inactivas" value="1" @checked(request()->boolean('inactivas'))> Incluir máquinas fuera de servicio, vendidas o desarmadas</label></div><div><button class="btn btn-primary">Filtrar</button> <a href="{{ route('mantenimiento.index') }}">Limpiar</a></div></form></details>
<div class="d-flex flex-wrap gap-2 mb-3">@if($editar)<a class="btn btn-success" href="{{ route('mantenimiento.maquinas.nueva') }}">Nueva máquina</a>@endif<a class="btn btn-outline-secondary" href="{{ route('mantenimiento.exportar') }}">Descargar preventivo para Excel</a><span class="align-self-center">{{ $ordenesAbiertas }} órdenes abiertas</span></div>
<p class="small text-muted">Grado 1: mayor criticidad. Los plazos se cuentan en días corridos. Una tarea sin historial ni fecha inicial queda sin programar.</p>
@forelse($maquinas as $m)
<details class="card mb-2"><summary class="p-3"><strong>{{ $m->numero }} · {{ $m->nombre }}</strong> <span class="badge bg-secondary">Grado {{ $m->grado }}</span> <span class="text-muted">{{ $m->sector }}</span></summary><div class="card-body pt-0"><a class="btn btn-sm btn-primary mb-2" href="{{ route('mantenimiento.maquinas.ver',$m->id) }}">Ver ficha / registrar intervención</a><div class="table-responsive"><table class="table"><thead><tr><th>Tarea</th><th>Última intervención</th><th>Próxima fecha</th><th>Situación</th></tr></thead><tbody>@forelse($tareas->where('maquina_id',$m->id) as $t)<tr><td>{{ $t->nombre }}</td><td>{{ $t->ultima ?: 'Sin registro' }}</td><td>{{ $t->prevision['fecha'] ?: 'Sin definir' }}</td><td>{{ $etiquetas[$t->prevision['estado']] }}</td></tr>@empty<tr><td colspan="4">Sin plan preventivo.</td></tr>@endforelse</tbody></table></div></div></details>
@empty<div class="alert alert-info">No hay máquinas activas con estos filtros. Podés comenzar cargando una máquina y sus tareas.</div>@endforelse
@endsection
