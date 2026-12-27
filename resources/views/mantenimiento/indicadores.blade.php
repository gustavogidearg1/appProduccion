@extends('layouts.app')
@section('content')
@php
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', '.'), '0'), ',');
    $rango = $desde ? $desde->format('d/m/Y').' al '.$hoy->format('d/m/Y') : 'todo el historial';
    $totalPrev = array_sum($prev);
    $segmentos = [
        ['al_dia', 'Al día', '#198754', 'bi-check-circle'],
        ['proxima', 'Próximos 7 días', '#d69b17', 'bi-clock'],
        ['vencida', 'Vencidos', '#dc3545', 'bi-exclamation-triangle'],
        ['sin_fecha', 'Sin fecha', '#adb5bd', 'bi-question-circle'],
    ];
    $pctFalla = $controles->total ? (int) round($controles->con_falla * 100 / $controles->total) : null;
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <h1>Indicadores de mantenimiento</h1>
    <button type="button" class="btn btn-outline-secondary d-print-none" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimir</button>
</div>
<div class="d-print-none">@include('mantenimiento.nav')</div>

<form class="d-flex flex-wrap align-items-center gap-2 mb-2 d-print-none">
    <label for="periodo" class="form-label mb-0">Período</label>
    <select id="periodo" name="periodo" class="form-select w-auto" onchange="this.form.submit()">
        @foreach($periodos as $k => $v)<option value="{{ $k }}" @selected($periodo === (string) $k)>{{ $v }}</option>@endforeach
    </select>
    <noscript><button class="btn btn-primary">Ver</button></noscript>
</form>
<p class="text-body-secondary small">Período: <strong>{{ $rango }}</strong>. Los datos de estado (preventivos, órdenes abiertas, equipos frenados) son de hoy. Lo que no se cargó figura como «sin dato»: no se estima.</p>

{{-- Números principales --}}
<div class="row g-2 mb-3">
    @foreach([
        ['Preventivos al día', $prevAlDia === null ? 'sin dato' : $prevAlDia.' %', $prevAlDia === null ? 'Ningún preventivo tiene fecha todavía' : ($prev['al_dia'] + $prev['proxima']).' de '.($prev['al_dia'] + $prev['proxima'] + $prev['vencida']).' con fecha · '.$prev['sin_fecha'].' sin fecha', ''],
        ['Órdenes abiertas', $abiertas, $vencidas.' con compromiso vencido · '.$porLiberar.' por liberar', $vencidas ? 'text-danger' : ''],
        ['Órdenes del período', $creadas.' / '.$cerradas, 'Registradas / cerradas', ''],
        ['Tiempo medio de cierre', $cierre['promedio'] === null ? 'sin dato' : $num($cierre['promedio']).' días', $cierre['n'] ? 'Sobre '.$cierre['n'].($cierre['n'] === 1 ? ' orden cargada' : ' órdenes cargadas').' en la app' : 'Sin órdenes cargadas en la app y cerradas', ''],
        ['Horas de parada', $num($paradaTotal).' h', $paradaSinDato ? $paradaSinDato.($paradaSinDato === 1 ? ' orden cerrada' : ' órdenes cerradas').' sin dato de parada' : 'Equipos parados por fallas', ''],
        ['Horas-hombre', $num($hhOrdenes + $hhPreventivos).' h', 'Órdenes '.$num($hhOrdenes).' h · preventivos '.$num($hhPreventivos).' h', ''],
        ['Controles firmados', $controles->total ?? 0, $controles->total ? ($controles->con_falla.' con falla ('.$pctFalla.' %)') : 'Sin controles en el período', ''],
        ['Equipos frenados hoy', $frenados, $frenados ? 'Esperan decisión o reparación' : 'Ninguno', $frenados ? 'text-danger' : ''],
    ] as [$t, $v, $sub, $clase])
        <div class="col-6 col-lg-3">
            <div class="card card-body h-100 py-2 ind-bloque">
                <span class="small text-body-secondary">{{ $t }}</span>
                <strong class="fs-3 {{ $clase }}">{{ $v }}</strong>
                <small class="text-body-secondary">{{ $sub }}</small>
            </div>
        </div>
    @endforeach
</div>

