@extends('layouts.app')
@section('title', 'Stock disponible')
@section('content')
@php
    // Columnas fijas: solo se muestran "Antes", "Más adelante" y "Sin fecha" si tienen unidades.
    $hayAntes = ($totales['antes'] ?? 0) > 0;
    $hayDespues = ($totales['despues'] ?? 0) > 0;
    $haySin = ($totales['sin'] ?? 0) > 0;
    $porSemana = $filtros['vista'] === 'semana';
    $celda = function (array $nodo, string $clave, string $clase = '') {
        $n = $nodo['celdas'][$clave] ?? 0;
        $chasis = $nodo['chasis'][$clave] ?? [];
        $titulo = $n ? 'Chasis: '.implode(', ', array_slice($chasis, 0, 40)).(count($chasis) > 40 ? '…' : '') : '';
        return '<td class="text-end '.$clase.'"'.($titulo ? ' title="'.e($titulo).'"' : '').'>'.($n ?: '—').'</td>';
    };
    $mesTotal = fn (array $nodo, array $mes) => array_sum(array_intersect_key($nodo['celdas'], array_flip($mes['keys'])));
@endphp
<div class="container-fluid py-4" id="stock-venta">
    <h1>Stock disponible para la venta</h1>
    <p class="text-muted">Unidades sin venta (ni reservada ni asignada) y sin cliente, ubicadas según su <strong>entrega estimada</strong>: la misma que ves en cada chasis. Si la fecha prevista ya pasó, se recalcula desde hoy más el plazo del producto, sin contar fines de semana ni días no laborables.</p>

    <details class="card mb-3" @if ($errors->any()) open @endif>
        <summary class="card-header fw-semibold">Filtros del stock</summary>
        <form method="GET" action="{{ route('ventas.stock') }}" class="card-body row g-3 align-items-end">
            <input type="hidden" name="vista" value="{{ $filtros['vista'] }}" data-stock-vista-input>
            <div class="col-md-3"><label class="form-label" for="stock-familia">Familia</label>
                <select class="form-select" id="stock-familia" name="familia_id"><option value="">Todas</option>
                    @foreach ($familiasFiltro as $fam)<option value="{{ $fam->id }}" @selected((int) $filtros['familia_id'] === (int) $fam->id)>{{ $fam->nombre }}</option>@endforeach
                </select></div>
            <div class="col-md-3"><label class="form-label" for="stock-producto">Producto</label><input class="form-control" id="stock-producto" name="buscar_producto" maxlength="255" value="{{ $filtros['buscar_producto'] }}" placeholder="Nombre o código"></div>
            <div class="col-md-2"><label class="form-label" for="stock-plan">Número de plan</label><input class="form-control" id="stock-plan" name="plan" type="number" min="1" value="{{ $filtros['plan'] }}" placeholder="Todos"></div>
            <div class="col-md-2"><label class="form-label" for="stock-desde">Desde</label><input class="form-control" id="stock-desde" name="desde" type="date" value="{{ $filtros['desde'] }}" required></div>
            <div class="col-md-2"><label class="form-label" for="stock-hasta">Hasta</label><input class="form-control" id="stock-hasta" name="hasta" type="date" value="{{ $filtros['hasta'] }}" required></div>
            @error('hasta')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Aplicar</button><a class="btn btn-outline-secondary" href="{{ route('ventas.stock') }}">Limpiar</a>
                <small class="text-muted align-self-center">Por defecto: desde la semana actual hasta el fin del tercer mes siguiente. Lo que cae después va a «Más adelante».</small></div>
        </form>
    </details>

    @if ($total === 0)
        <div class="alert alert-info">No hay unidades disponibles para estos filtros.</div>
    @else
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <strong class="me-auto">{{ $total }} {{ $total === 1 ? 'unidad disponible' : 'unidades disponibles' }}</strong>
            <div class="btn-group btn-group-sm" role="group" aria-label="Columnas">
                <button type="button" class="btn {{ $porSemana ? 'btn-outline-primary' : 'btn-primary' }}" data-stock-vista="mes">Por mes</button>
                <button type="button" class="btn {{ $porSemana ? 'btn-primary' : 'btn-outline-primary' }}" data-stock-vista="semana">Por semana</button>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-stock-nivel="0">Solo familias</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-stock-nivel="1">Ver productos</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-stock-nivel="2">Ver planes</button>
        </div>
        <div class="table-responsive bg-white" style="max-height:70vh;overflow:auto" tabindex="0" role="region" aria-label="Stock por familia, producto y plan">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-primary">
                    <tr>
                        <th rowspan="2" class="stock-etiqueta">Familia / Producto / Plan</th>
                        <th rowspan="2" class="text-end text-success" title="Con OK Calidad: listas para entregar">Disponible<br>ya</th>
                        @if ($hayAntes)<th rowspan="2" class="text-end">Antes del<br>período</th>@endif
                        @foreach ($meses as $mes)
                            <th class="text-center" data-stock-mes colspan="{{ $porSemana ? count($mes['keys']) + 1 : 1 }}" data-semanas="{{ count($mes['keys']) }}">{{ $mes['anio'] }} · {{ $mes['nombre'] }}</th>
                        @endforeach
                        @if ($hayDespues)<th rowspan="2" class="text-end">Más<br>adelante</th>@endif
                        @if ($haySin)<th rowspan="2" class="text-end" title="El producto no tiene plazo configurado">Sin fecha</th>@endif
                        <th rowspan="2" class="text-end">Total</th>
                    </tr>
                    <tr>
                        @foreach ($meses as $mes)
                            @foreach ($mes['keys'] as $key)
                                @php $col = $columnas[$key]; @endphp
                                <th class="text-end text-nowrap col-semana" @if (!$porSemana) hidden @endif>Sem. {{ $col['semana'] }}<small class="d-block fw-normal">{{ $col['desde'] }}–{{ $col['hasta'] }}</small></th>
                            @endforeach
                            <th class="text-end stock-subtotal">Total mes</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($familias as $fid => $familia)
                        @include('ventas.stock-fila', ['nodo' => $familia, 'nivel' => 0, 'fid' => $fid, 'pid' => ''])
                        @foreach ($familia['productos'] as $pid => $producto)
                            @include('ventas.stock-fila', ['nodo' => $producto, 'nivel' => 1, 'fid' => $fid, 'pid' => $pid])
                            @foreach ($producto['planes'] as $plan)
                                @include('ventas.stock-fila', ['nodo' => $plan, 'nivel' => 2, 'fid' => $fid, 'pid' => $pid])
                            @endforeach
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot class="table-primary fw-bold">
                    @php $nodoTotal = ['celdas' => $totales, 'chasis' => [], 'total' => $total]; @endphp
                    <tr>
                        <th class="stock-etiqueta">Total</th>
                        {!! $celda($nodoTotal, 'ya') !!}
                        @if ($hayAntes){!! $celda($nodoTotal, 'antes') !!}@endif
                        @foreach ($meses as $mes)
                            @foreach ($mes['keys'] as $key){!! $celda($nodoTotal, $key, 'col-semana'.($porSemana ? '' : ' d-none')) !!}@endforeach
                            <td class="text-end stock-subtotal">{{ $mesTotal($nodoTotal, $mes) ?: '—' }}</td>
                        @endforeach
                        @if ($hayDespues){!! $celda($nodoTotal, 'despues') !!}@endif
                        @if ($haySin){!! $celda($nodoTotal, 'sin') !!}@endif
                        <td class="text-end">{{ $total }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="small text-muted mt-2"><strong class="text-success">Disponible ya</strong>: con OK Calidad, listas para entregar. @if ($haySin)<strong>Sin fecha</strong>: el producto no tiene plazo configurado en Plazos y calendario. @endif Solo se muestran las semanas y meses con unidades disponibles. Pasando el mouse por un número se ven los chasis; cada plan abre sus unidades. Las semanas empiezan el lunes y se numeran como NUM.DE.SEMANA(fecha; 2) de Excel.</p>
    @endif
</div>
<style>
#stock-venta .stock-etiqueta{position:sticky;left:0;min-width:340px;max-width:460px;background:#fff;z-index:1;}
#stock-venta thead .stock-etiqueta,#stock-venta tfoot .stock-etiqueta{background:#cfe2ff;}
#stock-venta tr.table-light .stock-etiqueta{background:#f8f9fa;}
#stock-venta .stock-subtotal{background:#e9f0f8!important;border-left:2px solid #8aafcf;}
#stock-venta [hidden]{display:none!important;}
#stock-venta .stock-toggle{border:0;background:none;color:var(--bs-primary);padding:0 .3rem 0 0;font-weight:600;}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('stock-venta');
    const filas = [...root.querySelectorAll('tbody tr[data-nivel]')];
    if (!filas.length) return;
    // Abre con familias y productos a la vista; los planes cerrados.
    const familiasCerradas = new Set();
    const productosCerrados = new Set(filas.filter(r => r.dataset.nivel === '1').map(r => r.dataset.producto));
    const actualizar = () => filas.forEach(r => {
        const n = Number(r.dataset.nivel);
        r.hidden = (n > 0 && familiasCerradas.has(r.dataset.familia)) || (n === 2 && productosCerrados.has(r.dataset.producto));
        const b = r.querySelector('[data-stock-toggle]');
        if (b) { const cerrado = n === 0 ? familiasCerradas.has(r.dataset.familia) : productosCerrados.has(r.dataset.producto); b.textContent = cerrado ? '+' : '−'; b.setAttribute('aria-expanded', String(!cerrado)); }
    });
    root.querySelectorAll('[data-stock-toggle]').forEach(b => b.addEventListener('click', () => {
        const r = b.closest('tr');
        const [set, clave] = r.dataset.nivel === '0' ? [familiasCerradas, r.dataset.familia] : [productosCerrados, r.dataset.producto];
        set.has(clave) ? set.delete(clave) : set.add(clave);
        actualizar();
    }));
    root.querySelectorAll('[data-stock-nivel]').forEach(b => b.addEventListener('click', () => {
        familiasCerradas.clear(); productosCerrados.clear();
        filas.forEach(r => {
            if (b.dataset.stockNivel === '0' && r.dataset.nivel === '0') familiasCerradas.add(r.dataset.familia);
            if (b.dataset.stockNivel !== '2' && r.dataset.nivel === '1') productosCerrados.add(r.dataset.producto);
        });
        actualizar();
    }));
    actualizar();
    // Por mes / Por semana sin recargar; el filtro recuerda la elección.
    const entradaVista = root.querySelector('[data-stock-vista-input]');
    const verVista = vista => {
        const semana = vista === 'semana';
        root.querySelectorAll('.col-semana').forEach(c => { c.hidden = !semana; c.classList.remove('d-none'); });
        root.querySelectorAll('[data-stock-mes]').forEach(th => th.colSpan = semana ? Number(th.dataset.semanas) + 1 : 1);
        root.querySelectorAll('[data-stock-vista]').forEach(b => { const activo = b.dataset.stockVista === vista; b.classList.toggle('btn-primary', activo); b.classList.toggle('btn-outline-primary', !activo); b.setAttribute('aria-pressed', String(activo)); });
        if (entradaVista) entradaVista.value = vista;
    };
    root.querySelectorAll('[data-stock-vista]').forEach(b => b.addEventListener('click', () => verVista(b.dataset.stockVista)));
    verVista(entradaVista?.value || 'semana');
});
</script>
@endsection
