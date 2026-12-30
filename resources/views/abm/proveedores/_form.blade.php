@if($errors->any())
<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<div class="row g-3">
    <div class="col-md-6">
        <label for="nombre" class="form-label">Nombre o razón social *</label>
        <input type="text" class="form-control" id="nombre" name="nombre" maxlength="255" required value="{{ old('nombre', $proveedor->nombre) }}">
    </div>
    <div class="col-md-3">
        <label for="cuit" class="form-label">CUIT</label>
        <input type="text" class="form-control" id="cuit" name="cuit" maxlength="20" inputmode="numeric" placeholder="30-12345678-9" value="{{ old('cuit', $proveedor->cuit) }}">
    </div>
    <div class="col-md-3">
        <label for="CodSistema" class="form-label">Código del sistema de gestión</label>
        <input type="text" class="form-control" id="CodSistema" name="CodSistema" maxlength="64" value="{{ old('CodSistema', $proveedor->CodSistema) }}">
        <small class="text-body-secondary">Si lo tiene. Si no, dejalo vacío.</small>
    </div>
    <div class="col-md-6">
        <label for="rubro" class="form-label">Rubro</label>
        <input type="text" class="form-control" id="rubro" name="rubro" maxlength="120" list="rubros-proveedor" placeholder="Por ejemplo: Electricidad, Hidráulica, Compresores" value="{{ old('rubro', $proveedor->rubro) }}">
        <datalist id="rubros-proveedor">@foreach(\App\Models\Proveedor::whereNotNull('rubro')->distinct()->orderBy('rubro')->pluck('rubro') as $r)<option value="{{ $r }}">@endforeach</datalist>
    </div>
    <div class="col-md-6">
        <label for="contacto" class="form-label">Persona de contacto</label>
        <input type="text" class="form-control" id="contacto" name="contacto" maxlength="255" value="{{ old('contacto', $proveedor->contacto) }}">
    </div>
    <div class="col-md-6">
        <label for="telefono" class="form-label">Teléfono</label>
        <input type="text" class="form-control" id="telefono" name="telefono" maxlength="50" value="{{ old('telefono', $proveedor->telefono) }}">
    </div>
    <div class="col-md-6">
        <label for="email" class="form-label">Correo</label>
        <input type="email" class="form-control" id="email" name="email" maxlength="255" value="{{ old('email', $proveedor->email) }}">
    </div>
    <div class="col-md-8">
        <label for="direccion" class="form-label">Dirección</label>
        <input type="text" class="form-control" id="direccion" name="direccion" maxlength="255" value="{{ old('direccion', $proveedor->direccion) }}">
    </div>
    <div class="col-md-4">
        <label for="localidad" class="form-label">Localidad</label>
        <input type="text" class="form-control" id="localidad" name="localidad" maxlength="120" value="{{ old('localidad', $proveedor->localidad) }}">
    </div>
    <div class="col-12">
        <label for="observaciones" class="form-label">Observaciones</label>
        <textarea class="form-control" id="observaciones" name="observaciones" rows="3" maxlength="5000" placeholder="Qué trabajos hace para nosotros, horarios, condiciones…">{{ old('observaciones', $proveedor->observaciones) }}</textarea>
    </div>
    <div class="col-12">
        <input type="hidden" name="activo" value="0">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1" @checked(old('activo', $proveedor->activo ?? true))>
            <label class="form-check-label" for="activo">Proveedor activo</label>
        </div>
        <small class="text-body-secondary">Un proveedor inactivo no se ofrece para trabajos nuevos, pero sus datos y documentos quedan guardados.</small>
    </div>
</div>
