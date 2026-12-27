<h6 class="text-uppercase text-warning mb-3">
    Operación
</h6>

<nav class="nav flex-column gap-2">

    <a href="{{ route('dashboard') }}"
       class="nav-link text-white rounded
       {{ request()->routeIs('dashboard') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-speedometer2 me-2"></i>
        Tablero
    </a>

    <a href="{{ route('planes.index') }}"
       class="nav-link text-white rounded {{ request()->routeIs('planes.*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-calendar3 me-2"></i>Planes de producción
    </a>

    <a href="{{ route('produccion.movil') }}"
       class="nav-link text-white rounded {{ request()->routeIs('produccion.movil') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-phone me-2"></i>Producción móvil
    </a>

    <a href="{{ route('avances.etapa') }}"
       class="nav-link text-white rounded {{ request()->routeIs('avances.etapa*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-ui-checks me-2"></i>Avance por etapa
    </a>

    <a href="{{ route('hallazgos.create') }}"
       class="nav-link text-white rounded {{ request()->routeIs('hallazgos.create') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-plus-circle me-2"></i>Hallazgo de calidad
    </a>

    <a href="{{ route('mantenimiento.ordenes.nueva') }}"
       class="nav-link text-white rounded {{ request()->routeIs('mantenimiento.ordenes.nueva') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-tools me-2"></i>Hallazgo de mantenimiento
    </a>

    <a href="{{ route('mantenimiento.controles') }}"
       class="nav-link text-white rounded {{ request()->routeIs('mantenimiento.controles*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-clipboard-check me-2"></i>Control de equipos
    </a>

    <a href="{{ route('piezas.identificar') }}"
       class="nav-link text-white rounded {{ request()->routeIs('piezas.*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-camera me-2"></i>Identificar pieza
    </a>

</nav>

<h6 class="text-uppercase text-warning mt-4 mb-3">
    ABM
</h6>

<nav class="nav flex-column gap-2">

    <a href="{{ route('productos.index') }}"
       class="nav-link text-white rounded
       {{ request()->routeIs('productos.*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-boxes me-2"></i>
        Productos
    </a>

    <a href="{{ route('clientes.index') }}"
       class="nav-link text-white rounded
       {{ request()->routeIs('clientes.*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-people me-2"></i>
        Clientes
    </a>

    <a href="{{ route('plazos.index') }}"
       class="nav-link text-white rounded {{ request()->routeIs('plazos.*') ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-calendar-week me-2"></i>Plazos y calendario
    </a>

</nav>

<h6 class="text-uppercase text-warning mt-4 mb-3">
    Calidad
</h6>

<nav class="nav flex-column gap-2">

    <a href="{{ route('calidad.index') }}"
   class="nav-link text-white rounded
   {{ (request()->routeIs('calidad.*') && !request()->routeIs('calidad.secciones*')) ? 'bg-warning text-dark' : '' }}">
        <i class="bi bi-check2-square me-2"></i>
        Controles de calidad
    </a>
    <a href="{{ route('hallazgos.index') }}" class="nav-link text-white rounded {{ (request()->routeIs('hallazgos.*') && !request()->routeIs('hallazgos.create')) ? 'bg-warning text-dark' : '' }}"><i class="bi bi-exclamation-triangle me-2"></i>Hallazgos de calidad</a>
    <a href="{{ route('calidad.secciones') }}" class="nav-link text-white rounded {{ request()->routeIs('calidad.secciones*') ? 'bg-warning text-dark' : '' }}"><i class="bi bi-list-ol me-2"></i>Secciones por familia</a>
</nav>


<h6 class="text-uppercase text-warning mt-4 mb-3">
    Ventas
</h6>
    <nav class="nav flex-column gap-2">

        <a
    href="{{ route('ventas.index') }}"
    class="nav-link text-white rounded
    {{ request()->routeIs('ventas.*') ? 'bg-warning text-dark' : '' }}"
>
    <i class="bi bi-cart me-2"></i>
    Ventas
</a>



    </nav>

<h6 class="text-uppercase text-warning mt-4 mb-3">
    Reportes
</h6>

<nav class="nav flex-column gap-2">

    <a href="#"
       class="nav-link text-white rounded">
        <i class="bi bi-bar-chart-line me-2"></i>
        Reportes
    </a>

    <a href="{{ route('gantt.sectores') }}" class="nav-link text-white rounded {{ request()->routeIs('gantt.sectores') ? 'bg-warning text-dark' : '' }}">Gantt por sector</a>

</nav>

<h6 class="text-uppercase text-warning mt-4 mb-3">Mantenimiento</h6>
<nav class="nav flex-column gap-2">
<a href="{{ route('mantenimiento.mis-tareas') }}" class="nav-link text-white rounded {{ request()->routeIs('mantenimiento.mis-tareas') ? 'bg-warning text-dark' : '' }}"><i class="bi bi-list-check me-2"></i>Mis tareas</a>
<a href="{{ route('mantenimiento.index') }}" class="nav-link text-white rounded {{ (request()->routeIs('mantenimiento.*') && !request()->routeIs('mantenimiento.ordenes.nueva') && !request()->routeIs('mantenimiento.controles*') && !request()->routeIs('mantenimiento.mis-tareas')) ? 'bg-warning text-dark' : '' }}"><i class="bi bi-tools me-2"></i>Panel de mantenimiento</a>
</nav>
