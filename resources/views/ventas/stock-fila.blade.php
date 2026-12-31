{{-- Un renglón del stock: familia (nivel 0), producto (1) o plan (2). Usa $celda, $mesTotal, $meses y las columnas fijas de ventas.stock. --}}
@php
    $clases = [0 => 'table-light fw-semibold', 1 => '', 2 => 'small'][$nivel];
    $sangria = [0 => .5, 1 => 1.6, 2 => 3.2][$nivel];
    $chasisEn = $nivel === 0 ? fn ($n) => array_replace($n, ['chasis' => []]) : fn ($n) => $n;
    $datos = $chasisEn($nodo);
@endphp
<tr class="{{ $clases }}" data-nivel="{{ $nivel }}" data-familia="{{ $fid }}" data-producto="{{ $pid }}">
    <td class="stock-etiqueta" style="padding-left:{{ $sangria }}rem">
        @if ($nivel < 2)<button type="button" class="stock-toggle" data-stock-toggle aria-label="Abrir o cerrar">−</button>@endif
        @if ($nivel === 2)
            @if ($nodo['url'])<a href="{{ $nodo['url'] }}">Plan #{{ $nodo['numero'] }}</a>@else Plan #{{ $nodo['numero'] }} @endif
        @else
            {{ $nodo['nombre'] }}
        @endif
    </td>
    {!! $celda($datos, 'ya') !!}
    @if ($hayAntes){!! $celda($datos, 'antes') !!}@endif
    @foreach ($meses as $mes)
        @foreach ($mes['keys'] as $key){!! $celda($datos, $key, 'col-semana'.($porSemana ? '' : ' d-none')) !!}@endforeach
        <td class="text-end stock-subtotal">{{ $mesTotal($nodo, $mes) ?: '—' }}</td>
    @endforeach
    @if ($hayDespues){!! $celda($datos, 'despues') !!}@endif
    @if ($haySin){!! $celda($datos, 'sin') !!}@endif
    <td class="text-end fw-semibold">{{ $nodo['total'] }}</td>
</tr>
