@extends('layouts.app')
@section('content')
<div class="container-fluid py-4">
<h1>Avance por etapa</h1>
<p class="text-muted">Cargá la misma fecha real de una etapa a varios chasis a la vez. Se aplican las mismas reglas que en el avance individual de cada chasis.</p>
@include('planificacion.mensajes')

<form method="GET" action="{{ route('avances.etapa') }}" class="card card-body mb-3">
<div class="row g-2 align-items-end">
<div class="col-md-4"><label class="form-label" for="etapa">Etapa</label>
<select class="form-select" id="etapa" name="etapa" onchange="this.form.submit()"><option value="">Elegí una etapa</option>
@foreach ($etapas as $e)<option value="{{ $e->id }}" @selected($etapa?->id === $e->id)>{{ $e->nombre }}</option>@endforeach
</select></div>
<div class="col-md-3"><label class="form-label" for="numero_plan">Número de plan</label><input class="form-control" type="number" min="1" id="numero_plan" name="numero_plan" value="{{ $filtros['numero_plan'] ?? '' }}" placeholder="Todos"></div>
<div class="col-md-3"><label class="form-label" for="producto_id">Producto</label>
<select class="form-select" id="producto_id" name="producto_id"><option value="">Todos</option>
@foreach ($productos as $id => $nombre)<option value="{{ $id }}" @selected((int) ($filtros['producto_id'] ?? 0) === (int) $id)>{{ $nombre }}</option>@endforeach
</select></div>
<div class="col-md-2 d-flex gap-2"><button class="btn btn-primary">Filtrar</button><a class="btn btn-outline-secondary" href="{{ route('avances.etapa', $etapa ? ['etapa' => $etapa->id] : []) }}">Limpiar</a></div>
</div>
</form>

@if (!$etapa)
<p>Elegí una etapa para ver los chasis que la tienen pendiente.</p>
@else
<form method="POST" action="{{ route('avances.etapa.guardar') }}" id="form-avance-etapa">
@csrf
<input type="hidden" name="etapa_id" value="{{ $etapa->id }}">
@if (!empty($filtros['numero_plan']))<input type="hidden" name="numero_plan" value="{{ $filtros['numero_plan'] }}">@endif
@if (!empty($filtros['producto_id']))<input type="hidden" name="producto_id" value="{{ $filtros['producto_id'] }}">@endif

<div class="card mb-3">
<div class="card-header"><h2 class="h5 mb-0">{{ $etapa->nombre }} · listos para cargar ({{ $listos->count() }})</h2></div>
<div class="card-body">
@if ($listos->isEmpty())
<p class="mb-0">No hay chasis con {{ $etapa->nombre }} pendiente y la etapa anterior completa.</p>
@else
<div class="row g-2 align-items-end mb-3">
<div class="col-6 col-md-3"><label class="form-label" for="fecha_inicio">Inicio real</label><input class="form-control" type="date" id="fecha_inicio" name="fecha_inicio" value="{{ old('fecha_inicio') }}" max="{{ $hoy }}"></div>
<div class="col-6 col-md-3"><label class="form-label" for="fecha_fin">Fin real</label><input class="form-control" type="date" id="fecha_fin" name="fecha_fin" value="{{ old('fecha_fin') }}" max="{{ $hoy }}"></div>
<div class="col-md-2"><button type="button" class="btn btn-outline-secondary" id="mismo-dia">Mismo día</button></div>
<div class="col-md-4"><button class="btn btn-success btn-lg w-100" id="guardar-etapa">Guardar en los seleccionados</button></div>
</div>
<p class="small text-muted">Solo inicio: quedan En proceso. Inicio y fin: quedan Completados. Si un chasis ya estaba En proceso, se respeta su inicio y solo se carga el fin. Si alguno no cumple una regla, no se guarda ninguno y se indica cuál.</p>
<div class="d-flex flex-wrap gap-2 align-items-center mb-2">
<button type="button" class="btn btn-sm btn-outline-primary" id="seleccionar-todos">Seleccionar todos</button>
<button type="button" class="btn btn-sm btn-outline-secondary" id="quitar-seleccion">Quitar selección</button>
<span class="small" id="conteo-seleccion" role="status" aria-live="polite"></span>
</div>
<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
<thead class="table-light"><tr><th></th><th>Chasis</th><th>Plan</th><th>Producto</th><th>Estado de {{ $etapa->nombre }}</th><th>Fin de la etapa anterior</th></tr></thead>
<tbody>
@foreach ($listos as $fila)
@php $u = $fila['unidad']; $linea = $u->planProducto; @endphp
<tr>
<td><input class="form-check-input" type="checkbox" name="unidades[]" value="{{ $u->id }}" id="u{{ $u->id }}" data-unidad @checked(in_array($u->id, old('unidades', [])))></td>
<td><label for="u{{ $u->id }}" class="fw-semibold">{{ $u->chasis ?: 'Unidad '.$u->numero_unidad }}</label></td>
<td><a href="{{ route('planes.productos.unidades.avances', [$linea->plan, $linea, $u]) }}">#{{ $linea->plan?->numero }}</a></td>
<td>{{ $linea->producto?->nombre }}</td>
<td>@if (($fila['actual']?->estado ?? 'pendiente') === 'en_proceso')<span class="badge bg-warning text-dark">En proceso desde {{ $fila['actual']->fecha_inicio?->format('d/m/Y') }}</span>@else<span class="badge bg-secondary">Pendiente</span>@endif</td>
<td>{{ $fila['fin_previo']?->format('d/m/Y') ?? '—' }}</td>
</tr>
@endforeach
</tbody></table></div>
@endif
</div></div>
</form>

