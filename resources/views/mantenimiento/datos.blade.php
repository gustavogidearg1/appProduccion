@extends('layouts.app')
@section('content')
@php
    $pct = fn ($a, $b) => $b ? (int) round($a * 100 / $b) : 0;
    $conFecha = $avance['tareas_total'] - $avance['tareas_sin'];
    $conTipo = $avance['maquinas_total'] - $avance['maquinas_sin_tipo'];
    $completas = $avance['maquinas_total'] - $avance['maquinas_incompletas'];
    $hoy = today()->toDateString();
@endphp
<h1>Datos faltantes</h1>
@include('mantenimiento.nav')
<p class="text-body-secondary">Completá en tandas lo que hoy figura «sin dato». Cada fila se guarda sola. Lo que no se sabe se deja vacío: no inventes fechas ni datos.</p>

<div class="row g-2 mb-3">
    @foreach([['Preventivos con fecha', $conFecha, $avance['tareas_total']], ['Máquinas con tipo', $conTipo, $avance['maquinas_total']], ['Máquinas con datos completos', $completas, $avance['maquinas_total']]] as [$t, $a, $b])
        <div class="col-md-4">
            <div class="card card-body py-2">
                <div class="d-flex justify-content-between"><span>{{ $t }}</span><strong>{{ $a }} de {{ $b }}</strong></div>
                <div class="progress mt-1" role="progressbar" aria-label="{{ $t }}" aria-valuenow="{{ $pct($a, $b) }}" aria-valuemin="0" aria-valuemax="100" style="height:8px"><div class="progress-bar {{ $pct($a, $b) === 100 ? 'bg-success' : '' }}" style="width: {{ $pct($a, $b) }}%"></div></div>
            </div>
        </div>
    @endforeach
</div>

<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link {{ $vista === 'preventivos' ? 'active' : '' }}" href="{{ route('mantenimiento.datos', array_filter(['vista' => 'preventivos', 'tipo' => request('tipo'), 'buscar' => request('buscar')])) }}">Preventivos sin fecha <span class="badge bg-secondary">{{ $avance['tareas_sin'] }}</span></a></li>
    <li class="nav-item"><a class="nav-link {{ $vista === 'maquinas' ? 'active' : '' }}" href="{{ route('mantenimiento.datos', array_filter(['vista' => 'maquinas', 'tipo' => request('tipo'), 'buscar' => request('buscar')])) }}">Datos de máquinas <span class="badge bg-secondary">{{ $avance['maquinas_incompletas'] }}</span></a></li>
</ul>

<form class="row g-2 mb-3">
    <input type="hidden" name="vista" value="{{ $vista }}">
    <div class="col-6 col-md-3">
        <select class="form-select" name="tipo" aria-label="Tipo de máquina">
            <option value="">Todos los tipos</option>
            <option value="sin" @selected(request('tipo') === 'sin')>Sin tipo</option>
            @foreach($tipos as $t)<option value="{{ $t->id }}" @selected((string) request('tipo') === (string) $t->id)>{{ $t->nombre }}</option>@endforeach
        </select>
    </div>
    <div class="col-6 col-md-3"><input class="form-control" name="buscar" value="{{ request('buscar') }}" placeholder="Número o nombre" aria-label="Buscar equipo"></div>
    <div class="col-12 col-md-2"><button class="btn btn-primary w-100">Filtrar</button></div>
</form>

