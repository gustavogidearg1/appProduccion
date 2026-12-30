@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="mb-1">Proveedores</h1>
            <p class="text-muted mb-0">Proveedores de servicios y repuestos, con su seguro y ART.</p>
        </div>
        <a href="{{ route('proveedores.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i> Nuevo proveedor</a>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card shadow-sm"><div class="card-body">
        <form method="GET" action="{{ route('proveedores.index') }}" class="row g-2 mb-3">
            <div class="col-md-7"><input type="text" name="buscar" class="form-control" placeholder="Buscar por nombre, CUIT, rubro, contacto o código…" value="{{ $buscar }}"></div>
            <div class="col-md-3"><select name="estado" class="form-select" aria-label="Estado">
                <option value="activos" @selected($estado === 'activos')>Activos</option>
                <option value="inactivos" @selected($estado === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($estado === 'todos')>Todos</option>
            </select></div>
            <div class="col-md-2 d-flex gap-2"><button class="btn btn-primary flex-fill" type="submit">Buscar</button>
                @if($buscar !== '' || $estado !== 'activos')<a href="{{ route('proveedores.index') }}" class="btn btn-outline-secondary">Limpiar</a>@endif</div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Proveedor</th><th>Rubro</th><th>Contacto</th><th>Documentos</th><th>Estado</th></tr></thead>
                <tbody>
                @forelse($proveedores as $p)
                    <tr>
                        <td><a href="{{ route('proveedores.show', $p) }}" class="fw-semibold">{{ $p->nombre }}</a>
                            <div class="small text-body-secondary">{{ $p->cuit ? 'CUIT '.$p->cuit : 'Sin CUIT' }}{{ $p->CodSistema ? ' · Cód. '.$p->CodSistema : '' }}</div></td>
                        <td>{{ $p->rubro ?: '—' }}</td>
                        <td class="small">{{ $p->contacto ?: '' }}@if($p->contacto && $p->telefono)<br>@endif{{ $p->telefono ?: '' }}@if(!$p->contacto && !$p->telefono)—@endif</td>
                        <td>@forelse($alertas[$p->id] ?? [] as [$texto, $clase])<span class="badge {{ $clase }} me-1">{{ $texto }}</span>@empty<span class="badge bg-success">Al día</span>@endforelse</td>
                        <td>@if($p->activo)<span class="badge bg-success">Activo</span>@else<span class="badge bg-secondary">Inactivo</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">
                        @if($buscar !== '' || $estado !== 'activos') No hay proveedores con ese filtro. @else Todavía no hay proveedores cargados. Tocá «Nuevo proveedor» para empezar. @endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $proveedores->links('pagination::bootstrap-5') }}</div>
    </div></div>
</div>
@endsection
