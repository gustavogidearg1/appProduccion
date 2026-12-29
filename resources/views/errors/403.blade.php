@php
    $mensaje = $exception?->getMessage();
    if (!$mensaje || $mensaje === 'This action is unauthorized.' || $mensaje === 'Forbidden') {
        $mensaje = 'Esta sección corresponde a otro sector.';
    }
    $usuario = auth()->user();
    $nombres = ['administrador' => 'Administrador', 'produccion' => 'Producción', 'calidad' => 'Calidad', 'mantenimiento' => 'Mantenimiento', 'ventas' => 'Ventas'];
    $mias = $usuario ? array_values(array_intersect_key($nombres, array_flip($usuario->areas()))) : [];
@endphp
@if($usuario)
@include('errors.403-app', ['mensaje' => $mensaje, 'mias' => $mias, 'usuario' => $usuario])
@else
<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Sin acceso</title></head>
<body style="font-family:sans-serif;padding:2rem"><h1>Sin acceso</h1><p>{{ $mensaje }}</p><a href="{{ route('login') }}">Ingresar</a></body></html>
@endif