@if($vista === 'preventivos')
    <p class="small text-body-secondary">Para cada tarea elegí una opción: <strong>se hizo por última vez el…</strong> (la próxima la calcula la app con la frecuencia) o <strong>no se sabe: hacerla por primera vez el…</strong> (hoy o más adelante). Así entra en «Mis tareas».</p>
    @forelse($maquinas as $m)
        @php $lista = $tareas[$m->id] ?? collect(); @endphp
        <div class="card mb-3" data-equipo="{{ $m->id }}">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2">
                <strong><a href="{{ route('mantenimiento.maquinas.ver', $m->id) }}">{{ $m->numero }} · {{ $m->nombre }}</a></strong>
                <span class="text-body-secondary">{{ $m->tipo_nombre ?: 'Sin tipo' }} · {{ $lista->count() }} {{ $lista->count() === 1 ? 'tarea' : 'tareas' }} sin fecha</span>
            </div>
            <div class="card-body">
                @if($lista->count() > 1)
                    <details class="mb-3">
                        <summary>¿Nadie sabe cuándo se hicieron? Programar todas juntas</summary>
                        <form method="post" action="{{ route('mantenimiento.datos.tareas-equipo', $m->id) }}" class="row g-2 mt-1 align-items-end" data-fila="equipo">
                            @csrf
                            <div class="col-7 col-md-4"><label class="form-label small" for="eq-{{ $m->id }}">Hacerlas por primera vez el</label><input id="eq-{{ $m->id }}" class="form-control" type="date" name="fecha" min="{{ $hoy }}" required></div>
                            <div class="col-5 col-md-3"><button class="btn btn-outline-primary w-100">Aplicar a las {{ $lista->count() }}</button></div>
                            <div class="col-12 small" data-estado role="status"></div>
                        </form>
                    </details>
                @endif
                @foreach($lista as $t)
                    <form method="post" action="{{ route('mantenimiento.datos.tarea', $t->id) }}" class="{{ $loop->first && $lista->count() < 2 ? "" : "border-top pt-2 mt-2" }}" data-fila="tarea">
                        @csrf
                        <input type="hidden" name="version" value="{{ $t->version }}">
                        <fieldset>
                            <div class="d-flex flex-wrap justify-content-between gap-1">
                                <strong>{{ $t->nombre }}</strong>
                                <small class="text-body-secondary">{{ $t->frecuencia_dias ? 'Cada '.$t->frecuencia_dias.' días' : 'Sin frecuencia en días' }}{{ $t->frecuencia_detalle ? ' · '.$t->frecuencia_detalle : '' }}</small>
                            </div>
                            <div class="row g-2 align-items-end mt-0">
                                <div class="col-12 col-md-5">
                                    @if($t->frecuencia_dias)
                                        <div class="form-check"><input class="form-check-input" type="radio" name="modo" value="ultima" id="u-{{ $t->id }}" checked data-modo><label class="form-check-label" for="u-{{ $t->id }}">Se hizo por última vez el</label></div>
                                        <div class="form-check"><input class="form-check-input" type="radio" name="modo" value="proxima" id="p-{{ $t->id }}" data-modo><label class="form-check-label" for="p-{{ $t->id }}">No se sabe: hacerla por primera vez el</label></div>
                                    @else
                                        <input type="hidden" name="modo" value="proxima"><span class="small">Hacerla por primera vez el</span>
                                    @endif
                                </div>
                                <div class="col-7 col-md-4"><input class="form-control" type="date" name="fecha" required aria-label="Fecha para {{ $t->nombre }}" @if($t->frecuencia_dias) max="{{ $hoy }}" @else min="{{ $hoy }}" @endif></div>
                                <div class="col-5 col-md-3"><button class="btn btn-success w-100">Guardar</button></div>
                            </div>
                        </fieldset>
                        <div class="small mt-1" data-estado role="status"></div>
                    </form>
                @endforeach
            </div>
        </div>
    @empty
        <p class="text-success">No quedan preventivos sin fecha con estos filtros.</p>
    @endforelse
