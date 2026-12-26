@extends('layouts.app')
@section('content')
<h1 class="h3">Operadores de autoelevador</h1>
@include('mantenimiento.nav',['editarMant'=>true])
@include('mantenimiento.ayuda',['que'=>'Quiénes están habilitados para manejar autoelevadores, con su capacitación, revalidación anual, apto médico y credencial.','porque'=>'Solo puede operar un autoelevador personal capacitado, con apto médico y habilitación vigentes. La app no deja completar el control diario a quien tenga algo vencido.','fuente'=>'Res. SRT 960/2015 (a confirmar por Higiene y Seguridad)'])
@if($alertas)<div class="alert alert-warning mt-2">{{ $alertas }} operador(es) habilitados con vencimientos cercanos, vencidos o sin dato.</div>@endif
<details class="card p-3 mt-2" @if(request()->hasAny(['buscar','estado'])) open @endif><summary>Filtros</summary>
<form class="row g-2 mt-1"><div class="col-md-6"><input class="form-control" name="buscar" value="{{ request('buscar') }}" placeholder="Buscar por nombre"></div>
<div class="col-md-4"><select class="form-select" name="estado"><option value="">Todos</option>@foreach(['habilitados'=>'Habilitados','no_habilitados'=>'No habilitados','alertas'=>'Habilitados con alertas','vencidos'=>'Habilitados con algo vencido','sin_dato'=>'Habilitados con fechas sin dato'] as $k=>$v)<option value="{{ $k }}" @selected(request('estado')===$k)>{{ $v }}</option>@endforeach</select></div>
<div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill">Filtrar</button><a class="btn btn-link" href="{{ route('mantenimiento.operadores') }}">Limpiar</a></div></form></details>
<p class="small text-body-secondary mt-2">Mostrando {{ $filas->count() }} de {{ $total }} usuarios. Cada operador entra con su propio usuario. Si alguien no tiene usuario en la app, no aparece en esta lista: hay que crearle uno.</p>
<div class="row g-3">
@forelse($filas as $f)@php($op = $f->op)
<div class="col-lg-6"><form method="post" action="{{ route('mantenimiento.operadores.guardar',$f->user->id) }}" class="card h-100 {{ $op?->habilitado_autoelevador ? 'border-success' : '' }}">@csrf
@if($op)<input type="hidden" name="version" value="{{ $op->version }}">@endif
<div class="card-body">
<div class="d-flex justify-content-between align-items-center"><h2 class="h6 mb-0">{{ $f->user->name }}</h2>
<div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="habilitado_autoelevador" value="1" id="hab-{{ $f->user->id }}" @checked($op?->habilitado_autoelevador)><label class="form-check-label" for="hab-{{ $f->user->id }}">Habilitado</label></div></div>
@if($op?->habilitado_autoelevador)<div class="mt-1">@foreach($f->vencimientos as $v)<span class="badge me-1 {{ ['vencido'=>'bg-danger','proximo'=>'bg-warning text-dark','sin_dato'=>'bg-secondary','vigente'=>'bg-success'][$v['estado']] }}">{{ $v['etiqueta'] }}: {{ ['vencido'=>'vencida','proximo'=>'vence pronto','sin_dato'=>'sin dato','vigente'=>'vigente'][$v['estado']] }}</span>@endforeach</div>@endif
<details class="mt-2" @if($op?->habilitado_autoelevador) open @endif><summary>Fechas</summary>
<div class="row g-2 mt-1">
<div class="col-6"><label class="form-label small">Capacitación</label><input class="form-control" type="date" name="fecha_capacitacion" max="{{ today()->toDateString() }}" value="{{ $op->fecha_capacitacion ?? '' }}"></div>
<div class="col-6"><label class="form-label small">Vence revalidación anual</label><input class="form-control" type="date" name="vencimiento_revalidacion" value="{{ $op->vencimiento_revalidacion ?? '' }}"></div>
<div class="col-6"><label class="form-label small">Vence apto médico</label><input class="form-control" type="date" name="vencimiento_apto_medico" value="{{ $op->vencimiento_apto_medico ?? '' }}"></div>
<div class="col-6"><label class="form-label small">Vence credencial</label><input class="form-control" type="date" name="vencimiento_credencial" value="{{ $op->vencimiento_credencial ?? '' }}"></div>
<div class="col-12"><input class="form-control" name="observaciones" maxlength="2000" placeholder="Observaciones" value="{{ $op->observaciones ?? '' }}"></div>
</div></details>
<button class="btn btn-sm btn-primary mt-2">Guardar</button>
</div></form></div>
@empty<p class="text-body-secondary">Ningún usuario coincide con el filtro.</p>@endforelse
</div>
@endsection
