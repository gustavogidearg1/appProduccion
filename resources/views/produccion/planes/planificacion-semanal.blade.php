<details id="planificacion-semanal" class="card shadow-sm mb-4" open>
    <summary class="card-header fw-semibold">Planificación semanal por familia · UE</summary>
    <div class="card-body">
        <p>Revisá la carga por mes y semana dentro del período seleccionado. Las UE se calculan como <strong>cantidad planificada × UE del producto</strong>.</p>
        <form method="GET" action="{{ route('planes.index') }}#planificacion-semanal" class="row g-3 align-items-end mb-3">
            @foreach($filtros as $clave=>$valor)
                @if($valor !== null)<input type="hidden" name="{{ $clave }}" value="{{ $valor }}">@endif
            @endforeach
            <div class="col-sm-6 col-xl-2"><label for="semanal-desde" class="form-label">Desde</label><input type="date" min="2000-01-01" max="2100-12-31" required id="semanal-desde" name="semanal_desde" value="{{ $semanal['semanal_desde'] }}" class="form-control"></div>
            <div class="col-sm-6 col-xl-2"><label for="semanal-hasta" class="form-label">Hasta</label><input type="date" min="{{ $semanal['semanal_desde'] }}" max="2100-12-31" required id="semanal-hasta" name="semanal_hasta" value="{{ $semanal['semanal_hasta'] }}" class="form-control"></div>
            <div class="col-sm-6 col-xl-4"><label for="semanal-etapa" class="form-label">Etapa y fecha de planificación</label><select id="semanal-etapa" name="semanal_etapa" class="form-select"><option value="corte" @selected($semanal['semanal_etapa']==='corte')>Corte · Inicio planificado</option><option value="prepintura" @selected($semanal['semanal_etapa']==='prepintura')>Prepintura · Fin planificado</option></select></div>
            <div class="col-sm-6 col-xl-2"><label for="semanal-estado" class="form-label">Estado de los planes</label><select id="semanal-estado" name="semanal_estado" class="form-select">@foreach(['abierto'=>'Abiertos','cerrado'=>'Cerrados','todos'=>'Abiertos y cerrados'] as $k=>$nombre)<option value="{{ $k }}" @selected($semanal['semanal_estado']===$k)>{{ $nombre }}</option>@endforeach</select></div>
            <div class="col-sm-6 col-xl-2"><label for="semanal-plan" class="form-label">Número de plan</label><input id="semanal-plan" name="semanal_plan" type="number" min="1" max="4294967295" value="{{ $semanal['semanal_plan']??'' }}" class="form-control" placeholder="Todos"></div>
            <div class="col-md-4"><label for="semanal-familia" class="form-label">Familia</label><select name="semanal_familia" id="semanal-familia" class="form-select"><option value="">Todas</option>@foreach($familias as $familia)<option value="{{ $familia->id }}" @selected((int)($semanal['semanal_familia']??0)===(int)$familia->id)>{{ $familia->nombre }}</option>@endforeach</select></div>
            <div class="col-md-5"><label for="semanal-buscar" class="form-label">Producto</label><input type="hidden" id="semanal-producto" name="semanal_producto" value="{{ $semanal['semanal_producto']??'' }}"><div class="input-group" id="producto-filtro-semanal"><input id="semanal-buscar" name="semanal_buscar" type="search" maxlength="255" class="form-control" placeholder="Nombre o código" value="{{ $productosFiltro->firstWhere('id',$semanal['semanal_producto']??null)?->nombre ?? ($semanal['semanal_buscar']??'') }}"><button type="button" class="btn btn-outline-primary" onclick="window.buscadorProductos.abrir(this.parentElement)" aria-label="Buscar producto para planificación semanal"><i class="bi bi-search" aria-hidden="true"></i></button></div></div>
            <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary">Ver matriz</button><a class="btn btn-outline-secondary" href="{{ route('planes.index',$filtros) }}#planificacion-semanal">Limpiar matriz</a></div>
        </form>
        <p class="small text-muted">Por defecto se muestran el mes actual y los dos siguientes. Podés modificar Desde y Hasta. Esta matriz tiene filtros propios y considera todos los planes coincidentes, no solo los 20 de la página. Excluye planes anulados. La etapa determina qué fecha se usa, no la etapa actual del plan. Las semanas empiezan el lunes; la semana 1 contiene el 1 de enero, como NUM.DE.SEMANA(fecha; 2) de Excel.</p>
        @if($matrizSemanal['sinFecha'])<p class="alert alert-warning py-2"><strong>{{ $matrizSemanal['sinFecha'] }}</strong> planes de la selección no tienen la fecha planificada requerida y no pueden ubicarse en el período. Revisalos en Avance general del plan. Este aviso no se limita al período elegido porque esos planes no tienen fecha asignable.</p>@endif
        @if($matrizSemanal['sinUe'] || $matrizSemanal['sinProducto'])<p class="alert alert-warning py-2">Carga incompleta: {{ $matrizSemanal['sinUe'] }} líneas sin UE definida y {{ $matrizSemanal['sinProducto'] }} sin producto disponible. Sus UE no se incluyen en los totales.</p>@endif
        @if(count($matrizSemanal['familias']))
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3"><strong class="me-auto">Total UE conocidas: {{ number_format($matrizSemanal['total']/10000,2,',','.') }} · Unidades: {{ number_format($matrizSemanal['cantidad'],2,',','.') }}</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-matriz-nivel="0">Solo familias</button><button type="button" class="btn btn-sm btn-outline-secondary" data-matriz-nivel="1">Ver planes</button><button type="button" class="btn btn-sm btn-outline-secondary" data-matriz-nivel="2">Ver productos</button></div>
            <div class="table-responsive matriz-semanal" style="max-height:650px;overflow:auto" tabindex="0" role="region" aria-label="Matriz semanal de UE por familia, plan y producto">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <caption>UE del catálogo de productos de la app (dos decimales por producto). El Excel de referencia conserva más precisión y puede dar totales diferentes. Se incluyen también los meses y semanas sin carga dentro del período.</caption>
                    <thead class="table-primary">
                        <tr><th rowspan="2" class="matriz-etiqueta">Familia / Plan / Producto</th>@foreach($matrizSemanal['meses'] as $mesDatos)<th colspan="{{ count($mesDatos['keys'])+1 }}" class="text-center">{{ $mesDatos['anio'] }} · {{ $mesDatos['nombre'] }}</th>@endforeach<th rowspan="2" class="text-end text-nowrap">Total general</th></tr>
                        <tr>@foreach($matrizSemanal['meses'] as $mesDatos)@foreach($mesDatos['keys'] as $key)@php($col=$matrizSemanal['columnas'][$key])<th class="text-end text-nowrap" title="{{ $col['desde'] }} al {{ $col['hasta'] }}">Semana {{ $col['semana'] }}<small class="d-block fw-normal">{{ $col['desde'] }}–{{ $col['hasta'] }}</small></th>@endforeach<th class="text-end text-nowrap matriz-subtotal">Total mes</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @foreach($matrizSemanal['familias'] as $fid=>$familiaDatos)
                            @include('produccion.planes.planificacion-semanal-fila',['nodo'=>$familiaDatos,'nivel'=>0,'fid'=>$fid,'pid'=>''])
                            @foreach($familiaDatos['planes'] as $planDatos)
                                @include('produccion.planes.planificacion-semanal-fila',['nodo'=>$planDatos,'nivel'=>1,'fid'=>$fid,'pid'=>$planDatos['id']])
                                @foreach($planDatos['productos'] as $productoDatos)
                                    @include('produccion.planes.planificacion-semanal-fila',['nodo'=>$productoDatos,'nivel'=>2,'fid'=>$fid,'pid'=>$planDatos['id']])
                                @endforeach
                            @endforeach
                        @endforeach
                    </tbody>
                    <tfoot class="table-primary fw-bold"><tr><th class="matriz-etiqueta">Total general</th>@foreach($matrizSemanal['meses'] as $mesDatos)@foreach($mesDatos['keys'] as $key)<td class="text-end">{{ number_format(($matrizSemanal['totales'][$key]??0)/10000,2,',','.') }}</td>@endforeach<td class="text-end matriz-subtotal">{{ number_format($mesDatos['total']/10000,2,',','.') }}</td>@endforeach<td class="text-end matriz-subtotal">{{ number_format($matrizSemanal['total']/10000,2,',','.') }}</td></tr></tfoot>
                </table>
            </div>
            <p class="small text-muted mt-2 mb-0">Una semana que cruza de mes se divide según el mes de cada fecha. Los subtotales mensuales y el total general suman únicamente los valores de sus columnas. Esta vista muestra carga prevista, no capacidad disponible ni duración de las etapas.</p>
        @else
            <div class="alert alert-info mb-0">No hay carga con fecha y UE definidas para estos filtros. Probá otro período o estado y revisá las fechas de {{ $semanal['semanal_etapa']==='corte' ? 'Inicio planificado de Corte' : 'Fin planificado de Prepintura' }}.</div>
        @endif
    </div>