@else
    <p class="small text-body-secondary">El horómetro es la lectura de hoy. Si no se ve o el equipo no tiene, dejalo vacío.</p>
    @forelse($maquinas as $m)
        <form method="post" action="{{ route('mantenimiento.datos.maquina', $m->id) }}" class="card card-body mb-2" data-fila="maquina">
            @csrf
            <input type="hidden" name="version" value="{{ $m->version }}">
            <div class="d-flex justify-content-between gap-2 mb-2"><strong><a href="{{ route('mantenimiento.maquinas.ver', $m->id) }}">{{ $m->numero }} · {{ $m->nombre }}</a></strong><small class="text-body-secondary">{{ $m->marca }}</small></div>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-3"><label class="form-label small" for="ti-{{ $m->id }}">Tipo</label>
                    <select id="ti-{{ $m->id }}" class="form-select {{ $m->tipo_maquina_id ? '' : 'border-warning' }}" name="tipo_maquina_id"><option value="">Sin tipo</option>@foreach($tipos as $t)<option value="{{ $t->id }}" @selected($m->tipo_maquina_id == $t->id)>{{ $t->nombre }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><label class="form-label small" for="se-{{ $m->id }}">N.º de serie</label><input id="se-{{ $m->id }}" class="form-control" name="serie" maxlength="120" value="{{ $m->serie }}" placeholder="sin dato"></div>
                <div class="col-6 col-md-2"><label class="form-label small" for="mo-{{ $m->id }}">Modelo</label><input id="mo-{{ $m->id }}" class="form-control" name="modelo" maxlength="120" value="{{ $m->modelo }}" placeholder="sin dato"></div>
                <div class="col-6 col-md-1"><label class="form-label small" for="an-{{ $m->id }}">Año</label><input id="an-{{ $m->id }}" class="form-control" name="anio" type="number" min="1900" max="{{ now()->year }}" inputmode="numeric" value="{{ $m->anio }}" placeholder="—"></div>
                <div class="col-6 col-md-2"><label class="form-label small" for="ho-{{ $m->id }}">Horómetro</label><input id="ho-{{ $m->id }}" class="form-control" name="horometro" type="number" step="0.1" min="0" inputmode="decimal" value="{{ $m->horometro }}" placeholder="sin dato"></div>
                <div class="col-12 col-md-2"><button class="btn btn-success w-100">Guardar</button></div>
            </div>
            <div class="small mt-1" data-estado role="status"></div>
        </form>
    @empty
        <p class="text-success">No quedan máquinas con datos faltantes con estos filtros.</p>
    @endforelse
@endif
{{ $maquinas->links() }}

<script>
// Fecha: "última vez" no puede ser futura; "primera vez" no puede ser pasada.
document.querySelectorAll('[data-modo]').forEach(r => r.addEventListener('change', () => {
    const f = r.form.querySelector('input[name=fecha]'), hoy = '{{ $hoy }}';
    if (r.value === 'ultima') { f.max = hoy; f.removeAttribute('min'); } else { f.min = hoy; f.removeAttribute('max'); }
    if (f.value && ((r.value === 'ultima' && f.value > hoy) || (r.value === 'proxima' && f.value < hoy))) f.value = '';
}));
// Cada fila se guarda sola, sin recargar la página.
document.querySelectorAll('form[data-fila]').forEach(form => form.addEventListener('submit', async ev => {
    ev.preventDefault();
    const estado = form.querySelector('[data-estado]'), boton = form.querySelector('button');
    boton.disabled = true; estado.className = 'small mt-1 text-body-secondary'; estado.textContent = 'Guardando…';
    try {
        const r = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        const j = await r.json().catch(() => ({}));
        if (r.ok) {
            estado.className = 'small mt-1 text-success fw-bold'; estado.textContent = '✓ ' + j.mensaje;
            if (form.dataset.fila === 'maquina') { form.querySelector('[name=version]').value = j.version; boton.disabled = false; }
            else if (form.dataset.fila === 'tarea') { form.querySelector('fieldset').disabled = true; }
            else { form.closest('[data-equipo]').querySelectorAll('form[data-fila=tarea] fieldset').forEach(f => f.disabled = true); }
        } else {
            boton.disabled = false; estado.className = 'small mt-1 text-danger';
            estado.textContent = r.status === 419 ? 'La sesión venció: recargá la página.' : (j.errors ? Object.values(j.errors).flat().join(' ') : 'No se pudo guardar. Probá de nuevo.');
        }
    } catch (e) { boton.disabled = false; estado.className = 'small mt-1 text-danger'; estado.textContent = 'Sin conexión: no se guardó. Probá de nuevo.'; }
}));
</script>
@endsection
