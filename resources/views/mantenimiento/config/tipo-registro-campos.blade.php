@php($C = \App\Services\ChecklistMantenimiento::class)
<div class="row g-2">
<div class="col-md-6"><label class="form-label small">Nombre</label><input class="form-control" name="nombre" required maxlength="160" value="{{ $t->nombre ?? '' }}"></div>
<div class="col-md-6"><label class="form-label small">Quién lo completa</label><select class="form-select" name="quien_completa">@foreach($C::QUIEN as $k=>$v)<option value="{{ $k }}" @selected(($t->quien_completa ?? 'mantenimiento')===$k)>{{ $v }}</option>@endforeach</select></div>
<div class="col-md-6"><label class="form-label small">Periodicidad</label><div class="input-group"><input class="form-control" type="number" min="1" name="periodicidad_valor" value="{{ $t->periodicidad_valor ?? '' }}" placeholder="Cada"><select class="form-select" name="periodicidad_unidad"><option value="">Sin periodicidad</option>@foreach($C::UNIDADES as $k=>$v)<option value="{{ $k }}" @selected(($t->periodicidad_unidad ?? '')===$k)>{{ $k==='turno' ? 'Inicio de turno' : $v }}</option>@endforeach</select></div></div>
<div class="col-md-6"><label class="form-label small">Norma o ley de origen</label><input class="form-control" name="norma" maxlength="255" value="{{ $t->norma ?? '' }}" placeholder="Ej.: Res. SRT 960/2015"></div>
<div class="col-12"><label class="form-label small">Ayuda «¿Qué es esto?»</label><textarea class="form-control" name="ayuda" rows="2">{{ $t->ayuda ?? '' }}</textarea></div>
<div class="col-12 d-flex flex-wrap gap-3">
@foreach(['es_ley'=>'Es obligación legal','obligatorio'=>'Obligatorio','exige_firma'=>'Exige firma','exige_adjunto'=>'Exige adjunto','requiere_habilitacion'=>'Requiere operador habilitado','activo'=>'Activo'] as $k=>$v)
<div class="form-check"><input class="form-check-input" type="checkbox" name="{{ $k }}" value="1" id="{{ $k }}-{{ $t->id ?? 'n' }}" @checked($t ? $t->$k : in_array($k,['obligatorio','exige_firma','activo']))><label class="form-check-label small" for="{{ $k }}-{{ $t->id ?? 'n' }}">{{ $v }}</label></div>
@endforeach</div>
@if($t)<div class="col-12"><small class="text-body-secondary">Cambiar «es obligación legal» o la periodicidad crea una revisión nueva (en borrador) de los checklists que lo usan.</small></div>@endif
</div>
