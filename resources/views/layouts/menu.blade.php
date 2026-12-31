@php
    // Cada grupo se muestra solo si el usuario puede entrar a alguna de sus pantallas
    // (la tabla de acceso por área está al final de routes/web.php).
    // [ruta, texto, ícono, activa (patrones de routeIs o closure)]
    $usuarioMenu = auth()->user();
    $calidad = $usuarioMenu?->puedeVerArea('calidad');
    $gruposMenu = [
        'operacion' => ['Operación', [
            ['hallazgos.create', 'Hallazgo de calidad', 'bi-plus-circle', ['hallazgos.create']],
            ['mantenimiento.ordenes.nueva', 'Hallazgo de mantenimiento', 'bi-tools', ['mantenimiento.ordenes.nueva']],
            ['mantenimiento.controles', 'Control de equipos', 'bi-clipboard-check', ['mantenimiento.controles*']],
            ['piezas.identificar', 'Identificar pieza', 'bi-camera', ['piezas.*']],
            ['produccion.movil', 'Producción móvil', 'bi-phone', ['produccion.movil']],
            // Fuera de Calidad: el listado muestra solo los hallazgos propios o asignados.
            ...($usuarioMenu?->puedeVerArea('mantenimiento') ? [] : [['mantenimiento.mis-ordenes', 'Mis órdenes de mantenimiento', 'bi-wrench-adjustable', ['mantenimiento.mis-ordenes']]]),
            ...($calidad ? [] : [['hallazgos.index', 'Mis hallazgos de calidad', 'bi-exclamation-triangle', fn () => request()->routeIs('hallazgos.*') && !request()->routeIs('hallazgos.create')]]),
        ]],
        'produccion' => ['Producción', [
            ['dashboard', 'Tablero', 'bi-speedometer2', ['dashboard']],
            ['planes.index', 'Planes de producción', 'bi-calendar3', ['planes.*']],
            ['avances.etapa', 'Avance por etapa', 'bi-ui-checks', ['avances.etapa*']],
            ['gantt.sectores', 'Gantt por sector', 'bi-bar-chart-line', ['gantt.sectores']],
        ]],
        'calidad' => ['Calidad', [
            ['calidad.index', 'Controles de calidad', 'bi-check2-square', fn () => request()->routeIs('calidad.*') && !request()->routeIs('calidad.secciones*')],
            ...($calidad ? [['hallazgos.index', 'Hallazgos de calidad', 'bi-exclamation-triangle', fn () => request()->routeIs('hallazgos.*') && !request()->routeIs('hallazgos.create')]] : []),
            ['calidad.secciones', 'Secciones por familia', 'bi-list-ol', ['calidad.secciones*']],
        ]],
        'mantenimiento' => ['Mantenimiento', [
            ['mantenimiento.mis-tareas', 'Mis tareas', 'bi-list-check', ['mantenimiento.mis-tareas']],
            ['mantenimiento.index', 'Panel de mantenimiento', 'bi-tools', fn () => request()->routeIs('mantenimiento.*') && !request()->routeIs('mantenimiento.ordenes.nueva', 'mantenimiento.controles*', 'mantenimiento.mis-tareas', 'mantenimiento.mis-ordenes')],
        ]],
        'ventas' => ['Ventas', [
            ['ventas.index', 'Ventas', 'bi-cart', fn () => request()->routeIs('ventas.*') && !request()->routeIs('ventas.stock')],
            ['ventas.stock', 'Stock', 'bi-box-seam', ['ventas.stock']],
        ]],
        'abm' => ['ABM', [
            ['productos.index', 'Productos', 'bi-boxes', ['productos.*']],
            ['clientes.index', 'Clientes', 'bi-people', ['clientes.*']],
            ['proveedores.index', 'Proveedores', 'bi-truck', ['proveedores.*']],
            ['plazos.index', 'Plazos y calendario', 'bi-calendar-week', ['plazos.*']],
            ['exportaciones.index', 'Exportaciones', 'bi-filetype-csv', ['exportaciones.*']],
        ]],
    ];
    $menuVisible = [];
    foreach ($gruposMenu as $clave => [$titulo, $items]) {
        $items = array_values(array_filter($items, fn ($i) => $usuarioMenu
            && ($i[0] === 'dashboard' ? $usuarioMenu->puedeVerArea('produccion') : $usuarioMenu->puedeVerRuta($i[0]))));
        if ($items) {
            $items = array_map(fn ($i) => [...$i, $i[3] instanceof \Closure ? (bool) ($i[3])() : request()->routeIs(...$i[3])], $items);
            $menuVisible[$clave] = [$titulo, $items, collect($items)->contains(fn ($i) => $i[4])];
        }
    }
@endphp

@foreach($menuVisible as $clave => [$titulo, $items, $grupoActivo])
<details class="menu-grupo {{ $loop->first ? '' : 'mt-3' }}" data-grupo="{{ $clave }}" data-activo="{{ $grupoActivo ? 1 : 0 }}" open>
    <summary class="text-uppercase text-warning mb-2 d-flex justify-content-between align-items-center">
        <span class="h6 mb-0">{{ $titulo }}</span>
        <i class="bi bi-chevron-down menu-grupo-flecha" aria-hidden="true"></i>
    </summary>
    <nav class="nav flex-column gap-2">
        @foreach($items as [$ruta, $texto, $icono, $patron, $activa])
            <a href="{{ route($ruta) }}"
               class="nav-link text-white rounded {{ $activa ? 'bg-warning text-dark' : '' }}"
               @if($activa) aria-current="page" @endif>
                <i class="bi {{ $icono }} me-2"></i>{{ $texto }}
            </a>
        @endforeach
    </nav>
</details>
@endforeach

@once
<style>
    .menu-grupo > summary { list-style: none; cursor: pointer; }
    .menu-grupo > summary::-webkit-details-marker { display: none; }
    .menu-grupo-flecha { transition: transform .15s; }
    .menu-grupo:not([open]) .menu-grupo-flecha { transform: rotate(-90deg); }
</style>
<script>
    // Recuerda en este navegador qué grupos cerró cada uno; el grupo de la pantalla actual siempre abre.
    document.addEventListener('DOMContentLoaded', () => {
        const grupos = document.querySelectorAll('.menu-grupo');
        const clave = g => 'menu-cerrado-' + g.dataset.grupo;
        grupos.forEach(g => {
            if (g.dataset.activo !== '1' && localStorage.getItem(clave(g)) === '1') g.open = false;
            g.addEventListener('toggle', () => {
                localStorage.setItem(clave(g), g.open ? '0' : '1');
                // El menú está dos veces (celular y PC): mantenerlos iguales.
                grupos.forEach(o => { if (o !== g && o.dataset.grupo === g.dataset.grupo && o.open !== g.open) o.open = g.open; });
            });
        });
    });
</script>
@endonce
