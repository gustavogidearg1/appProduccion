@extends('layouts.app')
@section('content')
<div class="container-fluid py-4"><h1>Autocontrol · Chasis {{ $unidad->chasis ?: 'Sin cargar' }}</h1><p>Plan / OIF #{{ $plan->numero }} · {{ $planProducto->producto?->nombre }}</p>
@include('planificacion.mensajes')
<a class="btn btn-outline-secondary mb-3" href="{{ route('planes.productos.unidades',[$plan,$planProducto]) }}">Volver a unidades</a> <a class="btn btn-outline-primary mb-3" target="_blank" href="{{ route('calidad.documentos.registro',$unidad) }}">Imprimir controles del chasis</a>
<div class="card card-body mb-3">@if ($revision)<strong>{{ $revision->codigo }} · {{ $revision->nombre }} · Revisión {{ $revision->revision }}</strong><span>Aprobó {{ $revision->aprobado_por }} · Vigencia {{ $revision->vigente_desde }}</span>@else<strong>Configuración anterior · sin revisión documentada</strong><span>Se conserva la definición disponible al incorporar el historial documental.</span>@endif</div>
@if ($vigente && $unidad->calidad_revision_id!=$vigente->id && !in_array($unidad->estado,['entregada','cancelada']))@php $registrados=$controles->filter(fn($r)=>\App\Services\CalidadDocumental::registrado($r))->count(); @endphp
<div class="alert alert-info">Existe una revisión vigente: {{ $vigente->codigo }} / {{ $vigente->revision }}. Este chasis conserva su configuración anterior.
@if ($registrados)<div class="small mt-1">Tiene {{ $registrados }} {{ $registrados===1 ? 'control registrado' : 'controles registrados' }}: se conservan sin cambios. Se agregan los controles de la revisión vigente que falten y los pendientes toman la definición vigente.</div>@endif
<form method="POST" action="{{ route('calidad.documentos.adoptar',$unidad) }}" class="mt-2">@csrf<label><input type="checkbox" name="confirmar" value="1" required> {{ $registrados ? 'Confirmo completar este chasis con la revisión vigente.' : 'Confirmo aplicar la revisión vigente a este chasis.' }}</label> <button class="btn btn-sm btn-outline-primary">{{ $registrados ? 'Completar con la revisión vigente' : 'Aplicar revisión vigente' }}</button></form></div>@endif
@if ($controles->isEmpty())<p>Sin controles asignados. Prepará y aprobá la planilla de la familia.</p>@else
@include('produccion.planes.calidad.carga-rapida')
@php
 $cantidadRegistrados = $controles->filter(fn($control) => $control->resultado !== 'pendiente' || $control->fecha_control)->count();
