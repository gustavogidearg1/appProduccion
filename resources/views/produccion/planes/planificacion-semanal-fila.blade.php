<tr data-nivel="{{ $nivel }}" data-familia="{{ $fid }}" data-plan="{{ $pid ?? '' }}" @if($nivel===2) hidden @endif class="{{ $nivel===0 ? 'table-primary fw-bold' : ($nivel===1 ? 'table-light fw-semibold' : '') }}">
    <th scope="row" class="matriz-etiqueta" style="padding-left:{{ 12+$nivel*20 }}px">
        @if($nivel<2)
            <button type="button" class="btn btn-sm btn-link p-0 me-1 text-decoration-none" data-matriz-toggle="{{ $nivel===0 ? 'familia' : 'plan' }}" aria-expanded="{{ $nivel===0 ? 'true' : 'false' }}" aria-label="Desplegar o contraer {{ $nivel===0 ? 'familia '.$nodo['nombre'] : 'plan '.$nodo['numero'] }}">{{ $nivel===0 ? '−' : '+' }}</button>
        @endif
        @if($nivel===0){{ $nodo['nombre'] }}
        @elseif($nivel===1)<a href="{{ route('planes.show',$nodo['id']) }}">Plan #{{ $nodo['numero'] }}</a>
        @else {{ $nodo['codigo'] }} · {{ $nodo['nombre'] }}<small class="d-block fw-normal text-muted">{{ number_format((float)$nodo['cantidad'],2,',','.') }} unidades × {{ number_format((float)$nodo['ue'],2,',','.') }} UE · {{ $nodo['fecha'] }}</small>
        @endif
    </th>
    @foreach($matrizSemanal['meses'] as $mesDatos)
        @foreach($mesDatos['keys'] as $key)
            <td class="text-end text-nowrap">{{ array_key_exists($key,$nodo['celdas']) ? number_format($nodo['celdas'][$key]/10000,2,',','.') : '—' }}</td>
        @endforeach
        <td class="text-end text-nowrap matriz-subtotal">{{ number_format(array_sum(array_intersect_key($nodo['celdas'],array_flip($mesDatos['keys'])))/10000,2,',','.') }}</td>
    @endforeach
    <td class="text-end text-nowrap fw-bold matriz-subtotal">{{ number_format($nodo['total']/10000,2,',','.') }}</td>
</tr>
