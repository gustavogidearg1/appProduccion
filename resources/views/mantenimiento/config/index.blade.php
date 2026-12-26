@extends('layouts.app')
@section('content')
@php($C = \App\Services\ChecklistMantenimiento::class)
<h1 class="h3">Configuración de mantenimiento</h1>
@include('mantenimiento.nav',['editarMant'=>true])
<p class="text-body-secondary">Todo se configura acá, sin programador. Los checklists se versionan como en Calidad: borrador → vigente → obsoleta.</p>
<div class="row g-4">
<div class="col-lg-5">
<div class="card"><div class="card-body">
<h2 class="h5">Tipos de máquina</h2>
@include('mantenimiento.ayuda',['que'=>'Agrupa máquinas iguales, por ejemplo Autoelevador.','porque'=>'Un checklist asignado a un tipo se aplica a todas sus máquinas. El tipo de cada máquina se elige en su ficha.'])
<ul class="list-unstyled mt-2">@forelse($tiposMaquina as $tm)<li class="border-bottom py-1"><details><summary>{{ $tm->nombre }} <span class="badge bg-light text-dark">{{ $cantidades[$tm->id] ?? 0 }} máquinas</span> @unless($tm->activo)<span class="badge bg-secondary">Inactivo</span>@endunless</summary>
<form method="post" action="{{ route('mantenimiento.config.tipos-maquina',$tm->id) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $tm->version }}"><input class="form-control mb-1" name="nombre" required maxlength="120" value="{{ $tm->nombre }}"><textarea class="form-control mb-1" name="descripcion" rows="2">{{ $tm->descripcion }}</textarea><input type="hidden" name="activo" value="0"><div class="form-check"><input class="form-check-input" type="checkbox" name="activo" value="1" id="tma-{{ $tm->id }}" @checked($tm->activo)><label class="form-check-label" for="tma-{{ $tm->id }}">Activo</label></div><button class="btn btn-sm btn-primary mt-1">Guardar</button></form></details></li>
@empty<li class="text-body-secondary">Sin tipos cargados.</li>@endforelse</ul>
<details><summary>Agregar tipo de máquina</summary><form method="post" action="{{ route('mantenimiento.config.tipos-maquina') }}" class="mt-2">@csrf<input class="form-control mb-1" name="nombre" required maxlength="120" placeholder="Nombre"><textarea class="form-control mb-1" name="descripcion" rows="2" placeholder="Descripción (opcional)"></textarea><button class="btn btn-sm btn-primary">Agregar</button></form></details>
</div></div>
</div>
<div class="col-lg-7">
<div class="card"><div class="card-body">
<h2 class="h5">Tipos de registro</h2>
@include('mantenimiento.ayuda',['que'=>'Qué clase de registro es (control diario, revisión trimestral, preventivo...), si es ley, quién lo completa y cada cuánto.','porque'=>'Define las reglas que hereda cada checklist: firma, adjunto, operador habilitado y periodicidad.'])
<ul class="list-unstyled mt-2">@forelse($tiposRegistro as $t)<li class="border-bottom py-2"><details><summary><strong>{{ $t->nombre }}</strong> @if($t->es_ley)<span class="badge bg-danger">Legal</span>@endif @unless($t->activo)<span class="badge bg-secondary">Inactivo</span>@endunless<br><small class="text-body-secondary ms-3">{{ $C::QUIEN[$t->quien_completa] ?? $t->quien_completa }} · {{ $C::periodicidad($t) }}{{ $t->norma ? ' · '.$t->norma : '' }}</small></summary>
<form method="post" action="{{ route('mantenimiento.config.tipos-registro',$t->id) }}" class="mt-2">@csrf<input type="hidden" name="version" value="{{ $t->version }}">@include('mantenimiento.config.tipo-registro-campos',['t'=>$t])<button class="btn btn-sm btn-primary mt-2">Guardar</button></form></details></li>
@empty<li class="text-body-secondary">Sin tipos de registro.</li>@endforelse</ul>
<details><summary>Agregar tipo de registro</summary><form method="post" action="{{ route('mantenimiento.config.tipos-registro') }}" class="mt-2">@csrf @include('mantenimiento.config.tipo-registro-campos',['t'=>null])<button class="btn btn-sm btn-primary mt-2">Agregar</button></form></details>
</div></div>
</div>
<div class="col-12">
<div class="card"><div class="card-body">
<h2 class="h5">Checklists</h2>
@include('mantenimiento.ayuda',['que'=>'Lista de ítems a revisar, asignada a una máquina o a un tipo de máquina.','porque'=>'Cada control guarda la revisión exacta que se usó, así los registros viejos no cambian cuando se modifica el checklist (ISO 9001, 7.5.3 Control de la información documentada).'])
<div class="table-responsive mt-2"><table class="table table-sm align-middle"><thead><tr><th>Checklist</th><th>Tipo de registro</th><th>Se aplica a</th><th>Revisiones</th></tr></thead><tbody>
@forelse($checklists as $cl)@php($revs = $revisiones[$cl->id] ?? collect())
<tr><td><a href="{{ route('mantenimiento.config.checklist',$cl->id) }}">{{ $cl->nombre }}</a> @unless($cl->activo)<span class="badge bg-secondary">Inactivo</span>@endunless</td><td>{{ $cl->tipo_nombre }}</td>
<td>{{ $cl->alcance === 'maquina' ? 'Máquina '.$cl->maquina_numero.' · '.$cl->maquina_nombre : 'Tipo: '.$cl->tipo_maquina_nombre }}</td>
<td>@if($v = $revs->firstWhere('estado','vigente'))<span class="badge bg-success">Vigente rev. {{ $v->numero }}</span>@else<span class="badge bg-warning text-dark">Sin vigente</span>@endif @if($b = $revs->firstWhere('estado','borrador'))<span class="badge bg-info text-dark">Borrador rev. {{ $b->numero }}</span>@endif</td></tr>
@empty<tr><td colspan="4" class="text-body-secondary">Sin checklists.</td></tr>@endforelse</tbody></table></div>
<details><summary>Crear checklist</summary><form method="post" action="{{ route('mantenimiento.config.checklists.crear') }}" class="row g-2 mt-1">@csrf
<div class="col-md-4"><input class="form-control" name="nombre" required maxlength="160" placeholder="Nombre"></div>
<div class="col-md-3"><select class="form-select" name="tipo_registro_id" required><option value="">Tipo de registro</option>@foreach($tiposRegistro as $t)<option value="{{ $t->id }}">{{ $t->nombre }}</option>@endforeach</select></div>
<div class="col-md-2"><select class="form-select" name="alcance"><option value="tipo_maquina">Por tipo</option><option value="maquina">Una máquina</option></select></div>
<div class="col-md-3"><select class="form-select mb-1" name="tipo_maquina_id"><option value="">Tipo de máquina</option>@foreach($tiposMaquina as $tm)<option value="{{ $tm->id }}">{{ $tm->nombre }}</option>@endforeach</select><select class="form-select" name="maquina_id"><option value="">o máquina</option>@foreach($maquinas as $mq)<option value="{{ $mq->id }}">{{ $mq->numero }} · {{ $mq->nombre }}</option>@endforeach</select></div>
<div class="col-12"><button class="btn btn-primary">Crear y cargar ítems</button></div></form></details>
</div></div>
</div>
</div>
@endsection
