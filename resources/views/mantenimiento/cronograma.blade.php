@extends('layouts.app')
@section('content')
@php
    $meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $letras = ['D','L','M','M','J','V','S'];
    $titulo = ucfirst($meses[$mes->month - 1]).' '.$mes->year;
    $filtros = array_filter(['tipo' => request('tipo'), 'buscar' => request('buscar')]);
    $verAtrasados = $mes->endOfMonth()->toDateString() >= $hoy && collect($atrasados)->isNotEmpty();
    $estilos = [
        'hecha' => ['✓', 'Hecho'], 'vencida' => ['!', 'Vencido'], 'proxima' => ['P', 'Pendiente'], 'al_dia' => ['P', 'Pendiente'],
        'prevista' => ['·', 'Previsto (según la frecuencia)'],
    ];
@endphp
<h1>Cronograma de mantenimiento</h1>
@include('mantenimiento.nav')

<div class="d-flex flex-wrap align-items-center gap-2 mb-2">
    <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.cronograma', ['mes' => $mes->subMonth()->format('Y-m')] + $filtros) }}" aria-label="Mes anterior">‹</a>
    <strong class="fs-5 px-1">{{ $titulo }}</strong>
    <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.cronograma', ['mes' => $mes->addMonth()->format('Y-m')] + $filtros) }}" aria-label="Mes siguiente">›</a>
    @if($mes->format('Y-m') !== substr($hoy, 0, 7))<a class="btn btn-link" href="{{ route('mantenimiento.cronograma', $filtros) }}">Ir a hoy</a>@endif
    <form class="d-flex flex-wrap gap-2 ms-md-auto">
        <input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}">
        <select class="form-select w-auto" name="tipo" aria-label="Tipo de máquina">
            <option value="">Todos los tipos</option>
            <option value="sin" @selected(request('tipo') === 'sin')>Sin tipo</option>
            @foreach($tipos as $t)<option value="{{ $t->id }}" @selected((string) request('tipo') === (string) $t->id)>{{ $t->nombre }}</option>@endforeach
        </select>
        <input class="form-control w-auto" name="buscar" value="{{ request('buscar') }}" placeholder="Número o nombre" aria-label="Buscar equipo">
        <button class="btn btn-primary">Filtrar</button>
    </form>
</div>

<div class="d-flex flex-wrap gap-3 small mb-2 crono-leyenda">
    <span><span class="crono-chip crono-hecha">✓</span> Hecho</span>
    <span><span class="crono-chip crono-pendiente">P</span> Pendiente</span>
    <span><span class="crono-chip crono-vencida">!</span> Vencido</span>
    <span><span class="crono-chip crono-prevista">·</span> Previsto (según la frecuencia)</span>
    <span><span class="crono-chip crono-orden">OT</span> Compromiso de una orden</span>
    <span><span class="crono-muestra crono-parada"></span> Equipo parado</span>
    <span><span class="crono-muestra crono-nolab"></span> No laborable</span>
</div>
@if($editar)<p class="small text-body-secondary">Tocá un preventivo pendiente o vencido para cambiarle la fecha (en la PC también lo podés arrastrar a otro día). Se pide el motivo y queda en el historial.</p>@endif

@if($maquinas->isEmpty())
    <p class="text-body-secondary">No hay preventivos, compromisos ni paradas en {{ $titulo }} con estos filtros.</p>
