@extends('layouts.app')
@section('content')
@php($fecha = fn ($d) => \Carbon\Carbon::parse($d)->format('d/m/Y'))
@php($hayFiltro = ($f['tipo'] ?? null) || ($f['desde'] ?? null) || ($f['hasta'] ?? null))
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
        <h1 class="mb-1">Historial · {{ $m->numero }} · {{ $m->nombre }}</h1>
        <p class="text-body-secondary mb-2">{{ $tipoMaquina ?? 'Sin tipo' }} · {{ $m->marca ?: 'marca sin dato' }} · modelo {{ $m->modelo ?: 'sin dato' }} · serie {{ $m->serie ?: 'sin dato' }} · {{ $m->sector ?: 'sector sin dato' }}</p>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.maquinas.ver', $m->id) }}"><i class="bi bi-arrow-left me-1"></i>Volver a la ficha</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimir</button>
    </div>
</div>
<div class="d-print-none">@include('mantenimiento.nav')</div>

<div class="d-flex flex-wrap gap-2 mb-3 d-print-none" aria-label="Filtrar por tipo">
    <a class="btn btn-sm {{ ($f['tipo'] ?? null) ? 'btn-outline-secondary' : 'btn-secondary' }}" href="{{ route('mantenimiento.maquinas.historial', array_filter(['id' => $m->id, 'desde' => $f['desde'] ?? null, 'hasta' => $f['hasta'] ?? null])) }}">Todo ({{ $conteo->sum() }})</a>
    @foreach($tipos as $k => [$nombre, $icono])
    <a class="btn btn-sm {{ ($f['tipo'] ?? null) === $k ? 'btn-secondary' : 'btn-outline-secondary' }}" href="{{ route('mantenimiento.maquinas.historial', array_filter(['id' => $m->id, 'tipo' => $k, 'desde' => $f['desde'] ?? null, 'hasta' => $f['hasta'] ?? null])) }}"><i class="bi {{ $icono }} me-1"></i>{{ $nombre }} ({{ $conteo[$k] ?? 0 }})</a>
    @endforeach
</div>
<form class="row g-2 align-items-end mb-3 d-print-none" method="get">
    @if($f['tipo'] ?? null)<input type="hidden" name="tipo" value="{{ $f['tipo'] }}">@endif
    <div class="col-6 col-md-3"><label class="form-label small mb-0" for="desde">Desde</label><input class="form-control" type="date" id="desde" name="desde" value="{{ $f['desde'] ?? '' }}"></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-0" for="hasta">Hasta</label><input class="form-control" type="date" id="hasta" name="hasta" value="{{ $f['hasta'] ?? '' }}"></div>
    <div class="col-auto"><button class="btn btn-primary">Ver</button> @if($hayFiltro)<a class="btn btn-link" href="{{ route('mantenimiento.maquinas.historial', $m->id) }}">Quitar filtros</a>@endif</div>
</form>
<p class="small text-body-secondary">
    @if($hayFiltro)Mostrando {{ $eventos->count() }} de {{ $conteo->sum() }} hechos
        @if($f['tipo'] ?? null) · {{ $tipos[$f['tipo']][0] }}@endif
        @if(($f['desde'] ?? null) || ($f['hasta'] ?? null)) · {{ ($f['desde'] ?? null) ? 'desde el '.$fecha($f['desde']) : 'desde el inicio' }} {{ ($f['hasta'] ?? null) ? 'hasta el '.$fecha($f['hasta']) : 'hasta hoy' }}@endif.
    @else{{ $conteo->sum() }} hechos registrados, del más nuevo al más viejo.@endif
    Solo figura lo que se cargó en el sistema; lo que no tiene hora se muestra sin hora.
</p>

@if($eventos->isEmpty())
<div class="alert alert-info">{{ $hayFiltro ? 'No hay hechos con estos filtros.' : 'Este equipo todavía no tiene nada registrado.' }}</div>
@else
<ol class="list-unstyled historial-equipo">
@foreach($eventos as $e)
    @php($nombreTipo = $tipos[$e->tipo][0])
    @php($icono = $tipos[$e->tipo][1])
    @if($loop->first || $eventos[$loop->index - 1]->fecha !== $e->fecha)<li class="historial-dia fw-semibold mt-3 mb-1 border-bottom">{{ $fecha($e->fecha) }}</li>@endif
    <li class="historial-item d-flex gap-2 py-2 {{ $e->anulado ? 'text-body-secondary' : '' }}">
        <i class="bi {{ $icono }} fs-5 flex-shrink-0" aria-hidden="true"></i>
        <div class="flex-grow-1 min-w-0">
            <div>@if($e->hora)<span class="text-body-secondary small me-1">{{ $e->hora }}</span>@endif
                @if($e->link)<a href="{{ $e->link }}" @if(!str_starts_with($e->link, url('/'))) target="_blank" rel="noopener noreferrer" @endif class="{{ $e->anulado ? 'text-decoration-line-through link-secondary' : '' }}">{{ $e->titulo }}</a>@else<span class="{{ $e->anulado ? 'text-decoration-line-through' : 'fw-semibold' }}">{{ $e->titulo }}</span>@endif
                @if($e->anulado)<span class="badge bg-secondary ms-1">Anulado</span>@endif
                <span class="visually-hidden">({{ $nombreTipo }})</span></div>
            @if($e->detalle)<div class="small" style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($e->detalle, 600) }}</div>@endif
            @if($e->quien !== null)<div class="small text-body-secondary">{{ $e->quien ?: 'sin dato' }}</div>@endif
        </div>
    </li>
@endforeach
</ol>
@endif
<p class="small text-body-secondary d-none d-print-block mt-3">Impreso el {{ now()->format('d/m/Y H:i') }} por {{ auth()->user()->name }}.</p>
<style>
.historial-item + .historial-item { border-top: 1px dashed var(--bs-border-color); }
@media print { .historial-item, .historial-dia { break-inside: avoid; } a { color: inherit; text-decoration: none; } }
</style>
@endsection