</details>
<style>
#planificacion-semanal .matriz-etiqueta{position:sticky;left:0;min-width:300px;max-width:440px;background:#fff;z-index:1;}
#planificacion-semanal .table-primary>.matriz-etiqueta{background:#cfe2ff;}
#planificacion-semanal .matriz-subtotal{background:#e9f0f8!important;border-left:2px solid #8aafcf;}
#planificacion-semanal th,#planificacion-semanal td{padding:.5rem;}
#planificacion-semanal [hidden]{display:none!important;}
</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const root=document.getElementById('planificacion-semanal');
    const desde=document.getElementById('semanal-desde'),hasta=document.getElementById('semanal-hasta');
    desde.addEventListener('change',()=>{hasta.min=desde.value||'2000-01-01';});
    const rows=[...root.querySelectorAll('tbody tr[data-nivel]')];
    const familiasCerradas=new Set(),planesCerrados=new Set(rows.filter(r=>r.dataset.nivel==='1').map(r=>r.dataset.familia+':'+r.dataset.plan));
    const actualizar=()=>rows.forEach(r=>{const n=Number(r.dataset.nivel),f=r.dataset.familia,p=f+':'+r.dataset.plan;r.hidden=n>0&&familiasCerradas.has(f)||n===2&&planesCerrados.has(p);const b=r.querySelector('[data-matriz-toggle]');if(b){const cerrado=n===0?familiasCerradas.has(f):planesCerrados.has(p);b.textContent=cerrado?'+':'−';b.setAttribute('aria-expanded',String(!cerrado));}});
    root.querySelectorAll('[data-matriz-toggle]').forEach(b=>b.addEventListener('click',()=>{const r=b.closest('tr'),f=r.dataset.familia,k=b.dataset.matrizToggle==='familia'?f:f+':'+r.dataset.plan,set=b.dataset.matrizToggle==='familia'?familiasCerradas:planesCerrados;set.has(k)?set.delete(k):set.add(k);actualizar();}));
    root.querySelectorAll('[data-matriz-nivel]').forEach(b=>b.addEventListener('click',()=>{familiasCerradas.clear();planesCerrados.clear();rows.forEach(r=>{if(b.dataset.matrizNivel==='0')familiasCerradas.add(r.dataset.familia);if(b.dataset.matrizNivel!=='2')planesCerrados.add(r.dataset.familia+':'+r.dataset.plan);});actualizar();}));
    actualizar();
    const buscador=document.getElementById('producto-filtro-semanal'),texto=document.getElementById('semanal-buscar'),id=document.getElementById('semanal-producto');
    texto.addEventListener('input',()=>{id.value='';});buscador.addEventListener('producto-seleccionado',({detail})=>{id.value=detail.id;texto.value=detail.nombre;});
});
</script>
