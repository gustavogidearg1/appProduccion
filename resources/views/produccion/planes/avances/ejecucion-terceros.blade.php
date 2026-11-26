@php
    $recuperarEjecucion = (string) old('etapa_ejecucion') === (string) $etapa->id;
    $datosEjecucion = \App\Services\EjecucionTerceros::datos($avance);
    $valorEjecucion = fn ($campo) => $recuperarEjecucion ? old($campo) : $datosEjecucion[$campo];
@endphp
<dialog id="ejecucion-{{ $etapa->id }}" data-dialog-ejecucion @if ($recuperarEjecucion) data-recuperar @endif aria-labelledby="titulo-ejecucion-{{ $etapa->id }}" style="width:min(680px,95vw);max-height:90vh;border:0;border-radius:12px;padding:0">
<div class="bg-dark text-white d-flex justify-content-between align-items-center p-3"><h2 class="h5 mb-0" id="titulo-ejecucion-{{ $etapa->id }}">{{ $etapa->nombre }} · Plan #{{ $plan->numero }}</h2><button type="button" class="btn-close btn-close-white" data-cerrar-ejecucion aria-label="Cerrar"></button></div>
<form method="post" action="{{ route('planes.avances.ejecucion', [$plan,$etapa]) }}" class="p-3">
@csrf
@method('PUT')
<input type="hidden" name="etapa_ejecucion" value="{{ $etapa->id }}">
<input type="hidden" name="version_ejecucion" value="{{ $recuperarEjecucion ? old('version_ejecucion') : \App\Services\EjecucionTerceros::version($avance) }}">
<p>La modalidad corresponde a esta etapa y a todos los chasis del plan.</p>
@if ($recuperarEjecucion && $errors->any())<div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<label class="form-label" for="modalidad-{{ $etapa->id }}">Modalidad *</label>
<select id="modalidad-{{ $etapa->id }}" name="modalidad_ejecucion" class="form-select mb-3" required><option value="interno" @selected($valorEjecucion('modalidad_ejecucion') === 'interno')>Interno</option><option value="tercero" @selected($valorEjecucion('modalidad_ejecucion') === 'tercero')>Tercero</option></select>
<div data-campos-tercero>
<label for="proveedor-{{ $etapa->id }}" class="form-label">Proveedor *</label><input id="proveedor-{{ $etapa->id }}" name="proveedor_tercero" class="form-control mb-3" maxlength="200" value="{{ $valorEjecucion('proveedor_tercero') }}" placeholder="Nombre o razon social del proveedor">
<div class="row g-3 mb-3">
@foreach (['tercero_envio'=>'Fecha de envio real','tercero_retorno_previsto'=>'Retorno previsto','tercero_recepcion'=>'Fecha de recepcion real'] as $campo=>$etiqueta)
<div class="col-sm-4"><label for="{{ $campo }}-{{ $etapa->id }}" class="form-label">{{ $etiqueta }}</label><input id="{{ $campo }}-{{ $etapa->id }}" type="date" name="{{ $campo }}" class="form-control" value="{{ $valorEjecucion($campo) }}" @if ($campo !== 'tercero_retorno_previsto') max="{{ today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d') }}" @endif></div>
@endforeach
</div>
<label for="observaciones-tercero-{{ $etapa->id }}" class="form-label">Observaciones / referencia de remito</label><textarea id="observaciones-tercero-{{ $etapa->id }}" name="tercero_observaciones" rows="3" maxlength="5000" class="form-control mb-3">{{ $valorEjecucion('tercero_observaciones') }}</textarea>
<p class="small text-muted">En terceros: etapa con envio registrado o en proceso, sin recepcion registrada. Registrar la recepcion no finaliza automaticamente la etapa.</p>
</div>
<p class="small text-muted">Los cambios quedan en el historial. Al volver a Interno se limpian los datos de terceros de esta etapa y se conserva su historial.</p>
<button type="submit" class="btn btn-primary">Guardar ejecucion</button> <button type="button" class="btn btn-outline-secondary" data-cerrar-ejecucion>Cancelar</button>
</form>
</dialog>
@once
<style>[data-dialog-ejecucion]::backdrop{background:#0008}body:has([data-dialog-ejecucion][open]){overflow:hidden}</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-dialog-ejecucion]').forEach(modal => {
        const modalidad = modal.querySelector('[name="modalidad_ejecucion"]');
        const campos = modal.querySelector('[data-campos-tercero]');
        const actualizar = () => {
            campos.hidden = modalidad.value !== 'tercero';
            campos.querySelectorAll('input,textarea').forEach(campo => campo.disabled = campos.hidden);
            campos.querySelector('[name="proveedor_tercero"]').required = !campos.hidden;
        };
        modalidad.addEventListener('change', actualizar);
        modal.querySelectorAll('[data-cerrar-ejecucion]').forEach(boton => boton.addEventListener('click', () => modal.close()));
        actualizar();
        if (modal.hasAttribute('data-recuperar')) modal.showModal();
    });
});
</script>
@endonce