@endphp
<details class="card mb-4" id="controles-individuales" @if ($errors->any() && old('modo') !== 'rapido' && old('controles')) open @endif>
<summary class="card-header fw-bold">Controles individuales · consulta y correcciones · {{ $cantidadRegistrados }} de {{ $controles->count() }} registrados</summary>
<div class="card-body"><p class="small text-muted">Muestra los mismos resultados guardados desde Carga rapida, con su valor, fecha y operario. Usa esta seccion para consultar registros, corregirlos o adjuntar evidencias.</p>
<form method="POST" enctype="multipart/form-data" action="{{ route('planes.productos.unidades.calidad.update',[$plan,$planProducto,$unidad]) }}">@csrf @method('PUT')<input type="hidden" name="version" value="{{ $version }}">
@foreach ($controles->groupBy(fn($r)=>\App\Services\CalidadDocumental::definicion($r)['seccion'] ?: ($r->etapa?->nombre ?? 'Controles')) as $seccion=>$filas)
<h2 class="h4 mt-4">{{ $seccion }}</h2>
@if ($revision)@foreach (json_decode($revision->contenido,true)['imagenes'] as $i=>$img)@if ($img['seccion']===$seccion)<a target="_blank" href="{{ route('calidad.documentos.imagen',[$revision->id,$i]) }}"><img alt="{{ $img['pie'] }}" src="{{ route('calidad.documentos.imagen',[$revision->id,$i]) }}" style="max-width:260px;max-height:200px;object-fit:contain"></a>@endif @endforeach @endif
@foreach ($filas as $row)@php $def=\App\Services\CalidadDocumental::definicion($row);$id=$row->id; @endphp
<div class="card card-body mb-2"><strong>{{ $def['nombre'] }} @if ($def['obligatorio'] ?? false)*@endif</strong><p class="small mb-1">{{ $def['descripcion'] ?? '' }}</p>
@if (!empty($def['condicion']))<p class="small text-primary">{{ $def['condicion'] }} · Si no corresponde, elegí No aplica y explicá el motivo.</p>@endif
@if (($def['min']??null)!==null || ($def['max']??null)!==null)<p class="small">Rango: {{ $def['min']??'-' }} a {{ $def['max']??'-' }} {{ $def['unidad_medida']??'' }}</p>@endif
<div class="row g-2"><div class="col-md-3"><label>Resultado<select class="form-select" name="controles[{{ $id }}][resultado]">@foreach (['pendiente'=>'Pendiente','aprobado'=>'Aprobado','observado'=>'Observado / requiere corrección','no_aplica'=>'No aplica'] as $v=>$n)<option value="{{ $v }}" @selected(old("controles.$id.resultado",$row->resultado)===$v)>{{ $n }}</option>@endforeach</select></label></div>
<div class="col-md-3"><label>Valor / detalle {{ $def['unidad_medida']??'' }}<input class="form-control" name="controles[{{ $id }}][valor]" value="{{ old("controles.$id.valor",$row->valor) }}"></label></div>
<div class="col-md-3"><label>Fecha del control<input class="form-control" type="date" name="controles[{{ $id }}][fecha_control]" value="{{ old("controles.$id.fecha_control",$row->fecha_control?->format('Y-m-d')) }}"></label></div>
<div class="col-md-3"><label>Operario / legajo<input class="form-control" name="controles[{{ $id }}][operario]" value="{{ old("controles.$id.operario",$row->operario) }}"></label></div>
@if (($def['tipo_respuesta']??'')==='valor')<div class="col-md-4"><label>Instrumento utilizado<input class="form-control" name="controles[{{ $id }}][instrumento]" value="{{ old("controles.$id.instrumento",$row->instrumento) }}"></label></div>@endif
@if (!empty($def['espesor']))<div class="col-md-4"><label>Criterio de espesor<select class="form-select" name="controles[{{ $id }}][criterio_medicion]"><option value="">Seleccionar</option><option value="color" @selected(old("controles.$id.criterio_medicion", $row->criterio_medicion ?? ($row->fecha_control ? null : 'color'))==='color')>Fondo + color: 50 a 90 µm</option><option value="gris" @selected(old("controles.$id.criterio_medicion", $row->criterio_medicion ?? ($row->fecha_control ? null : 'color'))==='gris')>Fondo + gris: 35 a 65 µm</option></select></label></div>@endif
<div class="col-12"><label class="d-block">Observaciones / motivo de No aplica<textarea class="form-control" name="controles[{{ $id }}][observaciones]" rows="1">{{ old("controles.$id.observaciones",$row->observaciones) }}</textarea></label></div>
<div class="col-md-6"><label>Evidencia opcional (JPG, PNG o WEBP, 5 MB)<input class="form-control" type="file" accept="image/jpeg,image/png,image/webp" name="controles[{{ $id }}][evidencia]"></label>@if ($row->evidencia_path)<a target="_blank" href="{{ route('calidad.evidencia',[$unidad,$row]) }}">Ver evidencia actual</a>@endif</div>
</div></div>@endforeach @endforeach
<label class="d-block mt-3">Motivo de corrección (necesario si cambiás un control ya registrado)<textarea class="form-control" name="motivo_correccion">{{ old('motivo_correccion') }}</textarea></label>
<p class="small text-muted mt-2">Guardar conserva el historial. Una observación mantiene pendiente la conformidad; No aplica requiere justificación. OK Calidad se completa automaticamente cuando todos los controles obligatorios cumplen y las etapas anteriores estan completas. Las demas etapas se inician desde Avances.</p>
<button class="btn btn-primary mb-4 mt-2">Guardar autocontrol</button></form></div></details>@endif
<details class="border rounded p-3"><summary>Historial de registros y correcciones</summary>@forelse ($historial as $h)<details class="mt-2"><summary>{{ $h->created_at }} · {{ $h->responsable }} · {{ $h->motivo }}</summary><pre style="white-space:pre-wrap">Antes: {{ json_encode(json_decode($h->anterior),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}
Después: {{ json_encode(json_decode($h->nuevo),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>@foreach (['anterior'=>'Evidencia anterior','nuevo'=>'Evidencia nueva'] as $lado=>$titulo)@if (!empty(json_decode($h->$lado,true)['evidencia_path']))<a class="btn btn-sm btn-outline-secondary me-2" target="_blank" href="{{ route('calidad.evidencia.historial',[$unidad,$h->id,$lado]) }}">{{ $titulo }}</a>@endif @endforeach</details>@empty<p class="mt-2">Sin registros nuevos.</p>@endforelse{{ $historial->links('pagination::bootstrap-5') }}</details>
</div><script>
    document.querySelectorAll('select[name^="controles["][name$="[resultado]"]').forEach(resultado => {
        resultado.addEventListener('change', () => {
            const nombreFecha = resultado.name.replace(/\[resultado\]$/, '[fecha_control]');
            const fecha = resultado.form.elements.namedItem(nombreFecha);

            if (resultado.value !== 'pendiente' && fecha && !fecha.value) {
                fecha.value = new Intl.DateTimeFormat('sv-SE', {
                    timeZone: 'America/Argentina/Buenos_Aires',
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                }).format(new Date());
            }
        });
    });
</script>
@endsection