{{-- Preventivos: estado de hoy --}}
<div class="border rounded p-3 mb-3 ind-bloque">
    <h2 class="h6">Estado de los preventivos hoy ({{ $totalPrev }} tareas)</h2>
    @if($totalPrev)
        <div class="d-flex rounded overflow-hidden ind-apilada" role="img" aria-label="@foreach($segmentos as [$k, $l]){{ $l }}: {{ $prev[$k] }}. @endforeach">
            @foreach($segmentos as [$k, $l, $c])
                @if($prev[$k])<div style="width: {{ $prev[$k] * 100 / $totalPrev }}%; background: {{ $c }}" title="{{ $l }}: {{ $prev[$k] }}"></div>@endif
            @endforeach
        </div>
        <div class="d-flex flex-wrap gap-3 mt-2 small">
            @foreach($segmentos as [$k, $l, $c, $i])
                <span><i class="bi {{ $i }}" style="color: {{ $c }}" aria-hidden="true"></i> {{ $l }}: <strong>{{ $prev[$k] }}</strong></span>
            @endforeach
        </div>
        <p class="small text-body-secondary mt-2 mb-0">Preventivos registrados en el período: <strong>{{ $prevRegistrados }}</strong>.
            @if($prev['sin_fecha'] && $editarMant) Las tareas sin fecha se completan en <a href="{{ route('mantenimiento.datos') }}">Datos faltantes</a>.@endif</p>
    @else
        <p class="text-body-secondary small mb-0">No hay tareas preventivas activas.</p>
    @endif
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        @include('mantenimiento.indicadores-barras', ['titulo' => 'Horas de parada por equipo', 'ayuda' => 'Horas dentro del período en que cada equipo estuvo parado por una orden. Las paradas abiertas cuentan hasta ahora.', 'filas' => $parada, 'unidad' => ' h', 'vacio' => 'Sin paradas registradas en el período.'])
    </div>
    <div class="col-lg-6">
        @include('mantenimiento.indicadores-barras', ['titulo' => 'Causas de las fallas', 'ayuda' => 'Órdenes cerradas en el período, según la causa elegida al cerrar.', 'filas' => $causas, 'vacio' => 'Sin órdenes cerradas en el período.'])
    </div>
    <div class="col-lg-6">
        @include('mantenimiento.indicadores-barras', ['titulo' => 'Equipos con más órdenes', 'ayuda' => 'Órdenes registradas en el período por equipo: muestra las fallas que se repiten.', 'filas' => $porEquipo, 'vacio' => 'Sin órdenes de equipos en el período.'])
    </div>
    <div class="col-lg-6">
        <div class="border rounded p-3 h-100 ind-bloque">
            <h2 class="h6 mb-1">Repuestos más usados</h2>
            <p class="small text-body-secondary mb-2">Repuestos cargados en las órdenes del período (sin los quitados).</p>
            @if($repuestos->isEmpty())
                <p class="text-body-secondary small mb-0">Sin repuestos cargados en el período.</p>
            @else
                <table class="table table-sm mb-0">
                    <thead><tr><th>Repuesto</th><th class="text-end">Cantidad</th><th class="text-end">Órdenes</th></tr></thead>
                    <tbody>@foreach($repuestos as $r)<tr><td>{{ $r['nombre'] }}</td><td class="text-end text-nowrap">{{ $num($r['cantidad']) }} {{ $r['unidad'] }}</td><td class="text-end">{{ $r['ordenes'] }}</td></tr>@endforeach</tbody>
                </table>
            @endif
        </div>
    </div>
</div>
<p class="small text-body-secondary">Cómo se calcula: «Preventivos al día» = al día + próximos 7 días sobre los que tienen fecha. «Tiempo medio de cierre» = días entre el registro en la app y el cierre; no incluye las órdenes importadas, que no tienen ese dato. Las órdenes anuladas no se cuentan.</p>

<style>
.ind-fila { margin-bottom: .55rem; }
.ind-pista { height: 10px; background: #eef1f4; border-radius: 4px; }
.ind-barra { height: 10px; background: #1678b8; border-radius: 0 4px 4px 0; }
.ind-sin-dato { background: repeating-linear-gradient(45deg, #adb5bd 0 4px, #ced4da 4px 8px); }
.ind-apilada { height: 22px; gap: 2px; background: #fff; }
@media print {
    header, nav, aside, .offcanvas, .mant-nav-movil { display: none !important; }
    .ind-bloque { break-inside: avoid; }
    a { color: inherit; text-decoration: none; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
@endsection
