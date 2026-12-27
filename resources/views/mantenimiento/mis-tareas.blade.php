@extends('layouts.app')
@section('content')
@php
    $f = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : 'sin dato';
    $hoyC = \Illuminate\Support\Carbon::parse($hoy);
    $vencidos = $preventivos->filter(fn ($t) => $t->prevision['estado'] === 'vencida');
    $semana = $preventivos->filter(fn ($t) => $t->prevision['estado'] === 'proxima');
    $decidir = $porLiberar->count() + $sinResponsable->count() + $sinDecision->count() + $frenados->count();
    $colorPrioridad = ['alta' => 'danger', 'media' => 'warning text-dark', 'baja' => 'secondary'];
@endphp
<h1>Mis tareas <small class="text-body-secondary fs-5">· {{ $hoyC->format('d/m/Y') }}</small></h1>
@include('mantenimiento.nav')

<div class="d-flex flex-wrap gap-2 mb-4">
    <a class="btn btn-outline-primary" href="#mis-ordenes">Mis órdenes <span class="badge bg-primary">{{ $misOrdenes->count() }}</span></a>
    @if($editar)
        <a class="btn btn-outline-primary" href="#preventivos">Preventivos <span class="badge {{ $vencidos->isNotEmpty() ? 'bg-danger' : 'bg-primary' }}">{{ $preventivos->count() }}</span></a>
        <a class="btn btn-outline-primary" href="#decidir">Para decidir <span class="badge {{ $decidir ? 'bg-warning text-dark' : 'bg-primary' }}">{{ $decidir }}</span></a>
    @endif
</div>

{{-- 1. Órdenes asignadas a quien entra --}}
<section id="mis-ordenes" class="mb-4">
    <h2 class="h4">Mis órdenes</h2>
    @forelse($misOrdenes as $o)
        @php $vencida = $o->fecha_compromiso && $o->fecha_compromiso < $hoy; @endphp
        <a class="card card-body mb-2 text-decoration-none text-body {{ $vencida ? 'border-danger' : '' }}" href="{{ route('mantenimiento.ordenes.ver', $o->id) }}">
            <div class="d-flex justify-content-between gap-2">
                <strong>OT-{{ $o->id }} · {{ $o->titulo }}</strong>
                <span class="badge bg-{{ $colorPrioridad[$o->prioridad] ?? 'secondary' }} align-self-start">{{ ucfirst($o->prioridad) }}</span>
            </div>
            <span>{{ $o->numero ? $o->numero.' · '.$o->maquina_nombre : 'General de planta' }} · {{ $o->estado === 'en_proceso' ? 'En proceso' : 'Pendiente' }}</span>
            @if($o->equipo_parado && !$o->parada_fin)<span class="text-danger fw-bold">Equipo parado desde {{ $f($o->parada_inicio) }}</span>@endif
            <span class="{{ $vencida ? 'text-danger fw-bold' : 'text-body-secondary' }}">
                Compromiso: {{ $o->fecha_compromiso ? $f($o->fecha_compromiso) : 'sin definir' }}@if($vencida) · vencido @endif
            </span>
        </a>
    @empty
        <p class="text-body-secondary">No tenés órdenes asignadas.
            @unless($editar) Si tenés que hacer el control de un equipo, entrá a <a href="{{ route('mantenimiento.controles') }}">Control de equipos</a>.@endunless
        </p>
    @endforelse
</section>