@else
<div class="table-responsive crono-marco">
<table class="table table-sm table-bordered crono mb-0">
    <thead>
        <tr>
            <th class="crono-equipo" scope="col">Equipo</th>
            @if($verAtrasados)<th scope="col" class="text-center text-danger crono-dia" title="Vencidos de meses anteriores">Atras.</th>@endif
            @foreach($dias as $d)
                @php $f = $d->toDateString(); @endphp
                <th scope="col" class="text-center crono-dia {{ $f === $hoy ? 'crono-hoy' : '' }} {{ isset($noLaborables[$f]) ? 'crono-nolab' : ($d->isWeekend() ? 'crono-finde' : '') }}" title="{{ $noLaborables[$f] ?? '' }}">
                    <small class="d-block fw-normal">{{ $letras[$d->dayOfWeek] }}</small>{{ $d->day }}
                </th>
            @endforeach
        </tr>
    </thead>
    <tbody>
    @foreach($maquinas as $m)
        <tr>
            <th scope="row" class="crono-equipo fw-normal">
                @if($m->id)<a href="{{ route('mantenimiento.maquinas.ver', $m->id) }}">{{ $m->numero }}</a> <span class="text-body-secondary">{{ \Illuminate\Support\Str::limit($m->nombre, 22) }}</span>@else<span class="text-body-secondary">{{ $m->nombre }}</span>@endif
                @if($m->bloqueo)<span class="text-danger" title="Equipo {{ $m->bloqueo === 'frenada' ? 'frenado' : 'en reparación' }}">●</span>@endif
            </th>
            @if($verAtrasados)
                <td class="text-center">
                    @foreach($atrasados[$m->id] ?? [] as $i)
                        <button type="button" class="crono-chip crono-vencida" data-mover="{{ $editar ? 1 : 0 }}" data-tarea="{{ $i['id'] }}" data-version="{{ $i['version'] }}" data-nombre="{{ $i['nombre'] }}" data-equipo="{{ $m->numero }} · {{ $m->nombre }}" data-fecha="{{ $i['fecha'] }}" data-maquina="{{ $m->id }}" @if($editar) draggable="true" @endif title="{{ $i['nombre'] }} · vencido el {{ \Illuminate\Support\Carbon::parse($i['fecha'])->format('d/m/Y') }}">!</button>
                    @endforeach
                </td>
            @endif
            @foreach($dias as $d)
                @php $f = $d->toDateString(); $items = $celdas[$m->id][$f] ?? []; @endphp
                <td class="text-center crono-celda {{ !empty($paradas[$m->id][$f]) ? 'crono-parada' : (isset($noLaborables[$f]) ? 'crono-nolab' : '') }} {{ $f === $hoy ? 'crono-hoy' : '' }}" data-fecha="{{ $f }}" data-maquina="{{ $m->id }}">
                    @foreach($items as $i)
                        @if($i['tipo'] === 'orden')
                            <a class="crono-chip crono-orden {{ $i['estado'] === 'vencida' ? 'crono-orden-vencida' : '' }}" href="{{ route('mantenimiento.ordenes.ver', $i['id']) }}" title="OT-{{ $i['id'] }} · {{ $i['nombre'] }}{{ $i['estado'] === 'vencida' ? ' · compromiso vencido' : '' }}">OT</a>
                        @else
                            @php [$simbolo, $etiqueta] = $estilos[$i['estado']]; $clase = in_array($i['estado'], ['proxima', 'al_dia']) ? 'pendiente' : $i['estado']; @endphp
                            @if($i['mover'] && $editar)
                                <button type="button" class="crono-chip crono-{{ $clase }} {{ !empty($i['reprogramada']) ? 'crono-reprog' : '' }}" data-mover="1" draggable="true" data-tarea="{{ $i['id'] }}" data-version="{{ $i['version'] }}" data-nombre="{{ $i['nombre'] }}" data-equipo="{{ $m->numero }} · {{ $m->nombre }}" data-fecha="{{ $i['fecha'] }}" data-maquina="{{ $m->id }}" title="{{ $i['nombre'] }} · {{ $etiqueta }}{{ !empty($i['reprogramada']) ? ' · reprogramado' : '' }}">{{ $simbolo }}</button>
                            @else
                                <span class="crono-chip crono-{{ $clase }} {{ !empty($i['reprogramada']) ? 'crono-reprog' : '' }}" title="{{ $i['nombre'] }} · {{ $etiqueta }}{{ !empty($i['quien']) ? ' por '.$i['quien'] : '' }}{{ !empty($i['reprogramada']) ? ' · reprogramado' : '' }}">{{ $simbolo }}</span>
                            @endif
                        @endif
                    @endforeach
                </td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th class="crono-equipo fw-normal small" scope="row">Pendientes por día</th>
            @if($verAtrasados)<td class="text-center small text-danger">{{ collect($atrasados)->only($maquinas->pluck('id')->all())->flatten(1)->count() }}</td>@endif
            @foreach($dias as $d)<td class="text-center small {{ ($carga[$d->toDateString()] ?? 0) >= 5 ? 'fw-bold' : 'text-body-secondary' }}">{{ $carga[$d->toDateString()] ?? '' }}</td>@endforeach
        </tr>
    </tfoot>
