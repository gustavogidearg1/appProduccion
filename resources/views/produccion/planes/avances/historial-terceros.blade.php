<details class="card mt-4">
<summary class="card-header">Historial de ejecucion interna / terceros</summary>
<div class="card-body">
@forelse ($historialTerceros as $registro)
@php
$antesTercero=json_decode($registro->anterior,true);
$despuesTercero=json_decode($registro->nuevo,true);
$nombreEtapaTercero=$etapas->firstWhere('id',$registro->etapa_id)?->nombre ?? 'Etapa #'.$registro->etapa_id;
@endphp
<details class="border rounded p-2 mb-2"><summary>{{ $registro->created_at }} · {{ $nombreEtapaTercero }} · {{ $registro->responsable }}</summary>
<div class="table-responsive mt-2"><table class="table table-sm"><thead><tr><th>Dato</th><th>Antes</th><th>Despues</th></tr></thead><tbody>
@foreach (['modalidad_ejecucion'=>'Modalidad','proveedor_tercero'=>'Proveedor','tercero_envio'=>'Envio real','tercero_retorno_previsto'=>'Retorno previsto','tercero_recepcion'=>'Recepcion real','tercero_observaciones'=>'Observaciones'] as $campo=>$nombre)
<tr><td>{{ $nombre }}</td><td style="white-space:pre-wrap">{{ $antesTercero[$campo] ?? '-' }}</td><td style="white-space:pre-wrap">{{ $despuesTercero[$campo] ?? '-' }}</td></tr>
@endforeach
</tbody></table></div></details>
@empty<p class="text-muted mb-0">Sin cambios de ejecucion registrados.</p>@endforelse
{{ $historialTerceros->appends(request()->except('pagina_terceros'))->links('pagination::bootstrap-5') }}
</div></details>
