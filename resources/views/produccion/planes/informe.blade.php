@php
    $f = fn ($d) => $d ? $d->format('d/m/Y') : '—';
    $estados = ['pendiente' => 'Pendiente', 'en_proceso' => 'En proceso', 'completada' => 'Completada'];
    $resultados = ['aprobado' => 'Aprobado', 'observado' => 'Observado', 'no_aplica' => 'No aplica', 'pendiente' => 'Pendiente'];
    $productos = $plan->planProductos->map(fn ($l) => $l->producto?->nombre)->filter()->implode(' · ');
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Informe del plan #{{ $plan->numero }} · {{ $productos }}</title>
<style>
    :root { --verde:#17665d; --naranja:#f5a000; --gris:#6b7280; --borde:#d1d5db; }
    * { box-sizing: border-box; }
    body { font: 13px/1.4 Arial, Helvetica, sans-serif; color: #111; margin: 0; background: #f3f4f6; }
    .hoja { max-width: 1100px; margin: 20px auto; background: #fff; padding: 28px 32px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
    .barra { max-width: 1100px; margin: 16px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    .btn { display: inline-block; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--verde); background: #fff; color: var(--verde); text-decoration: none; font-size: 14px; cursor: pointer; }
    .btn-primario { background: var(--verde); color: #fff; }
    header { display: flex; align-items: center; gap: 16px; border-bottom: 3px solid var(--naranja); padding-bottom: 12px; margin-bottom: 18px; }
    header img { width: 54px; height: 54px; object-fit: contain; }
    h1 { font-size: 22px; margin: 0; color: var(--verde); }
    h2 { font-size: 16px; margin: 26px 0 8px; color: var(--verde); border-bottom: 1px solid var(--borde); padding-bottom: 4px; }
    h3 { font-size: 15px; margin: 0 0 8px; }
    .sub { color: var(--gris); font-size: 12px; }
    .datos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px 18px; }
    .datos div strong { display: block; font-size: 11px; color: var(--gris); text-transform: uppercase; letter-spacing: .02em; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0 10px; }
    th, td { border: 1px solid var(--borde); padding: 5px 7px; text-align: left; vertical-align: top; }
    th { background: #eef5f4; font-size: 12px; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    .num { text-align: center; white-space: nowrap; }
    .estado { display: inline-block; padding: 1px 7px; border-radius: 10px; font-size: 11px; font-weight: bold; background: #e5e7eb; }
    .estado.completada, .estado.aprobado { background: #d1fae5; color: #065f46; }
    .estado.en_proceso { background: #fef3c7; color: #92400e; }
    .estado.observado { background: #fee2e2; color: #991b1b; }
    .atraso { color: #b91c1c; font-weight: bold; }
    .adelanto { color: #047857; font-weight: bold; }
    .unidad { border: 1px solid var(--borde); border-radius: 8px; padding: 14px 16px; margin: 14px 0; break-inside: avoid-page; }
    .unidad-cab { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
    .entrega { font-size: 16px; font-weight: bold; color: var(--verde); }
    .explicacion { font-size: 11px; color: #374151; margin: 4px 0 0 16px; padding: 0; }
    .cols { display: grid; grid-template-columns: 1.4fr 1fr; gap: 16px; }
    .nota { font-size: 11px; color: var(--gris); }
    .vacio { color: var(--gris); font-style: italic; }
    footer { margin-top: 24px; font-size: 11px; color: var(--gris); border-top: 1px solid var(--borde); padding-top: 8px; }
    @media (max-width: 800px) { .datos, .cols { grid-template-columns: 1fr 1fr; } .hoja { padding: 16px; } }
    @media print {
        body { background: #fff; font-size: 11px; }
        .barra { display: none; }
        .hoja { box-shadow: none; margin: 0; padding: 0; max-width: none; }
        @page { size: A4; margin: 12mm; }
        .unidad { page-break-inside: avoid; }
        .salto { break-before: page; }
        th, td { padding: 3px 5px; }
        a { color: inherit; text-decoration: none; }
    }
</style>
</head>
<body>
<div class="barra">
    <button type="button" class="btn btn-primario" onclick="window.print()">Imprimir / guardar PDF</button>
    @if ($detalle)
        <a class="btn" href="{{ route('planes.informe', $plan) }}">Ocultar detalle de controles</a>
    @else
        <a class="btn" href="{{ route('planes.informe', [$plan, 'detalle' => 1]) }}">Incluir detalle de controles</a>
    @endif
    <a class="btn" href="{{ route('planes.show', $plan) }}">Volver al plan</a>
</div>

<div class="hoja">
<header>
    <img src="{{ asset('logos/ImgLogoCircular-SF-r.png') }}" alt="">
    <div>
        <h1>Informe del plan #{{ $plan->numero }}</h1>
        <div class="sub">{{ $productos }} · Emitido el {{ now(\App\Services\EstimadorEntrega::ZONA)->format('d/m/Y H:i') }} por {{ auth()->user()?->name }}</div>
    </div>
</header>

<div class="datos">
    <div><strong>Estado del plan</strong>{{ ucfirst($plan->estado) }}</div>
    <div><strong>Fecha planificada</strong>{{ $f($plan->fecha_planificada) }}</div>
    <div><strong>Finalización planificada</strong>{{ $f($plan->fecha_fin_planificada) }}</div>
    <div><strong>Unidades</strong>{{ $unidades->count() }}</div>
    @foreach ($plan->planProductos as $linea)
        <div style="grid-column: span 2"><strong>Producto</strong>{{ $linea->producto?->nombre ?? 'Producto no disponible' }} @if ($linea->producto?->codigo)({{ $linea->producto->codigo }})@endif</div>
        <div><strong>Cantidad</strong>{{ number_format((float) $linea->cantidad, 0, ',', '.') }}</div>
        <div><strong>Observaciones</strong>{{ $linea->observaciones ?: '—' }}</div>
    @endforeach
    @if ($plan->observaciones)<div style="grid-column: 1 / -1"><strong>Observaciones del plan</strong>{{ $plan->observaciones }}</div>@endif
</div>

<h2>1. Cronograma del plan · planificado y real</h2>
<table>
    <thead><tr><th>Etapa</th><th>Estado</th><th class="num">Inicio planificado</th><th class="num">Fin planificado</th><th class="num">Inicio real</th><th class="num">Fin real</th><th class="num">Desvío</th></tr></thead>
    <tbody>
    @foreach ($cronograma as $fila)
        @php $a = $fila['avance']; $estado = $a?->estado ?? 'pendiente'; @endphp
        <tr>
            <td>{{ $fila['etapa']->nombre }}@if ($a?->modalidad_ejecucion === 'tercero') <span class="nota">· tercero</span>@endif</td>
            <td><span class="estado {{ $estado }}">{{ $estados[$estado] ?? ucfirst($estado) }}</span></td>
            <td class="num">{{ $f($a?->fecha_inicio_planificada) }}</td>
            <td class="num">{{ $f($a?->fecha_fin_planificada) }}</td>
            <td class="num">{{ $f($a?->fecha_inicio) }}</td>
            <td class="num">{{ $f($a?->fecha_fin) }}</td>
            <td class="num">
                @if ($fila['desvio'] === null) —
                @elseif ($fila['desvio'] > 0)<span class="atraso">+{{ $fila['desvio'] }} días</span>
                @elseif ($fila['desvio'] < 0)<span class="adelanto">{{ $fila['desvio'] }} días</span>
                @else En fecha @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
<p class="nota">Desvío: días hábiles entre el fin planificado y el fin real (+ atraso, − adelanto).</p>

<h2>2. Resumen por unidad</h2>
@if ($unidades->isEmpty())
    <p class="vacio">El plan todavía no tiene unidades generadas.</p>
@else
<table>
    <thead><tr><th>Chasis</th><th>Producto</th><th>Cliente / venta</th><th>Etapa actual</th><th class="num">Entrega estimada</th><th>Calidad</th></tr></thead>
    <tbody>
    @foreach ($unidades as $u)
        @php $c = $u['calidad']; @endphp
        <tr>
            <td><strong>{{ $u['unidad']->chasis ?: 'Unidad '.$u['unidad']->numero_unidad }}</strong></td>
            <td>{{ $u['linea']->producto?->nombre }}</td>
            <td>{{ $u['cliente']?->nombre ?? 'Stock' }}@if ($u['venta']) <span class="nota">· Venta #{{ $u['venta']->id }} ({{ $u['reserva'] }})</span>@endif</td>
            <td>{{ $u['estimacion']['excluida'] ? $u['estimacion']['texto'] : $u['estimacion']['etapa'] }}</td>
            <td class="num"><strong>{{ $u['estimacion']['texto'] }}</strong></td>
            <td>@if ($c['total']){{ $c['aprobado'] + $c['no_aplica'] }} de {{ $c['total'] }} registrados @if ($c['observado'])· <span class="atraso">{{ $c['observado'] }} observados</span>@endif @else<span class="vacio">Sin controles asignados</span>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
@endif

@if ($unidades->isNotEmpty())
<h2 class="salto">3. Proceso por unidad</h2>
@foreach ($unidades as $u)
    @php $unidad = $u['unidad']; $c = $u['calidad']; $e = $u['estimacion']; @endphp
    <section class="unidad">
        <div class="unidad-cab">
            <div>
                <h3>Chasis {{ $unidad->chasis ?: 'sin cargar' }} <span class="sub">· Unidad {{ $unidad->numero_unidad }} · {{ $u['linea']->producto?->nombre }}</span></h3>
                <div class="sub">
                    Cliente: {{ $u['cliente']?->nombre ?? 'Stock' }}@if ($u['venta']) · Venta #{{ $u['venta']->id }} ({{ $u['reserva'] }})@if ($u['venta']->fecha_entrega_pactada) · Entrega pactada {{ $f($u['venta']->fecha_entrega_pactada) }}@endif @endif
                    @if ($unidad->serie) · Serie {{ $unidad->serie }}@endif @if ($unidad->color) · Color {{ $unidad->color }}@endif
                </div>
            </div>
            <div style="text-align:right">
                <div class="sub">Entrega estimada</div>
                <div class="entrega">{{ $e['texto'] }}</div>
                @if (!empty($e['vencida']))<div class="atraso" style="font-size:11px">Previsión original vencida</div>@endif
                @if (!empty($e['demoras_activas']))<div class="atraso" style="font-size:11px">Demora registrada · +{{ $e['impacto'] }} días hábiles</div>@endif
            </div>
        </div>

        <div class="cols">
            <div>
                <table>
                    <thead><tr><th>Etapa del chasis</th><th class="num">Previsto según plan</th><th class="num">Inicio real</th><th class="num">Fin real</th><th>Estado</th></tr></thead>
                    <tbody>
                    @foreach ($u['etapas'] as $fila)
                        @php $a = $fila['avance']; $estado = $a?->estado ?? 'pendiente'; @endphp
                        <tr>
                            <td>{{ $fila['etapa']->nombre }}@if ($a?->heredado_plan) <span class="nota">· de Línea de montaje</span>@endif</td>
                            <td class="num">{{ $f($fila['previsto']) }}</td>
                            <td class="num">{{ $f($a?->fecha_inicio) }}</td>
                            <td class="num">{{ $f($a?->fecha_fin) }}</td>
                            <td><span class="estado {{ $estado }}">{{ $estados[$estado] ?? ucfirst($estado) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="nota">Previsto según plan: fin planificado de Prepintura y plazos configurados del producto, sin atrasos. La entrega estimada de arriba sí suma los atrasos reales.</p>
            </div>
            <div>
                <strong>Cómo se calculó la entrega</strong>
                @if (!empty($e['explicacion']))
                    <ul class="explicacion">@foreach ($e['explicacion'] as $linea)<li>{{ $linea }}</li>@endforeach</ul>
                @else
                    <p class="vacio">{{ $e['texto'] }}</p>
                @endif

                <strong style="display:block;margin-top:10px">Calidad</strong>
                @if ($c['total'])
                    <div class="sub">{{ $c['revision'] ? $c['revision']->codigo.' · Revisión '.$c['revision']->revision : 'Configuración anterior · sin revisión documentada' }}</div>
                    <table>
                        <tbody>
                            <tr><td>Aprobados</td><td class="num">{{ $c['aprobado'] }}</td></tr>
                            <tr><td>No aplica</td><td class="num">{{ $c['no_aplica'] }}</td></tr>
                            <tr><td>Observados</td><td class="num">@if ($c['observado'])<span class="atraso">{{ $c['observado'] }}</span>@else 0 @endif</td></tr>
                            <tr><td>Pendientes</td><td class="num">{{ $c['pendiente'] }} <span class="nota">({{ $c['obligatorios_pendientes'] }} obligatorios)</span></td></tr>
                        </tbody>
                    </table>
                    @foreach ($c['observados'] as $obs)
                        <div class="nota"><span class="atraso">Observado:</span> {{ \App\Services\CalidadDocumental::definicion($obs)['nombre'] }}@if ($obs->observaciones) — {{ $obs->observaciones }}@endif</div>
                    @endforeach
                @else
                    <p class="vacio">Sin controles asignados todavía. Se generan al abrir el autocontrol del chasis.</p>
                @endif
            </div>
        </div>

        @if ($detalle && $c['total'])
            <table>
                <thead><tr><th>Control</th><th>Resultado</th><th>Valor</th><th class="num">Fecha</th><th>Operario</th><th>Observaciones</th></tr></thead>
                <tbody>
                @foreach ($unidad->controlesCalidad->sortBy(fn ($r) => sprintf('%010d-%010d', \App\Services\CalidadDocumental::definicion($r)['seccion_orden'] ?? 0, \App\Services\CalidadDocumental::definicion($r)['orden'] ?? 0)) as $r)
                    @php $d = \App\Services\CalidadDocumental::definicion($r); @endphp
                    <tr>
                        <td>{{ $d['nombre'] }}@if (!empty($d['obligatorio'])) *@endif @if (!empty($d['seccion']))<div class="nota">{{ $d['seccion'] }}</div>@endif</td>
                        <td><span class="estado {{ $r->resultado }}">{{ $resultados[$r->resultado] ?? $r->resultado }}</span></td>
                        <td>{{ $r->valor }} {{ $d['unidad_medida'] ?? '' }}</td>
                        <td class="num">{{ $f($r->fecha_control) }}</td>
                        <td>{{ $r->operario }}</td>
                        <td>{{ $r->observaciones }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="nota">* Control obligatorio.</p>
        @endif
    </section>
@endforeach
@endif

<footer>
    Informe del plan #{{ $plan->numero }} · Las fechas previstas son estimaciones según el cronograma del plan y los plazos configurados; se excluyen sábados, domingos y el calendario no laboral. Las fechas reales son las registradas en la app.
</footer>
</div>
</body>
</html>
