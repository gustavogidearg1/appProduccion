{{-- Campos de un documento del proveedor, compartidos entre Agregar y Renovar. $doc: el que se renueva (o null). --}}
<div class="row g-2">
    <div class="col-md-5">
        <label class="form-label small mb-1" for="tipo-{{ $sufijo }}">Tipo *</label>
        <select class="form-select form-select-sm" id="tipo-{{ $sufijo }}" name="tipo" required>
            @foreach(\App\Models\Proveedor::DOCUMENTOS as $k => $v)<option value="{{ $k }}" @selected(($doc->tipo ?? null) === $k)>{{ $v }}</option>@endforeach
        </select>
    </div>
    <div class="col-md-7">
        <label class="form-label small mb-1" for="titulo-{{ $sufijo }}">Título *</label>
        <input class="form-control form-control-sm" id="titulo-{{ $sufijo }}" name="titulo" required maxlength="255" value="{{ $doc->titulo ?? '' }}" placeholder="Por ejemplo: Póliza RC 2027 · Aseguradora">
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="archivo-{{ $sufijo }}">Archivo (PDF o foto)</label>
        <input class="form-control form-control-sm" type="file" id="archivo-{{ $sufijo }}" name="archivo" accept=".pdf,image/*">
    </div>
    <div class="col-md-6">
        <label class="form-label small mb-1" for="url-{{ $sufijo }}">O enlace</label>
        <input class="form-control form-control-sm" type="url" id="url-{{ $sufijo }}" name="url" maxlength="1000" placeholder="https://…">
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="emision-{{ $sufijo }}">Emitido el</label>
        <input class="form-control form-control-sm" type="date" id="emision-{{ $sufijo }}" name="fecha_emision">
    </div>
    <div class="col-6 col-md-3">
        <label class="form-label small mb-1" for="vence-{{ $sufijo }}">Vence</label>
        <input class="form-control form-control-sm" type="date" id="vence-{{ $sufijo }}" name="vencimiento">
    </div>
    <div class="col-md-6 align-self-end"><small class="text-body-secondary">Si no tiene vencimiento, dejalo vacío: no se inventa una fecha.</small></div>
</div>
