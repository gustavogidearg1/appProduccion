<section class="card mb-4" id="fechas-reales-unidad">
<div class="card-header"><h2 class="h5 mb-0">Cargar fechas reales de varias etapas</h2></div>
<div class="card-body">
@if ($fechasUnidad['bloqueoFechas'])
<p class="mb-0">Solo consulta: el plan o la unidad estan anulados o existe una entrega registrada. Revisa el control de entrega antes de modificar avances.</p>
@else
<p>Completa los trabajos realizados, incluso de dias anteriores, y guarda todo junto. Solo inicio: En proceso. Inicio y fin: Completada. Pueden ser el mismo dia.</p>
<form method="post" action="{{ route('avances.fechas.guardar', [$plan,$unidad->planProducto,$unidad]) }}" id="fechas-reales-form">
@csrf
@method('PUT')
<input type="hidden" name="version_fechas" value="{{ old('version_fechas', $fechasUnidad['versionFechas']) }}">
<input type="hidden" name="vista_fechas" id="vista-fechas" value="{{ old('vista_fechas', 'activas') === 'todas' ? 'todas' : 'activas' }}">
<div class="border border-primary rounded p-3 mb-3 bg-light" id="fecha-todas-etapas">
<strong class="d-block mb-2">Fecha de todas las etapas</strong>
<div class="row g-2 align-items-end">
<div class="col-6 col-md-3"><label class="form-label small" for="todas-inicio">Inicio</label><input id="todas-inicio" type="date" class="form-control" max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}"></div>
<div class="col-6 col-md-3"><label class="form-label small" for="todas-fin">Fin</label><input id="todas-fin" type="date" class="form-control" max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}"></div>
<div class="col-md-3"><label class="form-label small" for="todas-hasta">Hasta la etapa</label><select id="todas-hasta" class="form-select"></select></div>
<div class="col-md-3 d-flex gap-2"><button type="button" class="btn btn-outline-secondary" id="todas-mismo-dia">Mismo dia</button><button type="button" class="btn btn-primary flex-grow-1" id="todas-aplicar">Aplicar</button></div>
</div>
<div class="small text-muted mt-2">Completa las etapas pendientes, salvo OK Calidad, hasta la elegida. No reemplaza fechas ya cargadas; si una etapa en proceso ya tiene inicio, solo le pone el fin. Si alguna fue otro dia, corregila abajo antes de guardar.</div>
<div class="small mt-1" id="todas-mensaje" role="status" aria-live="polite"></div>
</div>
<div class="btn-group btn-group-sm mb-3" role="group" aria-label="Mostrar etapas del chasis">
<button type="button" id="fechas-activas" class="btn btn-primary" aria-pressed="true">Pendientes / En proceso</button>
<button type="button" id="fechas-todas" class="btn btn-outline-primary" aria-pressed="false" title="Mostrar todas las etapas"><span class="d-none d-sm-inline">Mostrar </span>todos</button>
</div>
<p id="fechas-sin-pendientes" class="text-muted small" role="status" hidden>No hay etapas pendientes ni en proceso. Usa Mostrar todos para consultar las fechas anteriores.</p>

@foreach ($fechasUnidad['etapasFechas'] as $etapaFecha)
@php
    $avanceFecha=$fechasUnidad['avancesFechas']->get($etapaFecha->id);
    $inicioFecha=old('fechas.'.$etapaFecha->id.'.fecha_inicio', $avanceFecha?->fecha_inicio?->format('Y-m-d'));
    $finFecha=old('fechas.'.$etapaFecha->id.'.fecha_fin', $avanceFecha?->fecha_fin?->format('Y-m-d'));
    $fechaEditada=(string) $inicioFecha !== (string) $avanceFecha?->fecha_inicio?->format('Y-m-d') || (string) $finFecha !== (string) $avanceFecha?->fecha_fin?->format('Y-m-d');
@endphp
<div class="border rounded p-3 mb-2" data-fila-fechas data-codigo="{{ $etapaFecha->codigo }}" data-nombre="{{ $etapaFecha->nombre }}" data-estado-original="{{ $avanceFecha?->estado ?? 'pendiente' }}" @if (old('vista_fechas', 'activas') !== 'todas' && $avanceFecha?->estado === 'completada' && !$fechaEditada) hidden @endif>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2"><strong>{{ $etapaFecha->nombre }}</strong><span class="badge bg-secondary" data-estado-fechas>{{ ['pendiente'=>'Pendiente','en_proceso'=>'En proceso','completada'=>'Completada'][$avanceFecha?->estado ?? 'pendiente'] ?? 'Pendiente' }}</span></div>
@if ($avanceFecha?->heredado_plan)
<div class="small">Inicio: {{ $avanceFecha->fecha_inicio?->format('d/m/Y') ?: '-' }} · Fin: {{ $avanceFecha->fecha_fin?->format('d/m/Y') ?: '-' }}</div>
<a class="small" href="{{ route('planes.avances',$plan) }}">Armado proviene de Linea de montaje del plan. Modificar desde avances del plan.</a>
@else
<div class="row g-2 align-items-end">
<div class="col-6 col-md-4"><label class="form-label small" for="inicio-real-{{ $etapaFecha->id }}">Inicio real</label><input id="inicio-real-{{ $etapaFecha->id }}" type="date" class="form-control" name="fechas[{{ $etapaFecha->id }}][fecha_inicio]" data-inicio-real data-original="{{ $avanceFecha?->fecha_inicio?->format('Y-m-d') }}" value="{{ $inicioFecha }}" max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}"></div>
<div class="col-6 col-md-4"><label class="form-label small" for="fin-real-{{ $etapaFecha->id }}">Fin real</label><input id="fin-real-{{ $etapaFecha->id }}" type="date" class="form-control" name="fechas[{{ $etapaFecha->id }}][fecha_fin]" data-fin-real data-original="{{ $avanceFecha?->fecha_fin?->format('Y-m-d') }}" value="{{ $finFecha }}" max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}"></div>
<div class="col-md-4 d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-secondary" data-mismo-dia>Mismo dia</button><button type="button" class="btn btn-sm btn-outline-danger" data-deshacer title="Volver a las fechas guardadas">Deshacer</button></div>
</div>
@endif
</div>
@endforeach
<div class="mt-3"><label class="form-label" for="motivo-fechas">Motivo si corregis o borras fechas ya registradas</label><textarea id="motivo-fechas" name="motivo_fechas" maxlength="5000" rows="2" class="form-control">{{ old('motivo_fechas') }}</textarea><small class="text-muted">Un solo motivo para las correcciones del grupo. No se necesita para cargar fechas nuevas o agregar la finalizacion de una etapa.</small></div>
<div class="mt-3"><button type="submit" class="btn btn-success btn-lg" id="guardar-fechas-reales">Guardar todas las fechas reales</button><div class="small mt-2" id="conteo-fechas-reales" role="status" aria-live="polite"></div></div>
</form>
<p class="small text-muted mt-3 mb-0">No hace falta usar Iniciar / Finalizar. Se guardan solo las etapas modificadas, sin cambiar la planificacion. OK Calidad mantiene sus controles obligatorios. La entrega se registra desde Control de entrega y fotos.</p>
@endif
</div></section>
<script>
(() => {
 const form=document.getElementById('fechas-reales-form');
 if (!form) return;
 const filas=[...form.querySelectorAll('[data-fila-fechas]')];
 const boton=document.getElementById('guardar-fechas-reales');
 const vista=document.getElementById('vista-fechas');
 const activas=document.getElementById('fechas-activas'), todas=document.getElementById('fechas-todas');
 let enviando=false;
 function actualizar() {
  let cantidad=0,visibles=0;
  const mostrarTodas=vista.value==='todas';
  activas.className='btn '+(mostrarTodas ? 'btn-outline-primary' : 'btn-primary');
  todas.className='btn '+(mostrarTodas ? 'btn-primary' : 'btn-outline-primary');
  activas.setAttribute('aria-pressed',String(!mostrarTodas));
  todas.setAttribute('aria-pressed',String(mostrarTodas));
  filas.forEach(fila => {
   const inicio=fila.querySelector('[data-inicio-real]'), fin=fila.querySelector('[data-fin-real]');
   const editable=Boolean(inicio && fin);
   const cambio=editable && (inicio.value!==inicio.dataset.original || fin.value!==fin.dataset.original);
   fila.hidden=!mostrarTodas && fila.dataset.estadoOriginal==='completada' && !cambio;
   if (!fila.hidden) visibles++;
   if (!editable) return;
   fila.classList.toggle('border-primary',cambio);
   if (cambio) cantidad++;
   const estado=fila.querySelector('[data-estado-fechas]');
   const codigo=cambio ? (fin.value ? 'completada' : (inicio.value ? 'en_proceso' : 'pendiente')) : fila.dataset.estadoOriginal;
   estado.textContent={completada:'Completada',en_proceso:'En proceso',pendiente:'Pendiente'}[codigo] || 'Pendiente';
   estado.className='badge '+(codigo==='completada' ? 'bg-success' : (codigo==='en_proceso' ? 'bg-warning text-dark' : 'bg-secondary'));
  });
  document.getElementById('conteo-fechas-reales').textContent=cantidad ? `${cantidad} etapas con cambios sin guardar. Se mantienen visibles hasta guardar.` : 'No hay cambios pendientes.';
  document.getElementById('fechas-sin-pendientes').hidden=visibles>0;
 }
 activas.addEventListener('click',()=>{vista.value='activas';actualizar();});
 todas.addEventListener('click',()=>{vista.value='todas';actualizar();});
 filas.forEach(fila => {
  fila.querySelectorAll('input[type="date"]').forEach(campo=>campo.addEventListener('input',actualizar));
  fila.querySelector('[data-mismo-dia]')?.addEventListener('click',()=>{
   const inicio=fila.querySelector('[data-inicio-real]'),fin=fila.querySelector('[data-fin-real]');
   const fecha=inicio.value || fin.value;
   if (!fecha) {inicio.focus();document.getElementById('conteo-fechas-reales').textContent='Indica primero una fecha de inicio o fin y luego pulsa Mismo dia.';return;}
   inicio.value=fecha;fin.value=fecha;actualizar();
  });
 });
 // Fecha de todas las etapas: completa las pendientes (salvo OK Calidad) hasta la etapa elegida.
 const tInicio=document.getElementById('todas-inicio'),tFin=document.getElementById('todas-fin'),tHasta=document.getElementById('todas-hasta'),tMensaje=document.getElementById('todas-mensaje');
 const candidatas=filas.filter(f=>f.querySelector('[data-inicio-real]') && f.dataset.estadoOriginal!=='completada' && f.dataset.codigo!=='OK_CALIDAD');
 candidatas.forEach((f,i)=>tHasta.add(new Option(f.dataset.nombre,String(i),false,i===candidatas.length-1)));
 if (!candidatas.length) document.getElementById('fecha-todas-etapas').hidden=true;
 document.getElementById('todas-mismo-dia').addEventListener('click',()=>{
  const fecha=tInicio.value||tFin.value;
  if (!fecha) {tInicio.focus();tMensaje.textContent='Indica primero una fecha.';return;}
  tInicio.value=fecha;tFin.value=fecha;
 });
 document.getElementById('todas-aplicar').addEventListener('click',()=>{
  if (!tInicio.value) {tInicio.focus();tMensaje.textContent='Indica al menos la fecha de inicio (o usa Mismo dia).';return;}
  if (tFin.value && tFin.value<tInicio.value) {tMensaje.textContent='El fin no puede ser anterior al inicio.';return;}
  let aplicadas=0;
  candidatas.slice(0,Number(tHasta.value)+1).forEach(f=>{
   const inicio=f.querySelector('[data-inicio-real]'),fin=f.querySelector('[data-fin-real]');let cambio=false;
   if (!inicio.value) {inicio.value=tInicio.value;cambio=true;}
   if (tFin.value && !fin.value) {fin.value=tFin.value<inicio.value ? inicio.value : tFin.value;cambio=true;}
   if (cambio) aplicadas++;
  });
  actualizar();
  tMensaje.textContent=aplicadas ? `Fecha aplicada a ${aplicadas} etapas. Revisalas y pulsa Guardar todas las fechas reales.` : 'No habia etapas pendientes sin fecha hasta la elegida.';
 });
 filas.forEach(fila=>fila.querySelector('[data-deshacer]')?.addEventListener('click',()=>{
  const inicio=fila.querySelector('[data-inicio-real]'),fin=fila.querySelector('[data-fin-real]');
  inicio.value=inicio.dataset.original;fin.value=fin.dataset.original;actualizar();
 }));
 form.addEventListener('submit',evento=>{
  if (enviando) {evento.preventDefault();return;}
  if (evento.defaultPrevented) return;
  enviando=true;boton.disabled=true;boton.textContent='Guardando fechas reales...';
 });
 window.addEventListener('pageshow',()=>{enviando=false;boton.disabled=false;boton.textContent='Guardar todas las fechas reales';actualizar();});
 actualizar();
})();
</script>
