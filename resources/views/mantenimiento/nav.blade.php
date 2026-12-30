@php
    $navMant = [
        ['Mis tareas', 'mantenimiento.mis-tareas', ['mantenimiento.mis-tareas'], 'btn-outline-success'],
        ['Preventivo y máquinas', 'mantenimiento.index', ['mantenimiento.index', 'mantenimiento.maquinas.*'], 'btn-outline-primary'],
        ['Controles', 'mantenimiento.controles', ['mantenimiento.controles*'], 'btn-outline-primary'],
        ['Cronograma', 'mantenimiento.cronograma', ['mantenimiento.cronograma*'], 'btn-outline-primary'],
        ['Calendario', 'mantenimiento.calendario', ['mantenimiento.calendario*'], 'btn-outline-primary'],
        ['Hallazgos y órdenes', 'mantenimiento.ordenes', ['mantenimiento.ordenes', 'mantenimiento.ordenes.ver'], 'btn-outline-primary'],
        ['Indicadores', 'mantenimiento.indicadores', ['mantenimiento.indicadores'], 'btn-outline-primary'],
        ['Registrar hallazgo', 'mantenimiento.ordenes.nueva', ['mantenimiento.ordenes.nueva'], 'btn-primary'],
    ];
    if ($editarMant ?? $editar ?? false) {
        $navMant[] = ['Operadores', 'mantenimiento.operadores', ['mantenimiento.operadores*'], 'btn-outline-secondary'];
        $navMant[] = ['Datos faltantes', 'mantenimiento.datos', ['mantenimiento.datos*'], 'btn-outline-secondary'];
        $navMant[] = ['Configuración', 'mantenimiento.config', ['mantenimiento.config*'], 'btn-outline-secondary'];
        $navMant[] = ['Proveedores', 'proveedores.index', ['proveedores.*'], 'btn-outline-secondary'];
    }
    // Fuera de Mantenimiento: Mis órdenes (primero), Controles y Registrar hallazgo.
    if (auth()->user() && !auth()->user()->puedeVerArea('mantenimiento')) {
        array_unshift($navMant, ['Mis órdenes', 'mantenimiento.mis-ordenes', ['mantenimiento.mis-ordenes'], 'btn-outline-success']);
    }
    $navMant = array_values(array_filter($navMant, fn ($n) => auth()->user()?->puedeVerRuta($n[1])));
    $navActual = collect($navMant)->first(fn ($n) => request()->routeIs(...$n[2]));
@endphp
{{-- PC: botones como siempre --}}
<div class="d-none d-md-flex flex-wrap gap-2 mb-4">
@foreach($navMant as [$texto, $ruta, $activa, $clase])
<a class="btn {{ $clase }}" href="{{ route($ruta) }}" @if($navActual && $navActual[1] === $ruta) aria-current="page" @endif>{{ $texto }}</a>
@endforeach
</div>
{{-- Celular: contraído en una sola línea --}}
<details class="mant-nav-movil d-md-none mb-3">
<summary class="btn btn-outline-secondary w-100 d-flex justify-content-between align-items-center">
<span><span class="text-body-secondary">Secciones:</span> {{ $navActual[0] ?? 'Mantenimiento' }}</span><span aria-hidden="true">▾</span>
</summary>
<div class="list-group mt-2">
@foreach($navMant as [$texto, $ruta])
<a class="list-group-item list-group-item-action py-3 {{ $navActual && $navActual[1] === $ruta ? 'active' : '' }}" href="{{ route($ruta) }}" @if($navActual && $navActual[1] === $ruta) aria-current="page" @endif>{{ $texto }}</a>
@endforeach
</div>
</details>
<style>.mant-nav-movil>summary{list-style:none}.mant-nav-movil>summary::-webkit-details-marker{display:none}.mant-nav-movil[open]>summary [aria-hidden]{transform:rotate(180deg)}</style>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

@if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif
