@extends('layouts.app')

@section('content')
    <h1>Registrar hallazgo de mantenimiento</h1>

    @include('mantenimiento.nav')

    <form
        data-procesar-hallazgo
        class="card card-body"
        method="post"
        enctype="multipart/form-data"
        action="{{ route('mantenimiento.ordenes.crear') }}"
    >
        @csrf

        <div class="row g-3">
            <div class="col-md-6">
                <label for="maquina_id" class="form-label">
                    Maquina (opcional)
                </label>

                <select id="maquina_id" class="form-select" name="maquina_id">
                    <option value="">General de planta</option>

                    @foreach ($maquinas as $m)
                        <option
                            value="{{ $m->id }}"
                            @selected(old('maquina_id', request('maquina_id')) == $m->id)
                        >
                            {{ $m->numero }} - {{ $m->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6">
                @include('mantenimiento.usuario')
            </div>

            <div class="col-12">
                <label for="titulo" class="form-label">
                    Titulo / falla detectada *
                </label>

                <input
                    id="titulo"
                    class="form-control"
                    name="titulo"
                    maxlength="255"
                    required
                    value="{{ old('titulo', request('titulo')) }}"
                >
            </div>

            <div class="col-12">
                <label for="descripcion" class="form-label">
                    Descripcion *
                </label>

                <textarea
                    id="descripcion"
                    class="form-control"
                    name="descripcion"
                    required
                    rows="4"
                >{{ old('descripcion') }}</textarea>
            </div>

            <div class="col-md-6">
                <label for="tipo" class="form-label">Tipo de trabajo *</label>
                <select id="tipo" class="form-select" name="tipo" required>
                    @foreach (\App\Http\Controllers\MantenimientoController::TIPOS_ORDEN as $k => $v)
                        <option value="{{ $k }}" @selected(old('tipo', 'correctiva') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6">
                <label for="prioridad" class="form-label">
                    Prioridad *
                </label>

                <select
                    id="prioridad"
                    class="form-select"
                    name="prioridad"
                    required
                >
                    @foreach (['alta', 'media', 'baja'] as $p)
                        <option
                            value="{{ $p }}"
                            @selected(old('prioridad', 'media') == $p)
                        >
                            {{ ucfirst($p) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6">
                <label for="fecha_compromiso" class="form-label">
                    Fecha de compromiso
                </label>

                <input
                    id="fecha_compromiso"
                    class="form-control"
                    name="fecha_compromiso"
                    type="date"
                    value="{{ old('fecha_compromiso') }}"
                >
            </div>

            <div class="col-12">
                <label for="fotos" class="form-label">
                    Fotos del estado inicial (opcionales, hasta 10 de 5 MB cada una)
                </label>

                <input
                    id="fotos"
                    class="form-control"
                    type="file"
                    name="fotos[]"
                    multiple
                    accept="image/jpeg,image/png,image/webp"
                >
            </div>
        </div>

        <button type="submit" class="btn btn-success mt-3">
            Crear orden de trabajo
        </button>
    </form>

    @include('mantenimiento.usuario-modal')
    @include('partials.procesando-hallazgo')
@endsection
