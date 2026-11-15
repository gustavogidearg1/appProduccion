<?php

namespace App\Services;

use App\Models\Producto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlanificacionSemanal
{
    public const MESES = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];

    // Equivale a NUM.DE.SEMANA(fecha; 2): lunes, semana 1 contiene el 1 de enero.
    public static function semana(CarbonImmutable $fecha): int
    {
        $enero=$fecha->startOfYear();
        return intdiv(($fecha->dayOfYear-1)+($enero->dayOfWeekIso-1),7)+1;
    }

    public function consultar(array $filtros, Collection $catalogo): array
    {
        $campo=$filtros['semanal_etapa']==='prepintura' ? 'fecha_fin_planificada' : 'fecha_inicio_planificada';
        $codigo=$filtros['semanal_etapa']==='prepintura' ? 'PREPINTURA' : 'CORTE';
        $productos=$catalogo->filter(function ($p) use ($filtros) {
            if (!empty($filtros['semanal_familia']) && (int)$p->familia_id!==(int)$filtros['semanal_familia']) return false;
            if (!empty($filtros['semanal_producto']) && (int)$p->id!==(int)$filtros['semanal_producto']) return false;
            $texto=mb_strtolower(trim($filtros['semanal_buscar']??''));
            return !empty($filtros['semanal_producto']) || $texto==='' || str_contains(mb_strtolower($p->nombre.' '.$p->codigo),$texto);
        })->keyBy('id');
        // Solo el avance GENERAL del plan; los avances por chasis no multiplican la carga.
        $ultimos=DB::table('avances_produccion as a')->join('etapas_produccion as e','e.id','=','a.etapa_id')
            ->where('e.codigo',$codigo)->where('e.alcance','plan')->whereNull('a.unidad_produccion_id')
            ->whereNotNull('a.plan_produccion_id')->select('a.plan_produccion_id',DB::raw('MAX(a.id) as avance_id'))->groupBy('a.plan_produccion_id');
        $consulta=DB::table('plan_productos as pp')->join('planes_produccion as p','p.id','=','pp.plan_produccion_id')
            ->leftJoinSub($ultimos,'u',fn($j)=>$j->on('u.plan_produccion_id','=','p.id'))
            ->leftJoin('avances_produccion as a','a.id','=','u.avance_id')->where('p.estado','!=','cancelado')->where('pp.cantidad','>',0);
        if (($filtros['semanal_estado']??'abierto')!=='todos') $consulta->where('p.estado',$filtros['semanal_estado']??'abierto');
        if (!empty($filtros['semanal_plan'])) $consulta->where('p.numero',$filtros['semanal_plan']);
        if (!empty($filtros['semanal_familia']) || !empty($filtros['semanal_producto']) || trim($filtros['semanal_buscar']??'')!=='') $consulta->whereIn('pp.producto_id',$productos->keys());
        $filas=$consulta->select('pp.id as linea_id','pp.producto_id','pp.cantidad','p.id as plan_id','p.numero','a.'.$campo.' as fecha')->orderBy('p.numero')->orderBy('pp.id')->get();
        return $this->agrupar($filas,$productos,(int)$filtros['semanal_anio'],(int)($filtros['semanal_mes']??0));
    }

    public function agrupar(Collection $filas, Collection $productos, int $anio, int $mes=0): array
    {
        $familias=[];$totales=[];$sinFecha=[];$sinUe=0;$sinProducto=0;$cantidad=0;
        $mesesConDatos=[];$total=0;
        foreach ($filas as $fila) {
            if (!$fila->fecha) { $sinFecha[$fila->plan_id]=true; continue; }
            $fecha=CarbonImmutable::parse(substr($fila->fecha,0,10));
            if ($fecha->year!==$anio || ($mes && $fecha->month!==$mes)) continue;
            $producto=$productos->get($fila->producto_id);
            if (!$producto) { $sinProducto++; continue; }
            $ue=$producto->getRawOriginal('ue_produccion');
            if ($ue===null || $ue==='' || !is_numeric($ue)) { $sinUe++; continue; }
            // Producto UE (decimal 2) × cantidad (decimal 2), acumulado en enteros 1/10000.
            $valor=(int)round((float)$ue*100)*(int)round((float)$fila->cantidad*100);
            $key=$fecha->format('Y-m').'-'.self::semana($fecha);
            $fid='f'.($producto->familia_id??0);$pid=(string)$fila->plan_id;
            if (!isset($familias[$fid])) $familias[$fid]=['id'=>$fid,'nombre'=>$producto->familia?->nombre??'Sin familia','celdas'=>[],'total'=>0,'planes'=>[]];
            if (!isset($familias[$fid]['planes'][$pid])) $familias[$fid]['planes'][$pid]=['id'=>$fila->plan_id,'numero'=>$fila->numero,'celdas'=>[],'total'=>0,'productos'=>[]];
            $f=&$familias[$fid];$p=&$f['planes'][$pid];
            $f['celdas'][$key]=($f['celdas'][$key]??0)+$valor;$f['total']+=$valor;
            $p['celdas'][$key]=($p['celdas'][$key]??0)+$valor;$p['total']+=$valor;
            $p['productos'][]=['nombre'=>$producto->nombre,'codigo'=>$producto->codigo,'cantidad'=>$fila->cantidad,'ue'=>$ue,'fecha'=>$fecha->format('d/m/Y'),'celdas'=>[$key=>$valor],'total'=>$valor];
            $totales[$key]=($totales[$key]??0)+$valor;$total+=$valor;$cantidad+=(float)$fila->cantidad;$mesesConDatos[$fecha->month]=true;
            unset($f,$p);
        }
        $columnas=[];$meses=[];
        // Mostrar también semanas vacías dentro de cada mes con carga, para detectar huecos.
        foreach (self::MESES as $numero=>$nombre) {
            if (!isset($mesesConDatos[$numero])) continue;
            $inicio=CarbonImmutable::create($anio,$numero,1);$fin=$inicio->endOfMonth();$keys=[];
            for ($dia=$inicio;$dia->lessThanOrEqualTo($fin);$dia=$dia->addDay()) {
                $semana=self::semana($dia);$key=$dia->format('Y-m').'-'.$semana;
                if (!isset($columnas[$key])) $columnas[$key]=['key'=>$key,'mes'=>$numero,'semana'=>$semana,'desde'=>$dia->format('d/m'),'hasta'=>$dia->format('d/m')];
                $columnas[$key]['hasta']=$dia->format('d/m');$keys[$key]=true;
            }
            $meses[$numero]=['nombre'=>$nombre,'keys'=>array_keys($keys),'total'=>array_sum(array_intersect_key($totales,$keys))];
        }
        uasort($familias,fn($a,$b)=>strnatcasecmp($a['nombre'],$b['nombre']));
        return compact('familias','columnas','meses','totales','total','sinUe','sinProducto','cantidad')+['sinFecha'=>count($sinFecha)];
    }
}
