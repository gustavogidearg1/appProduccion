@php($C = \App\Services\ChecklistMantenimiento::class)
@if($m->bloqueo)
<div class="alert {{ $m->bloqueo === 'frenada' ? 'alert-danger' : 'alert-warning' }} d-flex flex-wrap justify-content-between gap-2">
<div><strong><i class="bi bi-sign-stop"></i> {{ $m->bloqueo === 'frenada' ? 'Equipo frenado: no usar hasta que decida el supervisor' : 'Equipo en reparación: no usar' }}</strong><br><small>Desde {{ $m->bloqueo_desde }} · {{ $m->bloqueo_motivo }}</small></div>
</div>
@endif
<div class="row g-3 mb-4">
<div class="col-lg-6"><div class="card h-100"><div class="card-body">
<h2 class="h5">Datos del equipo</h2>
<dl class="row mb-0 small">
<dt class="col-5">Tipo</dt><dd class="col-7">{{ $tipoMaquina->nombre ?? 'Sin tipo' }}</dd>
<dt class="col-5">Modelo / serie</dt><dd class="col-7">{{ $m->modelo ?: 'sin dato' }} / {{ $m->serie ?: 'sin dato' }}</dd>
<dt class="col-5">Año</dt><dd class="col-7">{{ $m->anio ?: 'sin dato' }}</dd>
<dt class="col-5">Horómetro</dt><dd class="col-7">{{ $m->horometro !== null ? number_format($m->horometro,1,',','.').' h ('.$m->horometro_fecha.')' : 'sin dato' }}</dd>
</dl>
@include('mantenimiento.ayuda',['que'=>'Ficha técnica de la máquina.','porque'=>'Identifica el equipo en registros, órdenes y auditorías (ISO 9001, 7.1.3 Infraestructura).'])
@if($editar)
<div class="border-top mt-3 pt-3">
<h3 class="h6"><i class="bi bi-qr-code"></i> Código QR para el celular</h3>
@if($m->qr_token)
<p class="small mb-2">Tiene QR. Al escanearlo, el operador entra directo al control de este equipo.</p>
<div class="d-flex flex-wrap gap-2">
<a class="btn btn-sm btn-primary" target="_blank" href="{{ route('mantenimiento.qr.etiquetas',['maquina'=>$m->id]) }}">Imprimir etiqueta</a>
<form method="post" action="{{ route('mantenimiento.qr.generar',$m->id) }}" onsubmit="return confirm('La etiqueta que ya está pegada dejará de funcionar. ¿Generar un QR nuevo?')">@csrf<button class="btn btn-sm btn-outline-secondary">Generar uno nuevo</button></form>
<form method="post" action="{{ route('mantenimiento.qr.quitar',$m->id) }}" onsubmit="return confirm('¿Quitar el QR? La etiqueta pegada dejará de funcionar.')">@csrf<button class="btn btn-sm btn-outline-danger">Quitar QR</button></form>
</div>
@else
<p class="small mb-2">Sin QR. Generalo si el operador hace un control de este equipo desde el celular (autoelevador, camioneta, cualquier equipo con checklist).</p>
<form method="post" action="{{ route('mantenimiento.qr.generar',$m->id) }}">@csrf<button class="btn btn-sm btn-primary">Generar QR</button></form>
@endif
</div>
@endif
</div></div></div>
<div class="col-lg-6"><div class="card h-100"><div class="card-body">
<h2 class="h5">Controles con checklist</h2>
@forelse($checklists as $cl)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom py-2"><div><strong>{{ $cl->nombre }}</strong> @if($cl->es_ley)<span class="badge bg-danger">Legal</span>@endif<br><small class="text-body-secondary">{{ $C::periodicidad($cl) }} · Rev. {{ $cl->revision_numero }}</small></div>
@if($m->estado === 'activa')<a class="btn btn-success btn-lg" href="{{ route('mantenimiento.controles.nuevo',[$m->id,$cl->id]) }}"><i class="bi bi-clipboard-check"></i> Completar</a>@endif</div>
@empty<p class="text-body-secondary mb-0">No hay checklists vigentes para esta máquina.@if($editar) Asignale un tipo de máquina o creá un checklist en <a href="{{ route('mantenimiento.config') }}">Configuración</a>.@endif</p>@endforelse
@if($controles->isNotEmpty())<h3 class="h6 mt-3">Últimos controles</h3><ul class="list-unstyled small mb-0">@foreach($controles as $x)<li><a href="{{ route('mantenimiento.controles.ver',$x->id) }}">{{ $x->fecha }} {{ $x->hora ? substr($x->hora,0,5) : '' }} · {{ $x->checklist_nombre }}</a> · {{ $x->user_nombre }} · @if($x->estado==='anulada')<span class="badge bg-secondary">Anulado</span>@elseif($x->resultado==='no_ok')<span class="badge bg-danger">No OK</span>@else<span class="badge bg-success">OK</span>@endif</li>@endforeach</ul>@endif
</div></div></div>
</div>
<div class="row g-3 mb-4">
<div class="col-lg-6"><div class="card h-100"><div class="card-body">
<h2 class="h5">Manuales y documentos</h2>
@include('mantenimiento.ayuda',['que'=>'Manual del fabricante, despiece, certificados y habilitaciones del equipo.','porque'=>'El operador y Mantenimiento deben tener a mano las instrucciones del fabricante (ISO 9001, 7.5 Información documentada).'])
<ul class="list-unstyled mt-2">@forelse($documentos as $doc)<li class="py-1 {{ $doc->anulado_en ? 'text-decoration-line-through text-body-secondary' : '' }}"><i class="bi {{ $doc->url ? 'bi-link-45deg' : 'bi-file-earmark-pdf' }}"></i>
@if($doc->url)<a href="{{ $doc->url }}" target="_blank" rel="noopener noreferrer">{{ $doc->titulo }}</a>@else<a href="{{ route('mantenimiento.documentos.ver',[$m->id,$doc->id]) }}" target="_blank">{{ $doc->titulo }}</a>@endif
<small class="text-body-secondary">· {{ $C::DOCUMENTOS[$doc->tipo] ?? $doc->tipo }}</small>
@if($doc->anulado_en)<small> · Anulado: {{ $doc->motivo_anulacion }}</small>@elseif($editar)<details class="d-inline-block ms-2"><summary class="small text-danger">Anular</summary><form method="post" action="{{ route('mantenimiento.documentos.anular',[$m->id,$doc->id]) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="motivo" required minlength="3" placeholder="Motivo"><button class="btn btn-sm btn-outline-danger">Anular</button></form></details>@endif</li>
@empty<li class="text-body-secondary">Sin documentos cargados.</li>@endforelse</ul>
@if($editar)<details><summary>Agregar documento o link</summary><form method="post" enctype="multipart/form-data" action="{{ route('mantenimiento.documentos.crear',$m->id) }}" class="mt-2">@csrf
<div class="row g-2"><div class="col-md-7"><input class="form-control" name="titulo" required maxlength="255" placeholder="Título (ej. Manual de operación)"></div><div class="col-md-5"><select class="form-select" name="tipo">@foreach($C::DOCUMENTOS as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
<div class="col-12"><input class="form-control" name="url" type="url" placeholder="Link (https://...)"></div><div class="col-12"><label class="form-label small">o archivo PDF / imagen (máx. 20 MB)</label><input class="form-control" type="file" name="archivo" accept=".pdf,image/*"></div></div>
<button class="btn btn-primary mt-2">Agregar</button></form></details>@endif
</div></div></div>
<div class="col-lg-6"><div class="card h-100"><div class="card-body">
<h2 class="h5">Habilitación de uso</h2>
@include('mantenimiento.ayuda',['que'=>'Registro de quién frenó el equipo y qué decidió el supervisor.','porque'=>'Un equipo con una falla de seguridad no se usa hasta que un responsable lo habilite, con nombre, fecha y hora.'])
<p class="mb-2">Estado: <strong>{{ $m->bloqueo === 'frenada' ? 'Frenado (espera decisión)' : ($m->bloqueo === 'en_reparacion' ? 'En reparación' : 'Habilitado') }}</strong></p>
@if(!$m->bloqueo && ($editar || $esOperador))<details class="mb-2"><summary class="text-danger">Frenar equipo</summary><form method="post" action="{{ route('mantenimiento.maquinas.frenar',$m->id) }}" class="mt-2">@csrf<textarea class="form-control" name="motivo" required minlength="3" placeholder="¿Qué pasa con el equipo?"></textarea><button class="btn btn-danger mt-2">Frenar: no usar</button></form></details>@endif
@if($editar)<details @if($m->bloqueo) open @endif><summary>Decisión del supervisor</summary><form method="post" action="{{ route('mantenimiento.maquinas.decision',$m->id) }}" class="mt-2">@csrf
<div class="btn-group flex-wrap mb-2" role="group">@foreach($C::DECISIONES as $k=>$v)<input type="radio" class="btn-check" name="decision" id="dec-{{ $k }}" value="{{ $k }}" required><label class="btn btn-outline-primary" for="dec-{{ $k }}">{{ $v }}</label>@endforeach</div>
<textarea class="form-control" name="motivo" required minlength="3" placeholder="Motivo de la decisión"></textarea><button class="btn btn-primary mt-2">Registrar decisión</button></form></details>@endif
@if($decisiones->isNotEmpty())<ul class="list-unstyled small mt-2 mb-0">@foreach($decisiones as $dc)<li>{{ $dc->decidido_en }} · <strong>{{ $C::DECISIONES[$dc->decision] ?? $dc->decision }}</strong> · {{ $dc->user_nombre }}: {{ $dc->motivo }}</li>@endforeach</ul>@endif
</div></div></div>
</div>
