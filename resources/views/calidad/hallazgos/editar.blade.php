@extends('layouts.app')
@section('content')
<h1>Editar hallazgo {{ $h->tipo }}-{{ $h->numero }}</h1>
<p>Se conservaran el numero, el estado, las fotos y el seguimiento. Los cambios quedan registrados en el historial.</p>
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ route('hallazgos.guardar-edicion', $h) }}" class="card card-body" data-procesar-hallazgo>
@csrf
@method('PUT')
<input type="hidden" name="version" value="{{ old('version', $h->historial->max('id')) }}">
<div class="row g-3">
<div class="col-md-6"><label for="origen" class="form-label">Origen *</label><select required id="origen" name="origen" class="form-select">@foreach(\App\Models\HallazgoCalidad::ORIGENES as $origen)<option @selected(old('origen', $h->origen) === $origen)>{{ $origen }}</option>@endforeach</select></div>
<div class="col-md-6"><label for="responsable-nombre" class="form-label">Responsable *</label><div class="input-group"><input id="responsable-nombre" class="form-control" readonly value="{{ $usuarios->firstWhere('id', old('responsable_id', $h->responsable_id))?->name ?? $h->responsable?->name }}"><input type="hidden" id="responsable-id" name="responsable_id" value="{{ old('responsable_id', $h->responsable_id) }}"><button type="button" id="buscar-responsable" class="btn btn-outline-primary" title="Buscar responsable" aria-label="Buscar responsable"><i class="bi bi-search" aria-hidden="true"></i></button></div><small>Si cambias el responsable, se enviara el aviso al nuevo responsable con las copias configuradas.</small></div>
<div class="col-md-6"><label for="numero_plan" class="form-label">Numero de plan (opcional)</label><input id="numero_plan" name="numero_plan" type="number" min="1" class="form-control" value="{{ old('numero_plan', $h->plan?->numero) }}"></div>
<div class="col-md-6"><label for="chasis" class="form-label">Chasis (opcional)</label><input id="chasis" name="chasis" maxlength="100" class="form-control" value="{{ old('chasis', $h->unidad?->chasis) }}"></div>
<div class="col-12"><label for="titulo" class="form-label">Titulo / punto detectado *</label><input id="titulo" name="titulo" required maxlength="200" class="form-control" value="{{ old('titulo', $h->titulo) }}"></div>
<div class="col-12"><label for="descripcion" class="form-label">Descripcion *</label><textarea id="descripcion" name="descripcion" required maxlength="10000" rows="5" class="form-control">{{ old('descripcion', $h->descripcion) }}</textarea></div>
<div class="col-12"><label for="motivo" class="form-label">Motivo de la modificacion *</label><textarea id="motivo" name="motivo" required maxlength="1000" rows="2" class="form-control">{{ old('motivo') }}</textarea></div>
<div class="col-12"><button type="submit" class="btn btn-success">Guardar cambios</button> <a class="btn btn-outline-secondary" href="{{ route('hallazgos.show', $h) }}">Cancelar</a></div>
</div></form>
@include('mantenimiento.usuario-modal')
@include('partials.procesando-hallazgo')
@endsection
