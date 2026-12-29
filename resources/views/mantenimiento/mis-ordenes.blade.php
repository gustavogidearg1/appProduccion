@extends('layouts.app')
@section('content')
@php
    $f = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : 'sin dato';
    $colorPrioridad = ['alta' => 'danger', 'media' => 'warning text-dark', 'baja' => 'secondary'];
    $equipo = fn ($o) => $o->numero ? $o->numero.' · '.$o->maquina_nombre : 'General de planta';
    // Estado en palabras simples para quien avisó la falla: [texto, color del distintivo].
    $situacion = function ($o) use ($f) {
        if ($o->estado === 'anulada') return ['Anulada', 'secondary'];
        if ($o->estado === 'finalizada' && $o->estado_liberacion === 'liberada') return ['Resuelta'.($o->liberado_en ? ' el '.$f($o->liberado_en) : ''), 'success'];
        if ($o->estado === 'finalizada') return ['Trabajo terminado, falta la prueba', 'info text-dark'];
        if ($o->estado === 'en_proceso') return ['En reparación'.($o->responsable_nombre ? ' · '.$o->responsable_nombre : ''), 'primary'];
        if (!$o->responsable_id) return ['Recibida, todavía sin responsable', 'warning text-dark'];
        return ['Asignada a '.$o->responsable_nombre.', todavía no empezó', 'warning text-dark'];
    };
@endphp
<h1>Mis órdenes de mantenimiento</h1>
@include('mantenimiento.nav')

<div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-outline-primary" href="#asignadas">Asignadas a mí <span class="badge bg-primary">{{ $asignadas->count() }}</span></a>
    <a class="btn btn-outline-primary" href="#avisadas">Las que avisé <span class="badge bg-primary">{{ $avisadas->count() }}</span></a>
    <a class="btn btn-primary" href="{{ route('mantenimiento.ordenes.nueva') }}"><i class="bi bi-tools me-1" aria-hidden="true"></i>Avisar una falla</a>
</div>

{{-- 1. Órdenes para trabajar --}}
<section id="asignadas" class="mb-4">
    <h2 class="h4">Asignadas a mí</h2>
    @forelse($asignadas as $o)
        @php $vencida = $o->fecha_compromiso && $o->fecha_compromiso < $hoy; @endphp
        <a class="card card-body mb-2 text-decoration-none text-body {{ $vencida ? 'border-danger' : '' }}" href="{{ route('mantenimiento.ordenes.ver', $o->id) }}">
            <div class="d-flex justify-content-between gap-2">
                <strong>OT-{{ $o->id }} · {{ $o->titulo }}</strong>
                <span class="badge bg-{{ $colorPrioridad[$o->prioridad] ?? 'secondary' }} align-self-start">{{ ucfirst($o->prioridad) }}</span>
            </div>
            <span>{{ $equipo($o) }} · {{ $o->estado === 'en_proceso' ? 'En proceso' : 'Pendiente' }}</span>
            @if($o->equipo_parado && !$o->parada_fin)<span class="text-danger fw-bold">Equipo parado desde {{ $f($o->parada_inicio) }}</span>@endif
            <span class="{{ $vencida ? 'text-danger fw-bold' : 'text-body-secondary' }}">
                Compromiso: {{ $o->fecha_compromiso ? $f($o->fecha_compromiso) : 'sin definir' }}@if($vencida) · vencido @endif
            </span>
        </a>
    @empty
        <p class="text-body-secondary">No tenés órdenes asignadas para trabajar.</p>
    @endforelse
</section>

{{-- 2. Seguimiento de las fallas que avisé --}}
<section id="avisadas" class="mb-4">
    <h2 class="h4">Las que avisé</h2>
    <p class="text-body-secondary mb-2">Las fallas que cargaste: las abiertas y las cerradas en los últimos 60 días. Tocá una para ver el detalle.</p>
    @forelse($avisadas as $o)
        @php [$texto, $color] = $situacion($o); @endphp
        <a class="card card-body mb-2 text-decoration-none text-body" href="{{ route('mantenimiento.ordenes.ver', $o->id) }}">
            <div class="d-flex justify-content-between gap-2">
                <strong>OT-{{ $o->id }} · {{ $o->titulo }}</strong>
                <span class="text-body-secondary text-nowrap small">{{ $f($o->created_at) }}</span>
            </div>
            <span>{{ $equipo($o) }}</span>
            <span><span class="badge bg-{{ $color }}">{{ $texto }}</span></span>
        </a>
    @empty
        <p class="text-body-secondary">No avisaste fallas en los últimos 60 días. Si ves algo mal en un equipo, tocá <a href="{{ route('mantenimiento.ordenes.nueva') }}">Avisar una falla</a>.</p>
    @endforelse
</section>
@endsection