@if($editar)
{{-- 2. Preventivos: los ve todo Mantenimiento y cualquiera los registra --}}
<section id="preventivos" class="mb-4">
    <h2 class="h4">Preventivos para hacer</h2>
    <p class="text-body-secondary mb-2">Vencidos y los que vencen en los próximos 7 días. Los ve todo Mantenimiento: el que lo hace, lo registra.</p>
    @if($preventivos->count() > 5)
        <input type="search" class="form-control mb-3" placeholder="Buscar equipo o tarea" aria-label="Buscar equipo o tarea" data-filtro-prev>
    @endif
    @foreach([['Vencidos', $vencidos, 'danger'], ['Próximos 7 días', $semana, 'warning']] as [$titulo, $lista, $color])
        @if($lista->isNotEmpty())
            <h3 class="h6 text-uppercase text-{{ $color }} mt-3">{{ $titulo }} ({{ $lista->count() }})</h3>
            @foreach($lista as $t)
                @php
                    $fecha = \Illuminate\Support\Carbon::parse($t->prevision['fecha']);
                    $dias = (int) abs($hoyC->diffInDays($fecha));
                    $abierto = (string) old('tarea_form') === (string) $t->id;
                @endphp
                <div class="card card-body mb-2 border-{{ $color }}" data-prev="{{ \Illuminate\Support\Str::lower($t->numero.' '.$t->maquina_nombre.' '.$t->nombre) }}">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <strong>{{ $t->nombre }}</strong><br>
                            <a href="{{ route('mantenimiento.maquinas.ver', $t->maquina_id) }}">{{ $t->numero }} · {{ $t->maquina_nombre }}</a>
                        </div>
                        <span class="badge bg-{{ $color }} {{ $color === 'warning' ? 'text-dark' : '' }} align-self-start text-wrap">
                            @if($t->prevision['estado'] === 'vencida') Venció hace {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                            @elseif($dias === 0) Vence hoy
                            @else Vence el {{ $fecha->format('d/m') }} @endif
                        </span>
                    </div>
                    <small class="text-body-secondary">
                        {{ $t->frecuencia_dias ? 'Cada '.$t->frecuencia_dias.' días' : 'Sin frecuencia en días' }}{{ $t->frecuencia_detalle ? ' · '.$t->frecuencia_detalle : '' }}
                        · Última vez: {{ $t->ultima ? $f($t->ultima) : 'sin registro' }}
                    </small>
                    @if($t->instrucciones)
                        <details class="mt-1"><summary>Ver instrucciones</summary><p class="mb-0 mt-1" style="white-space:pre-wrap">{{ $t->instrucciones }}</p></details>
                    @endif
                    <details class="mt-2" @if($abierto) open @endif>
                        <summary class="btn btn-success">Registrar hecho</summary>
                        <form method="post" action="{{ route('mantenimiento.registros.crear', [$t->maquina_id, $t->id]) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="version" value="{{ $t->version }}">
                            <input type="hidden" name="tarea_form" value="{{ $t->id }}">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label" for="int-{{ $t->id }}">¿Qué se hizo? *</label>
                                    <textarea id="int-{{ $t->id }}" class="form-control" name="intervencion" rows="2" required maxlength="10000">{{ $abierto ? old('intervencion') : '' }}</textarea>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-sin-novedades="int-{{ $t->id }}">Hecho según instrucciones, sin novedades</button>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="fec-{{ $t->id }}">Fecha *</label>
                                    <input id="fec-{{ $t->id }}" class="form-control" type="date" name="fecha" max="{{ $hoy }}" value="{{ $abierto ? old('fecha', $hoy) : $hoy }}" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="hor-{{ $t->id }}">Horas (opcional)</label>
                                    <input id="hor-{{ $t->id }}" class="form-control" type="number" name="horas" step="0.25" min="0" inputmode="decimal" value="{{ $abierto ? old('horas') : '' }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="rep-{{ $t->id }}">Repuestos o insumos (opcional)</label>
                                    <input id="rep-{{ $t->id }}" class="form-control" name="repuestos" maxlength="10000" placeholder="Ej.: 0,5 kg de grasa" value="{{ $abierto ? old('repuestos') : '' }}">
                                </div>
                                <div class="col-12 form-check ms-1">
                                    <input class="form-check-input" type="checkbox" name="falla" value="1" id="fal-{{ $t->id }}" @checked($abierto && old('falla'))>
                                    <label class="form-check-label" for="fal-{{ $t->id }}">Encontré una falla: después de guardar, registrar la orden</label>
                                </div>
                            </div>
                            <button class="btn btn-success mt-2 w-100">Guardar preventivo</button>
                        </form>
                    </details>
                </div>
            @endforeach
        @endif
    @endforeach
    @if($preventivos->isEmpty())<p class="text-success">No hay preventivos vencidos ni para esta semana.</p>@endif
    @if($sinFecha)
        <div class="alert alert-secondary mt-3 mb-0">
            <strong>{{ $sinFecha }} {{ $sinFecha === 1 ? 'preventivo' : 'preventivos' }} sin fecha:</strong> {{ $sinFecha === 1 ? 'no tiene' : 'no tienen' }} registro ni fecha inicial, así que no se sabe cuándo {{ $sinFecha === 1 ? 'toca' : 'tocan' }}.
            Cargá cuándo se hizo por última vez desde
            <a href="{{ route('mantenimiento.index', ['situacion' => 'sin_registro']) }}">Preventivo y máquinas</a>.
        </div>
    @endif
</section>

{{-- 3. Lo que espera una decisión del supervisor --}}
<section id="decidir" class="mb-4">
    <h2 class="h4">Para decidir</h2>
    @if(!$decidir)<p class="text-success">Nada pendiente de decisión.</p>@endif
    @if($porLiberar->isNotEmpty())
        <h3 class="h6 text-uppercase mt-3">Terminadas, falta probar y liberar ({{ $porLiberar->count() }})</h3>
        @foreach($porLiberar as $o)
            <a class="card card-body mb-2 text-decoration-none text-body" href="{{ route('mantenimiento.ordenes.ver', $o->id) }}"><strong>OT-{{ $o->id }} · {{ $o->titulo }}</strong><span>{{ $o->numero ? $o->numero.' · '.$o->maquina_nombre : 'General de planta' }} · {{ $o->responsable_nombre ?: 'sin responsable' }}</span></a>
        @endforeach
    @endif
    @if($sinResponsable->isNotEmpty())
        <h3 class="h6 text-uppercase mt-3">Órdenes sin responsable ({{ $sinResponsable->count() }})</h3>
        @foreach($sinResponsable as $o)
            <a class="card card-body mb-2 text-decoration-none text-body" href="{{ route('mantenimiento.ordenes.ver', $o->id) }}">
                <div class="d-flex justify-content-between gap-2"><strong>OT-{{ $o->id }} · {{ $o->titulo }}</strong><span class="badge bg-{{ $colorPrioridad[$o->prioridad] ?? 'secondary' }} align-self-start">{{ ucfirst($o->prioridad) }}</span></div>
                <span>{{ $o->numero ? $o->numero.' · '.$o->maquina_nombre : 'General de planta' }} · desde {{ $f($o->created_at) }}</span>
            </a>
        @endforeach
    @endif
    @if($sinDecision->isNotEmpty())
        <h3 class="h6 text-uppercase mt-3">Controles con falla, sin decisión ({{ $sinDecision->count() }})</h3>
        @foreach($sinDecision as $x)
            <a class="card card-body mb-2 text-decoration-none text-body" href="{{ route('mantenimiento.controles.ver', $x->id) }}"><strong>{{ $x->numero }} · {{ $x->nombre }}</strong><span>Control del {{ $f($x->fecha) }} · {{ $x->user_nombre }}</span></a>
        @endforeach
    @endif
    @if($frenados->isNotEmpty())
        <h3 class="h6 text-uppercase mt-3">Equipos frenados ({{ $frenados->count() }})</h3>
        @foreach($frenados as $m)
            <a class="card card-body mb-2 text-decoration-none text-body border-danger" href="{{ route('mantenimiento.maquinas.ver', $m->id) }}"><strong>{{ $m->numero }} · {{ $m->nombre }}</strong><span class="text-danger">{{ $m->bloqueo === 'frenada' ? 'Frenado: no usar' : 'En reparación' }} desde {{ $f($m->bloqueo_desde) }}</span>@if($m->bloqueo_motivo)<small class="text-body-secondary">{{ \Illuminate\Support\Str::limit($m->bloqueo_motivo, 140) }}</small>@endif</a>
        @endforeach
    @endif
</section>
@endif

<script>
document.querySelectorAll('[data-sin-novedades]').forEach(b => b.addEventListener('click', () => {
    const t = document.getElementById(b.dataset.sinNovedades);
    if (!t.value.trim()) t.value = 'Realizado según instrucciones, sin novedades.';
    t.focus();
}));
const filtro = document.querySelector('[data-filtro-prev]');
if (filtro) filtro.addEventListener('input', () => {
    const v = filtro.value.trim().toLowerCase();
    document.querySelectorAll('[data-prev]').forEach(c => c.classList.toggle('d-none', v !== '' && !c.dataset.prev.includes(v)));
});
</script>
@endsection
