<?php
namespace App\Services;

use App\Models\{AvanceProduccion, EtapaProduccion, PlanProduccion, UnidadProduccion};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FechasRealesUnidad
{
    private static function version($unidad, $avances, $plan): string
    {
        return hash('sha256', json_encode([$unidad->getRawOriginal(), $avances->sortBy('id')->map(fn($a)=>$a->getRawOriginal())->values()->all(),
            $plan->estado, $plan->avances->sortBy('id')->map(fn($a)=>$a->getRawOriginal())->values()->all()]));
    }

    public static function pantalla(UnidadProduccion $unidad): array
    {
        $unidad->loadMissing(['planProducto.plan.avances.etapa']);
        $plan=$unidad->planProducto->plan;
        $registrados=$unidad->avances()->with('etapa')->get();
        $efectivos=AvancesUnidad::efectivos($unidad,$registrados)->keyBy('etapa_id');
        return [
            'etapasFechas'=>EtapaProduccion::where('activo',true)->where('alcance','unidad')->where('codigo','!=','ENTREGADO')->orderBy('orden')->get(),
            'avancesFechas'=>$efectivos,
            'versionFechas'=>self::version($unidad,$registrados,$plan),
            'bloqueoFechas'=>$plan->estado==='cancelado' || in_array($unidad->estado,['entregada','cancelada'],true)
                || DB::table('entregas_unidad')->where('unidad_produccion_id',$unidad->id)->exists()
                || $efectivos->contains(fn($a)=>$a->etapa?->codigo==='ENTREGADO' && $a->estado==='completada'),
        ];
    }

    public static function guardar(UnidadProduccion $unidad, array $datos): int
    {
        return DB::transaction(function () use ($unidad,$datos) {
            $plan=PlanProduccion::whereKey($unidad->planProducto->plan_produccion_id)->lockForUpdate()->firstOrFail();
            $u=UnidadProduccion::whereKey($unidad->id)->lockForUpdate()->firstOrFail();
            $error=fn($texto)=>throw ValidationException::withMessages(['fechas_reales'=>$texto]);
            if ($plan->estado==='cancelado' || in_array($u->estado,['entregada','cancelada'],true)
                || DB::table('entregas_unidad')->where('unidad_produccion_id',$u->id)->exists()) $error('El plan o la unidad estan anulados o tienen una entrega registrada. No se pueden modificar sus avances aqui.');
            $plan->setRelation('avances',$plan->avances()->with('etapa')->lockForUpdate()->get());
            $u->planProducto->setRelation('plan',$plan);
            $registrados=$u->avances()->with('etapa')->lockForUpdate()->get();
            if ($registrados->contains(fn($a)=>$a->etapa?->codigo==='ENTREGADO' && $a->estado==='completada')) $error('La unidad ya fue entregada. Revisa su entrega antes de modificar avances.');
            if (!hash_equals(self::version($u,$registrados,$plan),$datos['version_fechas'])) $error('Los avances o la unidad cambiaron mientras cargabas las fechas. No se guardo ningun cambio; revisa los datos antes de recargar.');
            $etapas=EtapaProduccion::where('activo',true)->where('alcance','unidad')->orderBy('orden')->get()->keyBy('id');
            $finales=AvancesUnidad::efectivos($u,$registrados)->map(fn($a)=>clone $a)->keyBy('etapa_id');
            $cambios=[];
            foreach ($datos['fechas'] as $id=>$fila) {
                if (!preg_match('/^[1-9][0-9]*$/',(string)$id)) $error('La lista de etapas no es valida.');
                $etapa=$etapas->get((int)$id);
                if (!$etapa || $etapa->codigo==='ENTREGADO') $error('Solo se pueden cargar etapas individuales activas. La entrega se registra desde Control de entrega y fotos.');
                $actual=$finales->get($id);
                if ($actual?->heredado_plan) $error('Armado proviene de Linea de montaje. Sus fechas se modifican desde el avance general del plan.');
                if ($registrados->where('etapa_id',(int)$id)->count()>1) $error($etapa->nombre.': hay avances duplicados. Revisalos antes de guardar.');
                $inicio=$fila['fecha_inicio'];$fin=$fila['fecha_fin'];
                $antesInicio=$actual?->fecha_inicio?->format('Y-m-d');$antesFin=$actual?->fecha_fin?->format('Y-m-d');
                if ($antesInicio===$inicio && $antesFin===$fin) continue;
                if ($fin && !$inicio) $error($etapa->nombre.': indica tambien el inicio real o usa Mismo dia.');
                if ($inicio && $fin && $fin<$inicio) $error($etapa->nombre.': el fin no puede ser anterior al inicio.');
                $estado=$fin ? 'completada' : ($inicio ? 'en_proceso' : 'pendiente');
                if (($antesInicio && $antesInicio!==$inicio || $antesFin && $antesFin!==$fin) && empty(trim($datos['motivo_fechas']??''))) $error('Indica un motivo comun si cambias o borras una fecha real ya registrada.');
                $nuevo=$actual ? clone $actual : new AvanceProduccion(['unidad_produccion_id'=>$u->id,'etapa_id'=>$etapa->id]);
                $nuevo->fill(['estado'=>$estado,'fecha_inicio'=>$inicio,'fecha_fin'=>$fin]);$nuevo->setRelation('etapa',$etapa);
                $finales->put($id,$nuevo);$cambios[$id]=$nuevo;
            }
            if (!$cambios) return 0;
            // Comparar el resultado final completo: permite cargar varias etapas en un solo envio.
            foreach ($etapas as $etapa) {
                $avance=$finales->get($etapa->id);
                if (!$avance?->fecha_inicio) continue;
                foreach ($etapas->where('orden','<',$etapa->orden) as $previa) {
                    if (!isset($cambios[$etapa->id]) && !isset($cambios[$previa->id])) continue;
                    $anterior=$finales->get($previa->id);
                    if ($anterior?->estado!=='completada') $error('Completa '.$previa->nombre.' antes de '.$etapa->nombre.'. Puedes cargar ambas en este mismo formulario.');
                    if ($anterior->fecha_fin && $avance->fecha_inicio->format('Y-m-d')<$anterior->fecha_fin->format('Y-m-d')) $error($etapa->nombre.': su inicio no puede ser anterior al fin de '.$previa->nombre.'.');
                }
                if (isset($cambios[$etapa->id]) && $etapa->codigo==='OK_CALIDAD' && $avance->estado==='completada'
                    && CalidadDocumental::pendientes($u)->isNotEmpty()) $error('Hay controles de calidad obligatorios pendientes. Completa el autocontrol antes de finalizar OK Calidad.');
            }
            $estadoAnterior=$u->estado;
            $ok=$finales->contains(fn($a)=>$a->etapa?->codigo==='OK_CALIDAD' && $a->estado==='completada');
            $enProduccion=$finales->contains(fn($a)=>in_array($a->estado,['en_proceso','completada'],true));
            $estadoNuevo=$ok ? 'terminada' : ($enProduccion ? 'en_produccion' : 'planificada');
            $usuario=auth()->id();$local=$usuario && DB::table('users')->where('id',$usuario)->exists() ? $usuario : null;
            foreach ($cambios as $id=>$propuesto) {
                $avance=$registrados->firstWhere('etapa_id',(int)$id);
                $antes=['estado_unidad'=>$estadoAnterior,'etapa'=>$avance?->getAttributes(),'posteriores'=>[]];
                $avance ??= new AvanceProduccion(['unidad_produccion_id'=>$u->id,'etapa_id'=>(int)$id]);
                $avance->fill(['estado'=>$propuesto->estado,'fecha_inicio'=>$propuesto->fecha_inicio,'fecha_fin'=>$propuesto->fecha_fin,
                    'iniciado_por'=>$propuesto->fecha_inicio ? ($avance->iniciado_por ?? $local) : null,
                    'finalizado_por'=>$propuesto->fecha_fin ? ($avance->finalizado_por ?? $local) : null])->save();
                DB::table('avances_correcciones')->insert(['unidad_produccion_id'=>$u->id,'etapa_id'=>(int)$id,
                    'motivo'=>trim($datos['motivo_fechas']??'') ?: 'Carga de fechas reales',
                    'responsable'=>auth()->user()?->name ?? 'Usuario autenticado','usuario_id'=>$usuario,
                    'anterior'=>json_encode($antes),'nuevo'=>json_encode(['estado_unidad'=>$estadoNuevo,'etapa'=>$avance->getAttributes(),'posteriores'=>[]]),'created_at'=>now(),'updated_at'=>now()]);
            }
            if ($u->estado!==$estadoNuevo) $u->update(['estado'=>$estadoNuevo]);
            return count($cambios);
        });
    }
}
