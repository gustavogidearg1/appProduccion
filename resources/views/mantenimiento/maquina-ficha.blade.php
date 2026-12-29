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
@php($docActivos = $documentos->whereNotIn('estado', ['anulado','reemplazado'])->sortBy(fn ($d) => [['vencido'=>0,'proximo'=>1,'vigente'=>2][$d->estado] ?? 3, $d->titulo]))
@php($docViejos = $documentos->whereIn('estado', ['anulado','reemplazado']))
@php($verDoc = fn ($doc) => $doc->url ? $doc->url : route('mantenimiento.documentos.ver',[$m->id,$doc->id]))
<ul class="list-unstyled mt-2">@forelse($docActivos as $doc)<li class="py-2 border-bottom"><i class="bi {{ $doc->url ? 'bi-link-45deg' : 'bi-file-earmark-pdf' }}"></i>
<a href="{{ $verDoc($doc) }}" target="_blank" rel="noopener noreferrer">{{ $doc->titulo }}</a>
<small class="text-body-secondary">· {{ $C::DOCUMENTOS[$doc->tipo] ?? $doc->tipo }}@if($doc->emisor) · {{ $doc->emisor }}@endif</small>
@if($doc->estado !== 'sin_vencimiento')<br><span class="badge {{ $C::ESTADOS_DOCUMENTO[$doc->estado][1] }}">{{ $C::ESTADOS_DOCUMENTO[$doc->estado][0] }}</span> <small>{{ $doc->estado === 'vencido' ? 'Venció' : 'Vence' }} el {{ \Carbon\Carbon::parse($doc->vencimiento)->format('d/m/Y') }}@if($doc->fecha_emision) · emitido el {{ \Carbon\Carbon::parse($doc->fecha_emision)->format('d/m/Y') }}@endif</small>@endif
@if($editar)<div class="d-flex flex-wrap gap-3 mt-1">
<details><summary class="small text-primary">Renovar</summary><form method="post" enctype="multipart/form-data" action="{{ route('mantenimiento.documentos.crear',$m->id) }}" class="mt-2">@csrf<input type="hidden" name="renueva" value="{{ $doc->id }}">
<p class="small text-body-secondary mb-2">Cargá el documento nuevo. El actual queda como versión anterior en el historial.</p>
@include('mantenimiento.documento-campos',['doc'=>$doc])<button class="btn btn-sm btn-primary mt-2">Guardar renovación</button></form></details>
<details><summary class="small text-danger">Anular</summary><form method="post" action="{{ route('mantenimiento.documentos.anular',[$m->id,$doc->id]) }}" class="d-flex gap-1 mt-1">@csrf<input class="form-control form-control-sm" name="motivo" required minlength="3" placeholder="Motivo" aria-label="Motivo"><button class="btn btn-sm btn-outline-danger">Anular</button></form></details>
</div>@endif</li>
@empty<li class="text-body-secondary">Sin documentos cargados.</li>@endforelse</ul>
@if($docViejos->isNotEmpty())<details class="mb-2"><summary class="small">Versiones anteriores y anulados ({{ $docViejos->count() }})</summary><ul class="list-unstyled small mt-1 mb-0">@foreach($docViejos as $doc)
<li class="py-1 text-body-secondary"><a class="link-secondary" href="{{ $verDoc($doc) }}" target="_blank" rel="noopener noreferrer">{{ $doc->titulo }}</a>@if($doc->vencimiento) · vencía el {{ \Carbon\Carbon::parse($doc->vencimiento)->format('d/m/Y') }}@endif ·
@if($doc->estado === 'reemplazado')Reemplazado el {{ \Carbon\Carbon::parse($doc->reemplazado_en)->format('d/m/Y') }} por {{ $doc->reemplazado_nombre }}@else Anulado: {{ $doc->motivo_anulacion }}@endif</li>@endforeach</ul></details>@endif
@if($editar)<details><summary>Agregar documento o link</summary><form method="post" enctype="multipart/form-data" action="{{ route('mantenimiento.documentos.crear',$m->id) }}" class="mt-2">@csrf
@include('mantenimiento.documento-campos',['doc'=>null])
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
