@php
 $pendientesRapidos = $controles->filter(fn($control) => $control->resultado === 'pendiente' && !$control->fecha_control);
 $puedeCargaRapida = $plan->estado !== 'cancelado' && !in_array($unidad->estado, ['entregada','cancelada'], true);
@endphp
@if ($puedeCargaRapida && $pendientesRapidos->isNotEmpty())
<details class="card mb-4" open>
<summary class="card-header fw-bold">Carga rapida · Aprobar controles pendientes</summary>
<div class="card-body">
<p>Selecciona los controles revisados que cumplen. Se guardaran juntos con una fecha y un operario / legajo comunes. Los controles ya registrados no se modifican.</p>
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
<div class="d-flex gap-2 mb-2 flex-wrap"><button type="button" id="rapido-todos" class="btn btn-sm btn-outline-primary">Seleccionar todos los pendientes</button><button type="button" id="rapido-ninguno" class="btn btn-sm btn-outline-secondary">Quitar seleccion</button></div>
<div class="table-responsive" style="max-height:55vh;overflow:auto">
<table class="table table-sm table-bordered align-middle"><thead class="table-light sticky-top"><tr><th>Seleccionar</th><th>Seccion / Control</th><th>Valor / detalle</th><th>Observaciones</th></tr></thead><tbody>
@foreach ($pendientesRapidos as $control)
@php($defRapida = \App\Services\CalidadDocumental::definicion($control))
<tr data-control-rapido>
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
</tbody></table></div>
<p class="small text-muted mt-2 mb-0">Las mediciones y los numeros de serie se completan en la tabla. Para Observado, No aplica, evidencia fotografica o correcciones, usa el formulario individual de abajo.</p>
</form></div></details>
<script>
(() => {
 const form = document.getElementById('calidad-carga-rapida');
 const filas = [...form.querySelectorAll('[data-control-rapido]')];
 const boton = document.getElementById('rapido-guardar');
 let enviando = false;
 function actualizar() {
  let cantidad=0;
  filas.forEach(fila => {
   const seleccionado = fila.querySelector('[name="rapido_ids[]"]').checked;
   if (seleccionado) cantidad++;
   fila.classList.toggle('table-success', seleccionado);
   fila.querySelectorAll('input:not([type="checkbox"]),select').forEach(campo => {
    campo.disabled = !seleccionado;
    campo.required = seleccionado && campo.hasAttribute('data-requerido-seleccion');
   });
  });
  document.getElementById('rapido-conteo').textContent = `${cantidad} controles seleccionados de ${filas.length} pendientes.`;
 }
 form.querySelectorAll('[name="rapido_ids[]"]').forEach(campo => campo.addEventListener('change', actualizar));
 document.getElementById('rapido-todos').addEventListener('click', () => { filas.forEach(fila => fila.querySelector('[type="checkbox"]').checked=true); actualizar(); });
 document.getElementById('rapido-ninguno').addEventListener('click', () => { filas.forEach(fila => fila.querySelector('[type="checkbox"]').checked=false); actualizar(); });
 form.addEventListener('submit', evento => {
  if (enviando) { evento.preventDefault(); return; }
  if (!filas.some(fila => fila.querySelector('[type="checkbox"]').checked)) {
   evento.preventDefault(); document.getElementById('rapido-conteo').textContent='Selecciona al menos un control pendiente.'; document.getElementById('rapido-todos').focus(); return;
  }
  enviando=true; boton.disabled=true; boton.textContent='Guardando controles...';
 });
 window.addEventListener('pageshow', () => { enviando=false; boton.disabled=false; boton.textContent='Aprobar controles seleccionados'; actualizar(); });
 actualizar();
})();
</script>
@endif