@if ($bloqueados->isNotEmpty())
<details class="card mb-3">
<summary class="card-header">Todavía no se pueden cargar ({{ $bloqueados->count() }}): les falta completar una etapa anterior</summary>
<div class="table-responsive"><table class="table table-sm align-middle mb-0 text-muted">
<thead class="table-light"><tr><th>Chasis</th><th>Plan</th><th>Producto</th><th>Falta</th></tr></thead>
<tbody>
@foreach ($bloqueados as $fila)
@php $u = $fila['unidad']; $linea = $u->planProducto; @endphp
<tr><td>{{ $u->chasis ?: 'Unidad '.$u->numero_unidad }}</td><td><a href="{{ route('planes.productos.unidades.avances', [$linea->plan, $linea, $u]) }}">#{{ $linea->plan?->numero }}</a></td><td>{{ $linea->producto?->nombre }}</td><td>{{ $fila['faltante']->nombre }}</td></tr>
@endforeach
</tbody></table></div>
</details>
@endif
@endif
</div>
<script>
(() => {
 const form = document.getElementById('form-avance-etapa');
 if (!form) return;
 const casillas = [...form.querySelectorAll('[data-unidad]')];
 const conteo = document.getElementById('conteo-seleccion');
 const boton = document.getElementById('guardar-etapa');
 const actualizar = () => { if (conteo) conteo.textContent = `${casillas.filter(c => c.checked).length} de ${casillas.length} seleccionados`; };
 casillas.forEach(c => c.addEventListener('change', actualizar));
 document.getElementById('seleccionar-todos')?.addEventListener('click', () => { casillas.forEach(c => c.checked = true); actualizar(); });
 document.getElementById('quitar-seleccion')?.addEventListener('click', () => { casillas.forEach(c => c.checked = false); actualizar(); });
 document.getElementById('mismo-dia')?.addEventListener('click', () => {
  const inicio = document.getElementById('fecha_inicio'), fin = document.getElementById('fecha_fin');
  const fecha = inicio.value || fin.value;
  if (!fecha) { inicio.focus(); return; }
  inicio.value = fecha; fin.value = fecha;
 });
 let enviando = false;
 form.addEventListener('submit', e => {
  if (enviando) { e.preventDefault(); return; }
  if (!casillas.some(c => c.checked)) { e.preventDefault(); conteo.textContent = 'Seleccioná al menos un chasis.'; return; }
  enviando = true; if (boton) { boton.disabled = true; boton.textContent = 'Guardando...'; }
 });
 window.addEventListener('pageshow', () => { enviando = false; if (boton) { boton.disabled = false; boton.textContent = 'Guardar en los seleccionados'; } });
 actualizar();
})();
</script>
@endsection
