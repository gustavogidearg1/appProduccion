@extends('layouts.app')
@section('content')
<div class="card shadow-sm mx-auto" style="max-width:560px">
    <div class="card-body p-4">
        <h1 class="h4"><i class="bi bi-lock me-2" aria-hidden="true"></i>Sin acceso</h1>
        <p class="mb-2">{{ $mensaje }}</p>
        <p class="text-body-secondary small mb-3">
            Tus sectores: {{ $mias ? implode(', ', $mias) : 'ninguno asignado (solo Operación)' }}.
            Si necesitás entrar, pedile al administrador que te asigne el sector en Club Comofra.
        </p>
        <a class="btn btn-primary" href="{{ route($usuario->rutaInicio()) }}">Ir a mi inicio</a>
    </div>
</div>
@endsection
