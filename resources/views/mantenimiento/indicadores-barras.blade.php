{{-- Barras horizontales con el valor escrito al lado. $filas: [['nombre','valor','url'?,'sinDato'?]] --}}
@php $max = max(1, collect($filas)->max('valor') ?? 0); @endphp
<div class="border rounded p-3 h-100 ind-bloque">
    <h2 class="h6 mb-1">{{ $titulo }}</h2>
    @isset($ayuda)<p class="small text-body-secondary mb-2">{{ $ayuda }}</p>@endisset
    @forelse($filas as $f)
        @php $ancho = $f['valor'] > 0 ? max(2, $f['valor'] * 100 / $max) : 0; $texto = rtrim(rtrim(number_format($f['valor'], 1, ',', '.'), '0'), ',').($unidad ?? ''); @endphp
        <div class="ind-fila" title="{{ $f['nombre'] }}: {{ $texto }}">
            <div class="d-flex justify-content-between gap-2 small">
                <span class="text-truncate">@if(!empty($f['url']))<a href="{{ $f['url'] }}">{{ $f['nombre'] }}</a>@else{{ $f['nombre'] }}@endif</span>
                <strong class="text-nowrap">{{ $texto }}</strong>
            </div>
            <div class="ind-pista"><div class="ind-barra {{ !empty($f['sinDato']) ? 'ind-sin-dato' : '' }}" style="width: {{ $ancho }}%"></div></div>
        </div>
    @empty
        <p class="text-body-secondary small mb-0">{{ $vacio ?? 'Sin datos en este período.' }}</p>
    @endforelse
    @isset($pie)<p class="small text-body-secondary mt-2 mb-0">{{ $pie }}</p>@endisset
</div>
