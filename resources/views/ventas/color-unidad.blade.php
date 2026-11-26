<div class="mt-2 mb-2">
    <div class="small"><strong>Color actual:</strong> {{ $unidadColor->color ?: 'Sin definir' }}</div>
    @if ($unidadColor->color_venta_editable)
        <label class="form-label mt-2" for="color-venta-{{ $unidadColor->id }}">Color vendido (opcional)</label>
        <select id="color-venta-{{ $unidadColor->id }}" name="{{ $nombreColor }}" class="form-select" @if (!empty($formColor)) form="{{ $formColor }}" @endif>
            <option value="">Conservar el color actual</option>
            @foreach ($colores as $color)
                <option value="{{ $color->nombre }}" @selected($colorElegido === $color->nombre)>{{ $color->nombre }}{{ $color->descripcion ? ' - '.$color->descripcion : '' }}</option>
            @endforeach
        </select>
        <input type="hidden" name="{{ $nombreOriginal }}" value="{{ $colorOriginal }}" @if (!empty($formColor)) form="{{ $formColor }}" @endif>
        <div class="small text-muted">Se actualiza el color de este chasis al guardar. Disponible hasta antes de iniciar Prepintura o Pintura.</div>
    @else
        <div class="small text-muted">Color bloqueado para ventas: Prepintura, Pintura o etapa posterior iniciada, o unidad no modificable.</div>
    @endif
</div>
