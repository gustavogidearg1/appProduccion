@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <h1 class="mb-4">Nuevo proveedor</h1>
    <div class="card shadow-sm"><div class="card-body">
        <form method="POST" action="{{ route('proveedores.store') }}">
            @csrf
            @include('abm.proveedores._form')
            <div class="mt-4 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Guardar proveedor</button>
                <a href="{{ route('proveedores.index') }}" class="btn btn-outline-secondary">Cancelar</a>
            </div>
        </form>
    </div></div>
</div>
@endsection
