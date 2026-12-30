@extends('layouts.app')

@section('content')
@php
    $estados = \App\Services\ChecklistMantenimiento::ESTADOS_DOCUMENTO;
    $tipos = \App\Models\Proveedor::DOCUMENTOS;
    $fecha = fn ($f) => $f ? \Carbon\Carbon::parse($f)->format('d/m/Y') : null;
@endphp
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="mb-1">{{ $proveedor->nombre }}</h1>
            <p class="mb-0">@if($proveedor->activo)<span class="badge bg-success">Activo</span>@else<span class="badge bg-secondary">Inactivo</span>@endif
                @if($proveedor->rubro)<span class="text-body-secondary ms-1">{{ $proveedor->rubro }}</span>@endif</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('proveedores.edit', $proveedor) }}" class="btn btn-outline-primary">Editar datos</a>
            <a href="{{ route('proveedores.index') }}" class="btn btn-outline-secondary">Volver a la lista</a>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    @if($faltan->isNotEmpty())
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> Falta cargar {{ $faltan->map(fn ($t) => $t === 'art' ? 'la ART' : 'el seguro')->join(' y ') }} vigente.</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Datos</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">CUIT</dt><dd class="col-sm-8">{{ $proveedor->cuit ?: 'Sin dato' }}</dd>
                    <dt class="col-sm-4">Código</dt><dd class="col-sm-8">{{ $proveedor->CodSistema ?: 'Sin dato' }}</dd>
                    <dt class="col-sm-4">Contacto</dt><dd class="col-sm-8">{{ $proveedor->contacto ?: 'Sin dato' }}</dd>
                    <dt class="col-sm-4">Teléfono</dt><dd class="col-sm-8">@if($proveedor->telefono)<a href="tel:{{ preg_replace('/[^\d+]/', '', $proveedor->telefono) }}">{{ $proveedor->telefono }}</a>@else Sin dato @endif</dd>
                    <dt class="col-sm-4">Correo</dt><dd class="col-sm-8">@if($proveedor->email)<a href="mailto:{{ $proveedor->email }}">{{ $proveedor->email }}</a>@else Sin dato @endif</dd>
                    <dt class="col-sm-4">Dirección</dt><dd class="col-sm-8">{{ collect([$proveedor->direccion, $proveedor->localidad])->filter()->join(' · ') ?: 'Sin dato' }}</dd>
                </dl>
                @if($proveedor->observaciones)<p class="mt-2 mb-0" style="white-space:pre-wrap">{{ $proveedor->observaciones }}</p>@endif
                <p class="small text-body-secondary mt-3 mb-0">
                    Alta: {{ $proveedor->created_at?->format('d/m/Y H:i') }}{{ $proveedor->creado_nombre ? ' · '.$proveedor->creado_nombre : '' }}
                    @if($proveedor->actualizado_nombre)<br>Última modificación: {{ $proveedor->updated_at?->format('d/m/Y H:i') }} · {{ $proveedor->actualizado_nombre }}@endif
                </p>
            </div></div>

            @if($vigentes->isEmpty() && $anteriores->isEmpty() && $trabajos->isEmpty())
            <form method="POST" action="{{ route('proveedores.destroy', $proveedor) }}" onsubmit="return confirm('¿Eliminar este proveedor? Solo se puede porque todavía no tiene documentos.')">
                @csrf @method('DELETE')
                <button class="btn btn-sm btn-outline-danger">Eliminar proveedor (cargado por error)</button>
            </form>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm mb-3"><div class="card-body">
                <h2 class="h5">Documentos</h2>
                <p class="small text-body-secondary">Seguro, ART y habilitaciones con su vencimiento. Avisan 30 días antes en el panel de Mantenimiento.</p>
                @forelse($vigentes as $d)
                <div class="border rounded p-2 mb-2">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <span class="badge {{ $estados[$d->estado][1] }}">{{ $estados[$d->estado][0] }}</span>
                            <strong class="ms-1">{{ $d->titulo }}</strong>
                            <div class="small text-body-secondary">{{ $tipos[$d->tipo] ?? $d->tipo }}
                                @if($d->fecha_emision) · emitido el {{ $fecha($d->fecha_emision) }}@endif
                                @if($d->vencimiento) · <span class="{{ $d->estado === 'vencido' ? 'text-danger fw-bold' : '' }}">{{ $d->estado === 'vencido' ? 'venció' : 'vence' }} el {{ $fecha($d->vencimiento) }}</span>@endif
                            </div>
                            <div class="small">
                                @if($d->archivo_ruta)<a href="{{ route('proveedores.documentos.ver', [$proveedor, $d->id]) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark"></i> {{ $d->archivo_nombre }}</a>@endif
                                @if($d->url)<a href="{{ $d->url }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-link-45deg"></i> Abrir enlace</a>@endif
                                <span class="text-body-secondary">· cargó {{ $d->autor_nombre }}</span>
                            </div>
                        </div>
                        <div class="d-flex gap-1 align-items-start">
                            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#renovar-{{ $d->id }}">Renovar</button>
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#anular-{{ $d->id }}">Anular</button>
                        </div>
                    </div>
                    <div class="collapse mt-2" id="renovar-{{ $d->id }}">
                        <form method="POST" action="{{ route('proveedores.documentos.crear', $proveedor) }}" enctype="multipart/form-data" class="border-top pt-2">
                            @csrf <input type="hidden" name="renueva" value="{{ $d->id }}">
                            @include('abm.proveedores.documento-campos', ['doc' => $d, 'sufijo' => 'r'.$d->id])
                            <button class="btn btn-sm btn-primary mt-2">Guardar renovación</button>
                            <small class="text-body-secondary ms-2">El anterior queda guardado en «Versiones anteriores».</small>
                        </form>
                    </div>
                    <div class="collapse mt-2" id="anular-{{ $d->id }}">
                        <form method="POST" action="{{ route('proveedores.documentos.anular', [$proveedor, $d->id]) }}" class="border-top pt-2 d-flex flex-wrap gap-2">
                            @csrf
                            <input class="form-control form-control-sm flex-fill" name="motivo" required minlength="3" maxlength="2000" placeholder="Motivo (por ejemplo: se cargó en otro proveedor)">
                            <button class="btn btn-sm btn-outline-danger">Anular</button>
                        </form>
                    </div>
                </div>
                @empty
                <p class="text-body-secondary">Todavía no hay documentos cargados.</p>
                @endforelse

                <details class="mt-3" @if($errors->any() && !old('renueva')) open @endif>
                    <summary class="btn btn-outline-primary btn-sm"><i class="bi bi-plus-lg"></i> Agregar documento</summary>
                    <form method="POST" action="{{ route('proveedores.documentos.crear', $proveedor) }}" enctype="multipart/form-data" class="mt-2">
                        @csrf
                        @include('abm.proveedores.documento-campos', ['doc' => null, 'sufijo' => 'n'])
                        <button class="btn btn-primary btn-sm mt-2">Guardar documento</button>
                    </form>
                </details>

                @if($anteriores->isNotEmpty())
                <details class="mt-3">
                    <summary class="small">Versiones anteriores y anulados ({{ $anteriores->count() }})</summary>
                    <ul class="list-unstyled small mt-2 mb-0">
                    @foreach($anteriores as $d)
                        <li class="py-1 text-body-secondary"><span class="badge {{ $estados[$d->estado][1] }}">{{ $estados[$d->estado][0] }}</span>
                            <s>{{ $d->titulo }}</s>@if($d->vencimiento) · vencía el {{ $fecha($d->vencimiento) }}@endif
                            @if($d->archivo_ruta) · <a href="{{ route('proveedores.documentos.ver', [$proveedor, $d->id]) }}" target="_blank" rel="noopener">ver archivo</a>@endif
                            @if($d->estado === 'reemplazado') · renovado el {{ \Carbon\Carbon::parse($d->reemplazado_en)->format('d/m/Y') }} por {{ $d->reemplazado_nombre }}@endif
                            @if($d->estado === 'anulado') · anulado por {{ $d->anulado_nombre }}: {{ $d->motivo_anulacion }}@endif
                        </li>
                    @endforeach
                    </ul>
                </details>
                @endif
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm mt-3"><div class="card-body">
        <h2 class="h5">Trabajos realizados en la planta</h2>
        @if($trabajos->isEmpty())
            <p class="text-body-secondary mb-0">Todavía no hay trabajos cargados. Se cargan desde la orden de trabajo, en «Trabajo de proveedores externos».</p>
        @else
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Fecha</th><th>Orden</th><th>Equipo</th><th>Qué hizo</th><th>Fuera de planta</th></tr></thead>
            <tbody>
            @foreach($trabajos as $t)
                <tr>
                    <td class="text-nowrap">{{ $fecha($t->fecha) }}</td>
                    <td>@if(auth()->user()?->puedeVerRuta('mantenimiento.ordenes.ver'))<a href="{{ route('mantenimiento.ordenes.ver', $t->orden_id) }}">OT-{{ $t->orden_id }}</a>@else OT-{{ $t->orden_id }}@endif
                        <div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($t->titulo, 60) }}</div></td>
                    <td>{{ $t->numero ? $t->numero.' · '.$t->maquina : 'Sin equipo' }}</td>
                    <td class="small" style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($t->trabajo, 200) }}@if($t->remito)<br><span class="text-body-secondary">Remito / informe {{ $t->remito }}</span>@endif</td>
                    <td class="small text-nowrap">@if($t->salio_el){{ $t->volvio_el ? $fecha($t->salio_el).' al '.$fecha($t->volvio_el) : 'Desde el '.$fecha($t->salio_el).', sin volver' }}@else — @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></div>
</div>
@endsection