</table>
</div>
<p class="small text-body-secondary mt-2">{{ $maquinas->count() }} {{ $maquinas->count() === 1 ? 'equipo' : 'equipos' }} con actividad en {{ $titulo }}. Los previstos se calculan con la frecuencia desde la próxima fecha; si un preventivo se hace otro día, se recalculan.</p>
@endif

@if($editar)
<dialog id="crono-mover" class="crono-dialogo" aria-labelledby="crono-mover-titulo">
        <form method="post" data-url="{{ route('mantenimiento.cronograma.mover', ['tarea' => '__ID__']) }}">
            @csrf
            <input type="hidden" name="version"><input type="hidden" name="tarea_id">
            <input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}">
            @foreach($filtros as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <div class="d-flex justify-content-between align-items-start mb-2"><h2 class="fs-5 mb-0" id="crono-mover-titulo">Cambiar fecha del preventivo</h2><button type="button" class="btn-close" data-cerrar aria-label="Cerrar"></button></div>
            <div>
                <p class="mb-1"><strong data-campo="nombre"></strong></p>
                <p class="text-body-secondary mb-3"><span data-campo="equipo"></span> · fecha actual: <span data-campo="fecha"></span></p>
                <label class="form-label" for="crono-fecha">Nueva fecha *</label>
                <input id="crono-fecha" class="form-control mb-3" type="date" name="fecha" min="{{ $hoy }}" required>
                <label class="form-label" for="crono-motivo">Motivo *</label>
                <textarea id="crono-motivo" class="form-control" name="motivo" rows="2" minlength="5" maxlength="1000" required placeholder="Ej.: el equipo está en producción ese día; falta el repuesto"></textarea>
                <small class="text-body-secondary">Cambia solo la próxima vez. Cuando se registre hecho, la siguiente se calcula con la frecuencia.</small>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3"><button type="button" class="btn btn-outline-secondary" data-cerrar>Cancelar</button><button class="btn btn-primary">Guardar fecha</button></div>
        </form>
</dialog>
@endif

<style>
.crono-marco { max-height: 75vh; }
.crono { font-size: .8rem; }
.crono th, .crono td { padding: 2px; vertical-align: middle; }
.crono-equipo { position: sticky; left: 0; z-index: 2; background: var(--bs-body-bg); min-width: 150px; max-width: 190px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.crono thead th { position: sticky; top: 0; z-index: 1; background: var(--bs-body-bg); }
.crono thead th.crono-equipo { z-index: 3; }
.crono-dia { min-width: 30px; }
.crono-celda { min-width: 30px; height: 30px; }
.crono-finde { background: #f3f5f7 !important; }
.crono-nolab { background: #e9ecef !important; }
.crono-parada { background: #f8d7da !important; }
.crono-hoy { box-shadow: inset 0 0 0 2px #1678b8; }
.crono-chip { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 3px; margin: 1px; border-radius: 4px; font-size: .7rem; font-weight: 700; line-height: 1; border: 1px solid transparent; text-decoration: none; }
button.crono-chip { cursor: pointer; }
button.crono-chip[draggable=true] { cursor: grab; }
.crono-hecha { background: #198754; color: #fff; }
.crono-pendiente { background: #1678b8; color: #fff; }
.crono-vencida { background: #dc3545; color: #fff; }
.crono-prevista { background: #fff; color: #5c6670; border-color: #8a96a3; border-style: dashed; }
.crono-orden { background: #fff3cd; color: #664d03; border-color: #d69b17; }
.crono-orden-vencida { background: #f8d7da; color: #842029; border-color: #dc3545; }
.crono-reprog { outline: 2px solid #6f42c1; outline-offset: 1px; }
.crono-muestra { display: inline-block; width: 14px; height: 14px; border: 1px solid #ced4da; vertical-align: middle; }
.crono-celda.crono-destino { background: #cfe2ff !important; }
.crono-dialogo { border: 0; border-radius: .5rem; padding: 1rem; width: min(480px, 94vw); box-shadow: 0 .5rem 2rem rgba(0,0,0,.25); }
.crono-dialogo::backdrop { background: rgba(0,0,0,.4); }
@media (max-width: 576px) { .crono-equipo { min-width: 105px; max-width: 120px; } }
</style>
<script>
// Lleva la grilla hasta el día de hoy (útil en el celular).
document.addEventListener('DOMContentLoaded', () => {
    const marco = document.querySelector('.crono-marco'), hoy = marco && marco.querySelector('thead .crono-hoy'), eq = marco && marco.querySelector('thead .crono-equipo');
    if (hoy && eq) marco.scrollLeft = Math.max(0, hoy.offsetLeft - eq.offsetWidth - 2 * hoy.offsetWidth);
});
</script>
@if($editar)
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('crono-mover'); if (!modalEl || !modalEl.showModal) return;
    const form = modalEl.querySelector('form');
    modalEl.querySelectorAll('[data-cerrar]').forEach(b => b.addEventListener('click', () => modalEl.close()));
    const ddmm = f => f ? f.split('-').reverse().join('/') : 'sin fecha';
    const abrir = (d, nueva) => {
        form.action = form.dataset.url.replace('__ID__', d.tarea);
        form.version.value = d.version; form.tarea_id.value = d.tarea;
        modalEl.querySelector('[data-campo=nombre]').textContent = d.nombre;
        modalEl.querySelector('[data-campo=equipo]').textContent = d.equipo;
        modalEl.querySelector('[data-campo=fecha]').textContent = ddmm(d.fecha);
        form.fecha.value = nueva || ''; form.motivo.value = ''; modalEl.showModal();
        setTimeout(() => (nueva ? form.motivo : form.fecha).focus(), 300);
    };
    document.querySelectorAll('[data-mover="1"]').forEach(b => {
        b.addEventListener('click', () => abrir(b.dataset));
        b.addEventListener('dragstart', ev => { ev.dataTransfer.setData('text/plain', JSON.stringify(b.dataset)); ev.dataTransfer.effectAllowed = 'move'; });
    });
    const hoy = '{{ $hoy }}';
    document.querySelectorAll('.crono-celda').forEach(c => {
        c.addEventListener('dragover', ev => { if (c.dataset.fecha >= hoy) { ev.preventDefault(); c.classList.add('crono-destino'); } });
        c.addEventListener('dragleave', () => c.classList.remove('crono-destino'));
        c.addEventListener('drop', ev => {
            ev.preventDefault(); c.classList.remove('crono-destino');
            let d; try { d = JSON.parse(ev.dataTransfer.getData('text/plain')); } catch (e) { return; }
            if (d.maquina !== c.dataset.maquina) { alert('Solo se puede mover dentro del mismo equipo.'); return; }
            if (c.dataset.fecha !== d.fecha) abrir(d, c.dataset.fecha);
        });
    });
    @if($errors->any() && old('tarea_id'))
        const b = document.querySelector('[data-mover="1"][data-tarea="{{ (int) old('tarea_id') }}"]');
        if (b) { abrir(b.dataset, @json(old('fecha'))); form.motivo.value = @json(old('motivo')); }
    @endif
});
</script>
@endif
@endsection
