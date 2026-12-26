@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
<h1 class="h3">{{ $c->nombre }}</h1>
@include('mantenimiento.nav',['editarMant'=>true])
<p><a href="{{ route('mantenimiento.config') }}">← Configuración</a></p>
<details class="card p-3 mb-3"><summary>Datos y alcance del checklist</summary>
<form method="post" action="{{ route('mantenimiento.config.checklists.guardar',$c->id) }}" class="row g-2 mt-1">@csrf<input type="hidden" name="version" value="{{ $c->version }}">
<div class="col-md-4"><label class="form-label small">Nombre</label><input class="form-control" name="nombre" required maxlength="160" value="{{ $c->nombre }}"></div>
<div class="col-md-4"><label class="form-label small">Tipo de registro</label><select class="form-select" name="tipo_registro_id">@foreach($tiposRegistro as $t)<option value="{{ $t->id }}" @selected($c->tipo_registro_id==$t->id)>{{ $t->nombre }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label small">Se aplica a</label><select class="form-select" name="alcance"><option value="tipo_maquina" @selected($c->alcance==='tipo_maquina')>Un tipo de máquina</option><option value="maquina" @selected($c->alcance==='maquina')>Una máquina</option></select></div>
<div class="col-md-6"><select class="form-select" name="tipo_maquina_id"><option value="">Tipo de máquina</option>@foreach($tiposMaquina as $tm)<option value="{{ $tm->id }}" @selected($c->tipo_maquina_id==$tm->id)>{{ $tm->nombre }}</option>@endforeach</select></div>
<div class="col-md-6"><select class="form-select" name="maquina_id"><option value="">Máquina</option>@foreach($maquinas as $mq)<option value="{{ $mq->id }}" @selected($c->maquina_id==$mq->id)>{{ $mq->numero }} · {{ $mq->nombre }}</option>@endforeach</select></div>
<div class="col-12"><input type="hidden" name="activo" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="activo" value="1" id="cl-activo" @checked($c->activo)><label class="form-check-label" for="cl-activo">Activo</label></div></div>
@if($c->alcance==='tipo_maquina')<div class="col-12 small text-body-secondary">Máquinas de este tipo hoy: {{ $maquinas->where('tipo_maquina_id',$c->tipo_maquina_id)->map(fn($m)=>$m->numero)->implode(', ') ?: 'ninguna' }}</div>@endif
<div class="col-12"><button class="btn btn-primary">Guardar datos</button></div></form></details>
<div class="d-flex flex-wrap gap-2 mb-3">
@if($vigente)<span class="badge bg-success fs-6">Vigente: rev. {{ $vigente->numero }} desde {{ $vigente->vigente_desde }} · aprobó {{ $vigente->aprobado_nombre }}</span>@else<span class="badge bg-warning text-dark fs-6">Sin revisión vigente: no se puede usar todavía</span>@endif
@unless($borrador)<form method="post" action="{{ route('mantenimiento.config.revisiones.nueva',$c->id) }}">@csrf<button class="btn btn-outline-primary btn-sm">Crear revisión nueva (copia la última)</button></form>@endunless
</div>
@if($borrador)@php($cont = json_decode($borrador->contenido, true))
<div class="card border-info mb-4"><div class="card-body">
<h2 class="h5">Borrador rev. {{ $borrador->numero }} <small class="text-body-secondary">· preparó {{ $borrador->preparado_nombre }}</small></h2>
<p class="small text-body-secondary">Reglas del tipo de registro: {{ $cont['tipo']['nombre'] ?? '' }} · {{ $C::periodicidad($cont['tipo'] ?? []) }} @if(!empty($cont['tipo']['es_ley'])) · <strong>Legal</strong> ({{ $cont['tipo']['norma'] }})@endif</p>
<form method="post" action="{{ route('mantenimiento.config.revisiones.guardar',$borrador->id) }}" id="editor">@csrf<input type="hidden" name="version" value="{{ $borrador->version }}">
<div id="items">
@foreach(array_merge($cont['items'] ?? [], [null]) as $i => $it)
<div class="card mb-2 fila-item {{ $it ? '' : 'plantilla d-none' }}"><div class="card-body py-2">
<div class="row g-2">
<div class="col-md-6"><input class="form-control" data-n="texto" name="items[{{ $i }}][texto]" maxlength="255" value="{{ $it['texto'] ?? '' }}" placeholder="Qué se revisa"><input type="hidden" data-n="clave" name="items[{{ $i }}][clave]" value="{{ $it['clave'] ?? '' }}"></div>
<div class="col-md-3"><select class="form-select" data-n="tipo" name="items[{{ $i }}][tipo]">@foreach($C::TIPOS_ITEM as $k=>$v)<option value="{{ $k }}" @selected(($it['tipo'] ?? 'ok_nook')===$k)>{{ $v }}</option>@endforeach</select></div>
<div class="col-md-3 d-flex gap-3 align-items-center"><label class="small"><input type="checkbox" data-n="es_ley" name="items[{{ $i }}][es_ley]" value="1" @checked($it ? !empty($it['es_ley']) : !empty($cont['tipo']['es_ley']))> Legal</label><label class="small"><input type="checkbox" data-n="obligatorio" name="items[{{ $i }}][obligatorio]" value="1" @checked($it ? !empty($it['obligatorio']) : true)> Obligatorio</label></div>
<div class="col-4 col-md-2"><input class="form-control form-control-sm" data-n="unidad" name="items[{{ $i }}][unidad]" value="{{ $it['unidad'] ?? '' }}" placeholder="Unidad (medición)"></div>
<div class="col-4 col-md-2"><input class="form-control form-control-sm" data-n="min" name="items[{{ $i }}][min]" value="{{ $it['min'] ?? '' }}" placeholder="Mínimo"></div>
<div class="col-4 col-md-2"><input class="form-control form-control-sm" data-n="max" name="items[{{ $i }}][max]" value="{{ $it['max'] ?? '' }}" placeholder="Máximo"></div>
<div class="col-md-6 text-end"><button type="button" class="btn btn-sm btn-outline-secondary subir">↑</button> <button type="button" class="btn btn-sm btn-outline-secondary bajar">↓</button> <button type="button" class="btn btn-sm btn-outline-danger quitar">Quitar</button></div>
<div class="col-12"><details><summary class="small">Ayuda «¿Qué es esto?»</summary><div class="row g-1 mt-1">
<div class="col-md-4"><textarea class="form-control form-control-sm" data-n="ayuda_que" name="items[{{ $i }}][ayuda_que]" rows="2" placeholder="Qué es">{{ $it['ayuda_que'] ?? '' }}</textarea></div>
<div class="col-md-4"><textarea class="form-control form-control-sm" data-n="ayuda_porque" name="items[{{ $i }}][ayuda_porque]" rows="2" placeholder="Por qué se pide">{{ $it['ayuda_porque'] ?? '' }}</textarea></div>
<div class="col-md-4"><textarea class="form-control form-control-sm" data-n="ayuda_fuente" name="items[{{ $i }}][ayuda_fuente]" rows="2" placeholder="Fuente (norma o ley)">{{ $it['ayuda_fuente'] ?? '' }}</textarea></div></div></details></div>
</div></div></div>
@endforeach
</div>
<button type="button" class="btn btn-outline-primary" id="agregar">+ Agregar ítem</button>
<button class="btn btn-primary">Guardar borrador</button>
</form>
<hr>
<form method="post" action="{{ route('mantenimiento.config.revisiones.publicar',$borrador->id) }}" class="row g-2">@csrf<input type="hidden" name="version" value="{{ $borrador->version }}">
<div class="col-md-9"><input class="form-control" name="motivo" required minlength="3" placeholder="Motivo de la revisión (ej.: Alta inicial del control diario)"></div>
<div class="col-md-3"><button class="btn btn-success w-100">Publicar como vigente</button></div>
<div class="col-12"><small class="text-body-secondary">Guardá el borrador antes de publicar. Al publicar, la revisión vigente anterior pasa a obsoleta.</small></div></form>
</div></div>
<script>
(function () {
  const cont = document.getElementById('items'), plantilla = cont.querySelector('.plantilla');
  plantilla.querySelectorAll('[name]').forEach(e => e.disabled = true);
  const renumerar = () => cont.querySelectorAll('.fila-item:not(.plantilla)').forEach((f, i) => f.querySelectorAll('[data-n]').forEach(e => e.name = `items[${i}][${e.dataset.n}]`));
  document.getElementById('agregar').addEventListener('click', () => {
    const f = plantilla.cloneNode(true); f.classList.remove('plantilla', 'd-none');
    f.querySelectorAll('[name]').forEach(e => e.disabled = false);
    cont.insertBefore(f, plantilla); renumerar(); f.querySelector('[data-n="texto"]').focus();
  });
  cont.addEventListener('click', ev => {
    const f = ev.target.closest('.fila-item'); if (!f) return;
    if (ev.target.classList.contains('quitar')) f.remove();
    if (ev.target.classList.contains('subir') && f.previousElementSibling) cont.insertBefore(f, f.previousElementSibling);
    if (ev.target.classList.contains('bajar') && f.nextElementSibling && !f.nextElementSibling.classList.contains('plantilla')) cont.insertBefore(f.nextElementSibling, f);
    renumerar();
  });
})();
</script>
@endif
<h2 class="h5">Revisiones</h2>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Rev.</th><th>Estado</th><th>Ítems</th><th>Motivo</th><th>Preparó / aprobó</th><th>Vigente desde</th></tr></thead><tbody>
@foreach($revisiones as $r)<tr><td>{{ $r->numero }}</td><td>{{ $r->estado }}</td><td>{{ count(json_decode($r->contenido,true)['items'] ?? []) }}</td><td>{{ $r->motivo }}</td><td>{{ $r->preparado_nombre }} / {{ $r->aprobado_nombre ?: '—' }}</td><td>{{ $r->vigente_desde ?: '—' }}</td></tr>@endforeach
</tbody></table></div>
@if($vigente)<details class="mb-3"><summary>Ver ítems vigentes</summary><ol class="mt-2">@foreach(json_decode($vigente->contenido,true)['items'] ?? [] as $it)<li>{{ $it['texto'] }} @if(!empty($it['es_ley']))<span class="badge bg-danger">Legal</span>@endif</li>@endforeach</ol></details>@endif
<details class="mb-4"><summary>Historial</summary><ul class="small mt-2">@foreach($historial as $h)<li>{{ $h->created_at }} · {{ $h->user_nombre }} · {{ str_replace('_',' ',$h->accion) }} {{ $h->detalle ? '· '.$h->detalle : '' }}</li>@endforeach</ul></details>
@endsection
