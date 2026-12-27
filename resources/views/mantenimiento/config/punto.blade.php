@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
<h1 class="h3">{{ $clave === null ? 'Nuevo punto de control' : 'Editar punto de control' }}</h1>
<p>Checklist: {{ $c->nombre }} · Los cambios se guardan en la copia de trabajo, sin pedir revisión ni motivo en cada punto.</p>
@include('mantenimiento.nav',['editarMant'=>true])
<form method="post" action="{{ $clave === null ? route('mantenimiento.config.puntos.crear',$c->id) : route('mantenimiento.config.puntos.guardar',[$c->id,$clave]) }}" class="card card-body mt-3">@csrf
<input type="hidden" name="base" value="{{ $base }}">
<div class="row g-3">
<div class="col-12"><label class="form-label w-100">Punto a controlar<textarea class="form-control" name="texto" rows="2" maxlength="255" required>{{ old('texto', $item['texto'] ?? '') }}</textarea></label><small class="form-text">Escribilo corto y claro: es lo que el operador lee en grande en el celular (ej.: «Bocina»).</small></div>
<div class="col-md-4"><label class="form-label w-100">Orden<input type="number" class="form-control" name="orden" min="1" max="500" value="{{ old('orden', $orden) }}" required></label><small class="form-text">Posición en el control (1 = primero). Hoy hay {{ $total }} puntos.</small></div>
<div class="col-md-8"><label class="form-label w-100">Tipo de respuesta<select class="form-select" name="tipo" id="punto-tipo">@foreach($C::TIPOS_ITEM as $k=>$v)<option value="{{ $k }}" @selected(old('tipo', $item['tipo'] ?? 'ok_nook')===$k)>{{ $k === 'ok_nook' ? 'Bien / Mal / No aplica' : $v }}</option>@endforeach</select></label></div>
<div class="col-md-4 solo-medicion"><label class="form-label w-100">Unidad de medida<input class="form-control" name="unidad" maxlength="20" value="{{ old('unidad', $item['unidad'] ?? '') }}" placeholder="bar, °C, mm"></label></div>
<div class="col-md-4 solo-medicion"><label class="form-label w-100">Mínimo<input class="form-control" type="number" step="any" name="min" value="{{ old('min', $item['min'] ?? '') }}"></label></div>
<div class="col-md-4 solo-medicion"><label class="form-label w-100">Máximo<input class="form-control" type="number" step="any" name="max" value="{{ old('max', $item['max'] ?? '') }}"></label></div>
<div class="col-12 solo-ok"><label class="form-label w-100">Fallas frecuentes<textarea class="form-control" name="fallas" rows="4" maxlength="2000" placeholder="Una por renglón. Ej.:&#10;No suena&#10;Suena bajo&#10;Botón trabado">{{ old('fallas', implode("\n", $item['fallas'] ?? [])) }}</textarea></label><small class="form-text">Aparecen como botones cuando el operador marca «Mal». Siempre se agrega «Otro» para que escriba. Hasta 12, de 60 letras cada una.</small></div>
<div class="col-md-4"><label class="form-label w-100">Qué mirar<textarea class="form-control" name="ayuda_que" rows="3" maxlength="2000">{{ old('ayuda_que', $item['ayuda_que'] ?? '') }}</textarea></label><small class="form-text">Lo que ve el operador al tocar «Ayuda».</small></div>
<div class="col-md-4"><label class="form-label w-100">Por qué se pide<textarea class="form-control" name="ayuda_porque" rows="3" maxlength="2000">{{ old('ayuda_porque', $item['ayuda_porque'] ?? '') }}</textarea></label></div>
<div class="col-md-4"><label class="form-label w-100">Fuente (norma o ley)<textarea class="form-control" name="ayuda_fuente" rows="3" maxlength="500">{{ old('ayuda_fuente', $item['ayuda_fuente'] ?? '') }}</textarea></label></div>
<div class="col-12"><label class="me-4"><input type="checkbox" name="obligatorio" value="1" @checked(old('obligatorio', $errors->any() ? false : !empty($item['obligatorio'])))> Obligatorio</label><label><input type="checkbox" name="es_ley" value="1" @checked(old('es_ley', $errors->any() ? false : !empty($item['es_ley'])))> Obligación legal</label>
<p class="form-text mb-0">Un punto legal u obligatorio no se puede saltear. El operador no ve estas etiquetas: solo responde.</p></div>
</div>
<div class="mt-3 d-flex flex-wrap gap-2"><button class="btn btn-success">Guardar punto</button> <a class="btn btn-outline-secondary" href="{{ route('mantenimiento.config.checklist',$c->id) }}">Volver a los puntos</a></div>
</form>
@if($clave !== null)
<form method="post" action="{{ route('mantenimiento.config.puntos.quitar',[$c->id,$clave]) }}" class="mt-3" onsubmit="return confirm('¿Quitar este punto de la copia de trabajo?')">@csrf<input type="hidden" name="base" value="{{ $base }}">
<button class="btn btn-outline-danger btn-sm">Quitar este punto</button> <small class="text-body-secondary">Los controles ya firmados lo conservan.</small></form>
@endif
<script>
(function () {
  const tipo = document.getElementById('punto-tipo');
  const mostrar = () => {
    document.querySelectorAll('.solo-medicion').forEach(e => e.classList.toggle('d-none', tipo.value !== 'medicion'));
    document.querySelectorAll('.solo-ok').forEach(e => e.classList.toggle('d-none', tipo.value !== 'ok_nook'));
  };
  tipo.addEventListener('change', mostrar); mostrar();
})();
</script>
@endsection
