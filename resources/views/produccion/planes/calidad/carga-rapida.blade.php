@php
 $pendientesRapidos = $controles->filter(fn($control) => $control->resultado === 'pendiente' && !$control->fecha_control);
 $seccionesRapidas = $controles->map(fn($control) => (\App\Services\CalidadDocumental::definicion($control)['seccion'] ?? '') ?: ($control->etapa?->nombre ?? 'Controles'))->unique()->sort()->values();
 $puedeCargaRapida = $plan->estado !== 'cancelado' && !in_array($unidad->estado, ['entregada','cancelada'], true);
@endphp
@if ($puedeCargaRapida && $pendientesRapidos->isNotEmpty())
<details class="card mb-4" id="carga-rapida-calidad" open>
<summary class="card-header fw-bold">Carga rapida · Aprobar controles pendientes</summary>
<div class="card-body">
<p>Selecciona los controles revisados que cumplen. Se guardaran juntos con una fecha y un operario / legajo comunes. Los controles ya registrados no se modifican y se pueden consultar en Controles individuales. Si filtras una etapa, se guardan solo sus controles seleccionados visibles.</p>
<form id="calidad-carga-rapida" method="post" action="{{ route('planes.productos.unidades.calidad.update', [$plan,$planProducto,$unidad]) }}">
@csrf
@method('PUT')
<input type="hidden" name="modo" value="rapido">
<input type="hidden" name="version" value="{{ old('modo') === 'rapido' ? old('version', $version) : $version }}">
<div class="row g-3 align-items-end mb-3">
 <div class="col-md-3"><label class="form-label" for="rapido-fecha">Fecha del control *</label><input id="rapido-fecha" name="rapido_fecha" type="date" required class="form-control" max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}" value="{{ old('rapido_fecha', today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d')) }}"></div>
 <div class="col-md-4"><label class="form-label" for="rapido-operario">Operario / legajo *</label><input id="rapido-operario" name="rapido_operario" required maxlength="150" class="form-control" value="{{ old('rapido_operario') }}" placeholder="Nombre o legajo de quien realizo el control"></div>
 <div class="col-md-5"><button type="submit" class="btn btn-success" id="rapido-guardar">Aprobar controles seleccionados</button><div id="rapido-conteo" class="small mt-1" role="status" aria-live="polite"></div></div>
</div>
<div class="row g-2 mb-3"><div class="col-md-6"><label class="form-label" for="rapido-seccion">Etapa / seccion</label><select id="rapido-seccion" name="rapido_seccion" class="form-select"><option value="">Todas</option>@foreach ($seccionesRapidas as $seccionRapida)<option value="{{ $seccionRapida }}" @selected(old('rapido_seccion',$seccionInicial ?? '') === $seccionRapida)>{{ $seccionRapida }}</option>@endforeach</select></div></div>
@if ($otrosChasis->isNotEmpty())
<details class="border rounded p-2 mb-3"><summary>Aplicar tambien a otros chasis del mismo producto y plan</summary>
<p class="small mt-2">Selecciona los chasis que verificaste. Solo se aplican controles de cumple/no cumple pendientes con la misma definicion. Las mediciones y numeros de serie se completan por chasis; los controles registrados no se modifican.</p>
<div class="d-flex flex-wrap gap-3">@foreach ($otrosChasis as $otro)<label><input type="checkbox" name="otros_chasis[]" value="{{ $otro->id }}" @checked(in_array((string)$otro->id,array_map('strval',old('otros_chasis',[])),true))> Chasis {{ $otro->chasis ?: $otro->id }}</label>@endforeach</div>
<label class="d-block mt-2"><input type="checkbox" name="confirmar_grupo" value="1" @checked(old('confirmar_grupo'))> Confirmo que verifique los controles seleccionados en todos los chasis marcados.</label>
</details>
@endif
<div class="d-flex gap-2 mb-2 flex-wrap"><button type="button" id="rapido-todos" class="btn btn-sm btn-outline-primary">Seleccionar todos los pendientes</button><button type="button" id="rapido-ninguno" class="btn btn-sm btn-outline-secondary">Quitar seleccion</button></div>
<div class="table-responsive" style="max-height:55vh;overflow:auto">
<table class="table table-sm table-bordered align-middle"><thead class="table-light sticky-top"><tr><th>Seleccionar</th><th>Seccion / Control</th><th>Valor / detalle</th><th>Observaciones</th></tr></thead><tbody>
@foreach ($pendientesRapidos as $control)
@php($defRapida = \App\Services\CalidadDocumental::definicion($control))
@php($seccionFilaRapida = ($defRapida['seccion'] ?? '') ?: ($control->etapa?->nombre ?? 'Controles'))
<tr data-control-rapido data-seccion="{{ $seccionFilaRapida }}">
<td><input type="checkbox" class="form-check-input" name="rapido_ids[]" value="{{ $control->id }}" aria-label="Aprobar {{ $defRapida['nombre'] }}" @checked(in_array((string) $control->id, array_map('strval', old('rapido_ids', [])), true))></td>
<td style="min-width:230px"><small class="text-muted">{{ $defRapida['seccion'] ?: ($control->etapa?->nombre ?? 'Controles') }}</small><div class="fw-semibold">{{ $defRapida['nombre'] }}</div>
@if (!empty($defRapida['descripcion']))<div class="small">{{ $defRapida['descripcion'] }}</div>@endif
@if (!empty($defRapida['condicion']))<div class="small text-primary">{{ $defRapida['condicion'] }} · Si no corresponde, usa No aplica en el formulario individual.</div>@endif
</td>
<td style="min-width:200px">
@if (in_array($defRapida['tipo_respuesta'] ?? '', ['valor','texto'], true))
<label class="small" for="rapido-valor-{{ $control->id }}">{{ ($defRapida['tipo_respuesta'] ?? '') === 'valor' ? 'Medicion' : 'Valor / numero de serie' }} {{ $defRapida['unidad_medida'] ?? '' }} *</label>
<input id="rapido-valor-{{ $control->id }}" class="form-control form-control-sm" name="rapido_controles[{{ $control->id }}][valor]" maxlength="2000" data-requerido-seleccion value="{{ old('rapido_controles.'.$control->id.'.valor', $control->valor) }}">
@if (($defRapida['min'] ?? null) !== null || ($defRapida['max'] ?? null) !== null)<small>Rango: {{ $defRapida['min'] ?? '-' }} a {{ $defRapida['max'] ?? '-' }}</small>@endif
@else<span class="small text-muted">Cumple al aprobar</span>@endif
@if (($defRapida['tipo_respuesta'] ?? '') === 'valor')<label class="small mt-1" for="rapido-instrumento-{{ $control->id }}">Instrumento (opcional)</label><input id="rapido-instrumento-{{ $control->id }}" name="rapido_controles[{{ $control->id }}][instrumento]" class="form-control form-control-sm" maxlength="150" value="{{ old('rapido_controles.'.$control->id.'.instrumento', $control->instrumento) }}">@endif
@if (!empty($defRapida['espesor']))<label class="small mt-1" for="rapido-criterio-{{ $control->id }}">Criterio de espesor *</label><select id="rapido-criterio-{{ $control->id }}" name="rapido_controles[{{ $control->id }}][criterio_medicion]" class="form-select form-select-sm" data-requerido-seleccion><option value="">Seleccionar</option><option value="color" @selected(old('rapido_controles.'.$control->id.'.criterio_medicion', $control->criterio_medicion ?? 'color') === 'color')>Fondo + color: 50 a 90 µm</option><option value="gris" @selected(old('rapido_controles.'.$control->id.'.criterio_medicion', $control->criterio_medicion ?? 'color') === 'gris')>Fondo + gris: 35 a 65 µm</option></select>@endif
</td>
<td style="min-width:170px"><input class="form-control form-control-sm" name="rapido_controles[{{ $control->id }}][observaciones]" maxlength="5000" aria-label="Observaciones de {{ $defRapida['nombre'] }}" value="{{ old('rapido_controles.'.$control->id.'.observaciones', $control->observaciones) }}"></td>
</tr>
@endforeach
</tbody></table><p id="rapido-sin-resultados" class="text-center text-muted p-3 mb-0" role="status" hidden>No hay controles pendientes en esta etapa. Consulta los resultados guardados en Controles individuales.</p></div>
<p class="small text-muted mt-2 mb-0">Las mediciones y los numeros de serie se completan en la tabla. Para Observado, No aplica, evidencia fotografica o correcciones, usa el formulario individual de abajo.</p>
</form></div></details>
<script>
(() => {
 const form = document.getElementById('calidad-carga-rapida');
 const filas = [...form.querySelectorAll('[data-control-rapido]')];
 const boton = document.getElementById('rapido-guardar');
 const filtro = document.getElementById('rapido-seccion');
 let enviando = false;
 function actualizar() {
  let cantidad=0,visibles=0,seleccionadosFuera=0;
  filas.forEach(fila => {
   const checkbox = fila.querySelector('[name="rapido_ids[]"]');
   fila.hidden = filtro.value !== '' && fila.dataset.seccion !== filtro.value;
   checkbox.disabled = fila.hidden;
   const seleccionado = checkbox.checked && !fila.hidden;
   if (!fila.hidden) visibles++;
   if (fila.hidden && checkbox.checked) seleccionadosFuera++;
   if (seleccionado) cantidad++;
   fila.classList.toggle('table-success', seleccionado);
   fila.querySelectorAll('input:not([type="checkbox"]),select').forEach(campo => {
    campo.disabled = !seleccionado;
    campo.required = seleccionado && campo.hasAttribute('data-requerido-seleccion');
   });
  });
  document.getElementById('rapido-conteo').textContent = `${cantidad} controles seleccionados de ${visibles} pendientes visibles.` + (seleccionadosFuera ? ` ${seleccionadosFuera} seleccionados en otras etapas no se guardaran con este filtro; elige Todas para incluirlos.` : '');
  document.getElementById('rapido-sin-resultados').hidden = visibles > 0;
 }
 filtro.addEventListener('change', actualizar);
 form.querySelectorAll('[name="rapido_ids[]"]').forEach(campo => campo.addEventListener('change', actualizar));
 document.getElementById('rapido-todos').addEventListener('click', () => { filas.forEach(fila => { if (!fila.hidden) fila.querySelector('[type="checkbox"]').checked=true; }); actualizar(); });
 document.getElementById('rapido-ninguno').addEventListener('click', () => { filas.forEach(fila => fila.querySelector('[type="checkbox"]').checked=false); actualizar(); });
 form.addEventListener('submit', evento => {
  if (enviando) { evento.preventDefault(); return; }
  if (!filas.some(fila => !fila.hidden && fila.querySelector('[type="checkbox"]').checked)) {
   evento.preventDefault(); document.getElementById('rapido-conteo').textContent='Selecciona al menos un control pendiente.'; document.getElementById('rapido-todos').focus(); return;
  }
  enviando=true; boton.disabled=true; boton.textContent='Guardando controles...';
 });
 window.addEventListener('pageshow', () => { enviando=false; boton.disabled=false; boton.textContent='Aprobar controles seleccionados'; actualizar(); });
 actualizar();
})();
</script>
@endif
