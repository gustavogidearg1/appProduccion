@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <h1 class="mb-4">Editar proveedor</h1>
    <div class="card shadow-sm"><div class="card-body">
        <form method="POST" action="{{ route('proveedores.update', $proveedor) }}">
            @csrf
            @method('PUT')
            @include('abm.proveedores._form')
            <div class="mt-4 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Guardar cambios</button>
                <a href="{{ route('proveedores.show', $proveedor) }}" class="btn btn-outline-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection
