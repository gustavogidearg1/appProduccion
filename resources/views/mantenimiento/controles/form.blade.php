@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
@php($tipo = $contenido['tipo'] ?? [])
@php([$puede, $avisos] = $aviso)
<div class="container-fluid px-0" style="max-width:760px">
<h1 class="h4 mb-1">{{ $c->nombre }}</h1>
<p class="mb-2 text-body-secondary">{{ $m->numero }} · {{ $m->nombre }} · Rev. {{ $c->revision_numero }} @if(!empty($tipo['es_ley']))<span class="badge bg-danger">Legal</span>@endif</p>
@include('mantenimiento.ayuda',['que'=>$tipo['ayuda'] ?? ($tipo['nombre'] ?? ''),'porque'=>!empty($tipo['es_ley']) ? 'Es una obligación legal: cada ítem se revisa y se marca uno por uno.' : 'Registro de mantenimiento del equipo (ISO 9001, 7.1.3).','fuente'=>$tipo['norma'] ?? ''])
@if(session('success'))<div class="alert alert-success mt-2">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="alert alert-warning mt-2">{{ session('warning') }}</div>@endif
@if($errors->any())<div class="alert alert-danger mt-2"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@foreach($avisos as $a)<div class="alert {{ $puede ? 'alert-warning' : 'alert-danger' }} mt-2 py-2">{{ $a }}</div>@endforeach
@if($m->bloqueo)<div class="alert alert-danger mt-2"><strong>Equipo {{ $m->bloqueo === 'frenada' ? 'frenado' : 'en reparación' }}.</strong> No usar hasta que el supervisor lo habilite.</div>@endif
@if($puede)
<form method="post" enctype="multipart/form-data" action="{{ $x ? route('mantenimiento.controles.actualizar',$x->id) : route('mantenimiento.controles.crear',[$m->id,$c->id]) }}" id="form-control" class="mt-3">@csrf
@if($x)<input type="hidden" name="version" value="{{ $x->version }}">@endif
<div class="row g-2 mb-3">
<div class="col-6"><label class="form-label">Fecha</label><input class="form-control form-control-lg" type="date" name="fecha" max="{{ today()->toDateString() }}" value="{{ old('fecha',$x->fecha ?? today()->toDateString()) }}" required></div>
<div class="col-6"><label class="form-label">Hora</label><input class="form-control form-control-lg" type="time" name="hora" value="{{ old('hora',$x ? substr((string)$x->hora,0,5) : now()->format('H:i')) }}"></div>
<div class="col-12"><label class="form-label">Horómetro (opcional)</label><input class="form-control form-control-lg" type="number" step="0.1" min="0" inputmode="decimal" name="horometro" value="{{ old('horometro',$x->horometro ?? '') }}" placeholder="{{ $m->horometro !== null ? 'Último: '.$m->horometro.' h' : 'Sin dato' }}">
@include('mantenimiento.ayuda',['que'=>'Horas de uso que marca el equipo.','porque'=>'Permite programar el mantenimiento por horas de uso. Si no se ve, dejalo vacío: no se inventa.'])</div>
<div class="col-12"><small class="text-body-secondary">Completa: {{ auth()->user()->name }}</small></div>
</div>
@if(collect($contenido['items'] ?? [])->contains(fn($i) => $C::permiteTodoOk($i)))
<button type="button" class="btn btn-outline-success w-100 mb-3" id="todo-ok"><i class="bi bi-check2-all"></i> Todo OK (solo ítems no legales y sin medición)</button>
@endif
@foreach($contenido['items'] ?? [] as $n => $item)
@php($k = $item['clave'])
@php($r = $respuestas[$k] ?? null)
@php($resp = old("respuestas.$k.respuesta", $r->respuesta ?? null))
<div class="card mb-3 item-control" data-todo-ok="{{ $C::permiteTodoOk($item) ? 1 : 0 }}"><div class="card-body">
<div class="d-flex justify-content-between gap-2"><h2 class="h6 mb-1">{{ $n + 1 }}. {{ $item['texto'] }}</h2><div class="text-nowrap">@if(!empty($item['es_ley']))<span class="badge bg-danger">Legal</span>@endif @if(!empty($item['obligatorio']))<span class="badge bg-secondary">Obligatorio</span>@endif</div></div>
@include('mantenimiento.ayuda',['que'=>$item['ayuda_que'] ?? '','porque'=>$item['ayuda_porque'] ?? '','fuente'=>$item['ayuda_fuente'] ?? ''])
@if($item['tipo'] === 'ok_nook')
<div class="btn-group w-100 mt-2" role="group">
@foreach(['ok'=>['OK','success'],'no_ok'=>['No OK','danger'],'no_aplica'=>['No aplica','secondary']] as $v=>[$label,$color])
<input type="radio" class="btn-check resp" name="respuestas[{{ $k }}][respuesta]" id="r-{{ $k }}-{{ $v }}" value="{{ $v }}" @checked($resp===$v)><label class="btn btn-outline-{{ $color }} btn-lg py-3" for="r-{{ $k }}-{{ $v }}">{{ $label }}</label>
@endforeach</div>
@elseif($item['tipo'] === 'medicion')
<div class="input-group input-group-lg mt-2"><input class="form-control" inputmode="decimal" name="respuestas[{{ $k }}][valor]" value="{{ old("respuestas.$k.valor",$r->valor ?? '') }}" placeholder="Valor medido">@if($item['unidad'])<span class="input-group-text">{{ $item['unidad'] }}</span>@endif</div>
@if($item['min'] !== null || $item['max'] !== null)<small class="text-body-secondary">Rango aceptado: {{ $item['min'] ?? '—' }} a {{ $item['max'] ?? '—' }} {{ $item['unidad'] }}. Fuera de rango queda No OK.</small>@endif
<div class="form-check mt-1"><input class="form-check-input resp" type="checkbox" name="respuestas[{{ $k }}][respuesta]" value="no_aplica" id="na-{{ $k }}" @checked($resp==='no_aplica')><label class="form-check-label" for="na-{{ $k }}">No aplica</label></div>
@else
<input class="form-control form-control-lg mt-2" name="respuestas[{{ $k }}][valor]" maxlength="255" value="{{ old("respuestas.$k.valor",$r->valor ?? '') }}">
@endif
<div class="detalle-no-ok mt-2 {{ $resp === 'no_ok' || ($r->observacion ?? false) ? '' : 'd-none' }}">
<label class="form-label">¿Qué viste? <span class="text-danger">(obligatorio si es No OK)</span></label>
<textarea class="form-control" name="respuestas[{{ $k }}][observacion]" rows="2">{{ old("respuestas.$k.observacion",$r->observacion ?? '') }}</textarea>
<label class="form-label mt-2">Foto (opcional)</label><input class="form-control" type="file" name="fotos[{{ $k }}]" accept="image/*" capture="environment">
@if($r && $r->foto_ruta)<small class="text-success">Ya hay una foto cargada.</small>@endif
</div>
@if($item['tipo'] !== 'ok_nook')<button type="button" class="btn btn-link btn-sm px-0 ver-obs">Agregar observación</button>@endif
</div></div>
@endforeach
<div class="card mb-3 border-danger d-none" id="caja-frenar"><div class="card-body">
<div class="form-check form-switch fs-5"><input class="form-check-input" type="checkbox" name="frenar" value="1" id="frenar" @checked(old('frenar'))><label class="form-check-label" for="frenar">Frenar el equipo: no usar hasta que decida el supervisor</label></div>
<small class="text-body-secondary">Hay ítems No OK. Se creará una orden correctiva de prioridad alta y se avisará a Mantenimiento. Solo el supervisor puede volver a habilitar el equipo.</small>
</div></div>
<div class="mb-3"><label class="form-label">Observaciones generales (opcional)</label><textarea class="form-control" name="observaciones" rows="2">{{ old('observaciones',$x->observaciones ?? '') }}</textarea></div>
@if(!empty($tipo['exige_adjunto']))<div class="mb-3"><label class="form-label">Informe o certificado (PDF o imagen) <span class="text-danger">obligatorio</span></label><input class="form-control" type="file" name="adjunto" accept=".pdf,image/*">@if($x && $x->adjunto_ruta)<small class="text-success">Ya adjuntado: {{ $x->adjunto_nombre }}</small>@endif</div>@endif
@if(!empty($tipo['exige_firma']))
<div class="form-check mb-3 p-3 border rounded"><input class="form-check-input ms-0 me-2" type="checkbox" name="declaracion" value="1" id="declaracion" @checked(old('declaracion'))><label class="form-check-label" for="declaracion">Declaro que revisé personalmente cada ítem y que lo registrado es verdadero. Firma: <strong>{{ auth()->user()->name }}</strong>, con fecha y hora de este envío.</label></div>
@endif
<div class="d-grid gap-2 d-md-flex mb-5">
<button class="btn btn-success btn-lg flex-fill" name="accion" value="completar"><i class="bi bi-pen"></i> Firmar y completar</button>
<button class="btn btn-outline-secondary btn-lg" name="accion" value="borrador" formnovalidate><i class="bi bi-save"></i> Guardar borrador</button>
</div>
</form>
@endif
</div>
<script>
(function () {
  const form = document.getElementById('form-control'); if (!form) return;
  const refrescar = () => {
    let hayNoOk = false;
    form.querySelectorAll('.item-control').forEach(card => {
      const noOk = card.querySelector('input.resp[value="no_ok"]:checked');
      if (noOk) { hayNoOk = true; card.querySelector('.detalle-no-ok').classList.remove('d-none'); }
    });
    document.getElementById('caja-frenar').classList.toggle('d-none', !hayNoOk);
  };
  form.addEventListener('change', refrescar);
  form.querySelectorAll('.ver-obs').forEach(b => b.addEventListener('click', () => { b.closest('.card-body').querySelector('.detalle-no-ok').classList.remove('d-none'); b.remove(); }));
  const todo = document.getElementById('todo-ok');
  if (todo) todo.addEventListener('click', () => {
    form.querySelectorAll('.item-control[data-todo-ok="1"]').forEach(card => {
      if (!card.querySelector('input.resp:checked')) { const ok = card.querySelector('input.resp[value="ok"]'); if (ok) ok.checked = true; }
    });
    refrescar();
  });
  refrescar();
})();
</script>
@endsection
