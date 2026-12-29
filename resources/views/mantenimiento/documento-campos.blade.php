{{-- Campos del documento del equipo; $doc = documento que se renueva (o null para uno nuevo). --}}
@php($pre = $doc ? 'ren'.$doc->id : 'nuevo')
<div class="row g-2">
<div class="col-md-7"><label class="form-label small mb-0" for="{{ $pre }}-titulo">Título</label><input class="form-control" id="{{ $pre }}-titulo" name="titulo" required maxlength="255" value="{{ $doc->titulo ?? '' }}" placeholder="Ej. Manual de operación"></div>
<div class="col-md-5"><label class="form-label small mb-0" for="{{ $pre }}-tipo">Tipo</label><select class="form-select" id="{{ $pre }}-tipo" name="tipo">@foreach($C::DOCUMENTOS as $k=>$v)<option value="{{ $k }}" @selected(($doc->tipo ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
<div class="col-12"><input class="form-control" name="url" type="url" placeholder="Link (https://...)" aria-label="Link"></div>
<div class="col-12"><label class="form-label small mb-0" for="{{ $pre }}-archivo">o archivo PDF / imagen (máx. 20 MB)</label><input class="form-control" id="{{ $pre }}-archivo" type="file" name="archivo" accept=".pdf,image/*"></div>
<div class="col-md-4"><label class="form-label small mb-0" for="{{ $pre }}-emisor">Emitido por</label><input class="form-control" id="{{ $pre }}-emisor" name="emisor" maxlength="255" value="{{ $doc->emisor ?? '' }}" placeholder="Ej. proveedor, ente"></div>
<div class="col-6 col-md-4"><label class="form-label small mb-0" for="{{ $pre }}-emision">Fecha de emisión</label><input class="form-control" id="{{ $pre }}-emision" type="date" name="fecha_emision"></div>
<div class="col-6 col-md-4"><label class="form-label small mb-0" for="{{ $pre }}-vence">Vence</label><input class="form-control" id="{{ $pre }}-vence" type="date" name="vencimiento"></div>
<div class="col-12 form-text mt-0">Dejá «Vence» vacío si el documento no vence (manual, despiece). Si vence, te avisamos {{ $C::DIAS_AVISO }} días antes.</div>
</div>
