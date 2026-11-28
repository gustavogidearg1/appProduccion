<?php

namespace App\Http\Controllers;

use App\Models\AvanceProduccion;
use App\Models\EtapaProduccion;
use App\Models\PlanProduccion;
use App\Models\PlanProducto;
use App\Models\UnidadProduccion;
use App\Models\UnidadControlCalidad;

use Illuminate\Http\Request;

class AvanceProduccionController extends Controller
{
    public function unidad(
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad
    ) {
        $this->validarRelaciones($plan, $planProducto, $unidad);

        $etapas = EtapaProduccion::query()
            ->where('alcance', 'unidad')
            ->where('activo', true)
            ->orderBy('orden')
            ->get();

        $avances = $unidad
            ->avances()
            ->with('etapa')
            ->get()
            ->keyBy('etapa_id');

        $avances = \App\Services\AvancesUnidad::efectivos($unidad, $avances)->keyBy('etapa_id');

        $correcciones = \Illuminate\Support\Facades\DB::table('avances_correcciones')
            ->join('etapas_produccion','etapas_produccion.id','=','avances_correcciones.etapa_id')
            ->where('unidad_produccion_id',$unidad->id)->select('avances_correcciones.*','etapas_produccion.nombre as etapa_nombre')->orderByDesc('avances_correcciones.id')->paginate(20);

        $fechasUnidad = \App\Services\FechasRealesUnidad::pantalla($unidad);

        return view(
            'produccion.planes.avances.unidad',
            compact(
                'plan',
                'planProducto',
                'unidad',
                'etapas',
                'avances',
                'correcciones',
                'fechasUnidad'
            )
        );
    }

    public function iniciar(
        Request $request,
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad,
        EtapaProduccion $etapa
    ) {
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

        $this->validarRelaciones($plan, $planProducto, $unidad);
        if ($etapa->codigo === 'ENTREGADO') return redirect()->route('entregas.index',$unidad);
        if ($etapa->codigo === 'ARMADO' && \App\Services\AvancesUnidad::efectivos($unidad)->firstWhere('etapa_id',$etapa->id)?->heredado_plan) return redirect()->route('planes.avances',$plan)->with('error','Armado se registra desde Línea de montaje del plan.');


        if ($etapa->alcance !== 'unidad' || !$etapa->activo) {
            abort(404);
        }

        $etapasAnteriores = EtapaProduccion::query()
            ->where('alcance', 'unidad')
            ->where('activo', true)
            ->where('orden', '<', $etapa->orden)
            ->orderBy('orden')
            ->get();

        foreach ($etapasAnteriores as $etapaAnterior) {
            $avanceAnterior = \App\Services\AvancesUnidad::efectivos($unidad)->firstWhere('etapa_id', $etapaAnterior->id);

            if (!$avanceAnterior || $avanceAnterior->estado !== 'completada') {
                return back()->with(
                    'error',
                    'Debe completar las etapas anteriores antes de iniciar esta etapa.'
                );
            }
        }

        $avance = AvanceProduccion::firstOrCreate(
            [
                'etapa_id' => $etapa->id,
                'unidad_produccion_id' => $unidad->id,
            ],
            [
                'estado' => 'en_proceso',
                'fecha_inicio' => now(),
                'iniciado_por' => auth()->id(),
            ]
        );

        if ($avance->estado === 'pendiente') {
            $avance->update([
                'estado' => 'en_proceso',
                'fecha_inicio' => now(),
                'iniciado_por' => auth()->id(),
            ]);


        }

        return back()->with(
            'success',
            'Etapa iniciada correctamente.'
        );
    }

    public function finalizar(
        Request $request,
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad,
        EtapaProduccion $etapa
    ) {
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

        $this->validarRelaciones($plan, $planProducto, $unidad);
        if ($etapa->codigo === 'ENTREGADO') return redirect()->route('entregas.index',$unidad);
        if ($etapa->codigo === 'ARMADO' && \App\Services\AvancesUnidad::efectivos($unidad)->firstWhere('etapa_id',$etapa->id)?->heredado_plan) return redirect()->route('planes.avances',$plan)->with('error','Armado se registra desde Línea de montaje del plan.');


        if ($etapa->alcance !== 'unidad' || !$etapa->activo) {
            abort(404);
        }

        $avance = $unidad
            ->avances()
            ->where('etapa_id', $etapa->id)
            ->first();

        if (!$avance) {
            return back()->with(
                'error',
                'La etapa todavía no fue iniciada.'
            );
        }

        if ($etapa->codigo === 'OK_CALIDAD') {
            $controlesPendientes = \App\Services\CalidadDocumental::pendientes($unidad)->count();

            if ($controlesPendientes > 0) {
                return back()->with(
                    'error',
                    'No se puede finalizar OK Calidad. Hay controles obligatorios pendientes u observados.'
                );
            }
        }

        $avance->update([
            'estado' => 'completada',
            'fecha_fin' => now(),
            'finalizado_por' => auth()->id(),
            'observaciones' => $request->input('observaciones'),
        ]);

        if ($etapa->codigo === 'OK_CALIDAD') $unidad->update(['estado'=>'terminada']);


        return back()->with(
            'success',
            'Etapa finalizada correctamente.'
        );
    }

    private function validarRelaciones(
        PlanProduccion $plan,
        PlanProducto $planProducto,
        UnidadProduccion $unidad
    ): void {
        if (
            $planProducto->plan_produccion_id !== $plan->id ||
            $unidad->plan_producto_id !== $planProducto->id
        ) {
            abort(404);
        }
    }

    public function plan(PlanProduccion $plan)
    {
        $etapas = EtapaProduccion::query()
            ->where('alcance', 'plan')
            ->where('activo', true)
            ->orderBy('orden')
            ->get();

        $etapas = \App\Services\SectoresProduccion::ordenar($etapas);

        $avances = $plan
            ->avances()
            ->with('etapa')
            ->get()
            ->keyBy('etapa_id');

        $versionReales = hash('sha256', json_encode($avances->sortBy('id')->map(fn($a)=>$a->getRawOriginal())->values()->all()));
        $correccionesPlan = \Illuminate\Support\Facades\DB::table('avances_plan_correcciones')->where('plan_produccion_id',$plan->id)->join('etapas_produccion','etapas_produccion.id','=','avances_plan_correcciones.etapa_id')->select('avances_plan_correcciones.*','etapas_produccion.nombre as etapa_nombre')->orderByDesc('avances_plan_correcciones.id')->paginate(20);

        $historialTerceros = \Illuminate\Support\Facades\DB::table('avances_plan_terceros_historial')->where('plan_produccion_id', $plan->id)->orderByDesc('id')->paginate(10, ['*'], 'pagina_terceros');

        return view(
            'produccion.planes.avances.plan',
            compact('plan', 'etapas', 'avances', 'versionReales', 'correccionesPlan', 'historialTerceros')
        );
    }

    public function corregirFechasPlan(Request $request, PlanProduccion $plan, EtapaProduccion $etapa) {
        abort_unless(auth()->user()?->administraAvancesGlobales(), 403, 'No tenés permiso para modificar este avance global.');
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

        abort_unless($etapa->alcance==='plan' && $etapa->activo,404);
        $d=$request->validate(['fecha_inicio'=>['nullable','date'],'fecha_fin'=>['nullable','date'],
            'motivo'=>['nullable','string','max:5000'],'version'=>['required','string','size:64'],
            'reiniciar_posteriores'=>['nullable','boolean']]);
        $inicio=!empty($d['fecha_inicio']) ? \Carbon\Carbon::parse($d['fecha_inicio'], \App\Services\EstimadorEntrega::ZONA)->startOfDay() : null;
        $fin=!empty($d['fecha_fin']) ? \Carbon\Carbon::parse($d['fecha_fin'], \App\Services\EstimadorEntrega::ZONA)->startOfDay() : null;
        $error=function($mensaje){throw \Illuminate\Validation\ValidationException::withMessages(['fechas_reales'=>$mensaje]);};
        if($fin && !$inicio)$error('Para indicar un fin real también debe existir el inicio real.');
        if($fin && $fin->lt($inicio))$error('El fin real no puede ser anterior al inicio real.');
        if(($inicio && $inicio->toDateString() > today(\App\Services\EstimadorEntrega::ZONA)->toDateString()) || ($fin && $fin->toDateString() > today(\App\Services\EstimadorEntrega::ZONA)->toDateString()))$error('Las fechas reales no pueden estar en el futuro.');
        $estado=$fin ? 'completada' : ($inicio ? 'en_proceso' : 'pendiente');
        \Illuminate\Support\Facades\DB::transaction(function()use($plan,$etapa,$d,$inicio,$fin,$estado,$error){
            $plan=PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $avances=$plan->avances()->with('etapa')->lockForUpdate()->get();
            $version=hash('sha256',json_encode($avances->sortBy('id')->map(fn($a)=>$a->getRawOriginal())->values()->all()));
            if(!hash_equals($version,$d['version']))$error('El plan cambió mientras editabas. Actualizá la página antes de corregir.');
            $posteriores=$avances->filter(fn($a)=>in_array($a->etapa?->codigo,\App\Services\SectoresProduccion::posteriores($etapa->codigo),true) && ($a->estado!=='pendiente' || $a->fecha_inicio || $a->fecha_fin));
            if($estado!=='completada' && $posteriores->isNotEmpty() && empty($d['reiniciar_posteriores']))$error('Confirmá el reinicio de las etapas generales posteriores para quitar estas fechas.');
            if($inicio){
                $previas=EtapaProduccion::where('alcance','plan')->where('activo',true)->whereIn('codigo',\App\Services\SectoresProduccion::previas($etapa->codigo))->get();
                foreach($previas as $previa){$a=$avances->firstWhere('etapa_id',$previa->id);
                    if(!$a || $a->estado!=='completada')$error('Primero debe completarse '.$previa->nombre.'.');
                    if($a->fecha_fin && $inicio->toDateString() < $a->fecha_fin->toDateString())$error('El inicio debe ser posterior o igual al fin de '.$previa->nombre.'.');
                }
            }
            if($fin)foreach($posteriores as $a)if($a->fecha_inicio && $fin->toDateString() > $a->fecha_inicio->toDateString())$error('El fin supera el inicio de una etapa posterior. Corregí primero esa etapa.');
            $avance=$avances->firstWhere('etapa_id',$etapa->id);
            $inicioAnterior=$avance?->fecha_inicio?->format('Y-m-d');
            $finAnterior=$avance?->fecha_fin?->format('Y-m-d');
            $corrige=($inicioAnterior && $inicioAnterior!==$inicio?->toDateString())
                || ($finAnterior && $finAnterior!==$fin?->toDateString());
            $motivo=trim($d['motivo']??'');
            if($corrige && $motivo==='')$error('Indicá un motivo si cambiás o quitás una fecha real ya registrada.');
            if($inicioAnterior===$inicio?->toDateString() && $finAnterior===$fin?->toDateString())return;
            $antes=['etapa'=>$avance?->getAttributes(),'posteriores'=>[]];
            if($estado!=='completada')foreach($posteriores as $a){$antes['posteriores'][]=$a->getAttributes();$a->update(['estado'=>'pendiente','fecha_inicio'=>null,'fecha_fin'=>null,'iniciado_por'=>null,'finalizado_por'=>null]);}
            $usuario=auth()->id();$local=$usuario && \Illuminate\Support\Facades\DB::table('users')->where('id',$usuario)->exists() ? $usuario : null;
            $avance ??= new AvanceProduccion(['plan_produccion_id'=>$plan->id,'etapa_id'=>$etapa->id]);
            $avance->fill(['estado'=>$estado,'fecha_inicio'=>$inicio,'fecha_fin'=>$fin,
                'iniciado_por'=>$inicio ? ($avance->iniciado_por ?? $local) : null,
                'finalizado_por'=>$fin ? ($avance->finalizado_por ?? $local) : null]);$avance->save();
            $nuevo=['etapa'=>$avance->getAttributes(),'posteriores'=>$plan->avances()->whereIn('id',$posteriores->pluck('id'))->get()->map(fn($a)=>$a->getAttributes())->all()];
            \Illuminate\Support\Facades\DB::table('avances_plan_correcciones')->insert(['plan_produccion_id'=>$plan->id,'etapa_id'=>$etapa->id,'motivo'=>$motivo!=='' ? $motivo : 'Carga manual de fechas reales',
                'responsable'=>auth()->user()?->name ?? 'Usuario autenticado','usuario_id'=>$usuario,'anterior'=>json_encode($antes),'nuevo'=>json_encode($nuevo),'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Fechas reales guardadas.');
    }

    public function guardarEjecucion(Request $request, PlanProduccion $plan, EtapaProduccion $etapa)
    {
        abort_unless($request->user()?->administraAvancesGlobales(), 403);
        abort_if($plan->estado === 'cancelado', 422, 'El plan esta anulado.');
        abort_unless($etapa->activo && $etapa->alcance === 'plan' && in_array($etapa->codigo, \App\Services\SectoresProduccion::CODIGOS, true), 404);
        $d = $request->validate([
            'modalidad_ejecucion' => ['required', 'in:interno,tercero'],
            'proveedor_tercero' => ['exclude_unless:modalidad_ejecucion,tercero', 'required', 'string', 'max:200'],
            'tercero_envio' => ['exclude_unless:modalidad_ejecucion,tercero', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d')],
            'tercero_retorno_previsto' => ['exclude_unless:modalidad_ejecucion,tercero', 'nullable', 'date_format:Y-m-d'],
            'tercero_recepcion' => ['exclude_unless:modalidad_ejecucion,tercero', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d')],
            'tercero_observaciones' => ['exclude_unless:modalidad_ejecucion,tercero', 'nullable', 'string', 'max:5000'],
            'version_ejecucion' => ['required', 'string', 'size:64'],
        ]);
        $error = fn ($campo, $mensaje) => throw \Illuminate\Validation\ValidationException::withMessages([$campo=>$mensaje]);
        if (!empty($d['tercero_recepcion']) && empty($d['tercero_envio'])) $error('tercero_envio', 'Indica la fecha de envio antes de registrar la recepcion.');
        foreach (['tercero_retorno_previsto','tercero_recepcion'] as $campo) {
            if (!empty($d[$campo]) && !empty($d['tercero_envio']) && $d[$campo] < $d['tercero_envio']) $error($campo, 'El retorno o la recepcion no pueden ser anteriores al envio.');
        }
        $valores = array_fill_keys(\App\Services\EjecucionTerceros::CAMPOS, null);
        $valores['modalidad_ejecucion'] = $d['modalidad_ejecucion'];
        if ($d['modalidad_ejecucion'] === 'tercero') foreach (\App\Services\EjecucionTerceros::CAMPOS as $campo) $valores[$campo] = $d[$campo] ?? null;
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $plan, $etapa, $d, $valores, $error) {
            $actual = PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_if($actual->estado === 'cancelado', 422, 'El plan esta anulado.');
            $avances = $actual->avances()->whereNull('unidad_produccion_id')->where('etapa_id', $etapa->id)->lockForUpdate()->get();
            if ($avances->count() > 1) $error('ejecucion', 'Hay avances duplicados para esta etapa. Revisalos antes de guardar.');
            $avance = $avances->first();
            if (!hash_equals(\App\Services\EjecucionTerceros::version($avance), $d['version_ejecucion'])) $error('ejecucion', 'La ejecucion de esta etapa cambio mientras editabas. Recarga antes de volver a guardar.');
            $antes = \App\Services\EjecucionTerceros::datos($avance);
            if ($antes === $valores) return;
            $avance ??= new AvanceProduccion(['plan_produccion_id'=>$actual->id,'etapa_id'=>$etapa->id,'estado'=>'pendiente']);
            $avance->fill($valores)->save();
            \Illuminate\Support\Facades\DB::table('avances_plan_terceros_historial')->insert([
                'plan_produccion_id'=>$actual->id,'etapa_id'=>$etapa->id,'usuario_id'=>$request->user()->id,
                'responsable'=>$request->user()->name,'anterior'=>json_encode($antes),'nuevo'=>json_encode($valores),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return back()->with('success', 'Ejecucion guardada para la etapa completa del plan. Las fechas reales y el estado productivo se conservan.');
    }

    public function guardarPlanificacion(Request $request, PlanProduccion $plan)
    {
        abort_unless($request->user()?->administraAvancesGlobales(), 403, 'No tenes permiso para modificar la planificacion del plan.');
        abort_if($plan->estado === 'cancelado', 422, 'El plan esta anulado. Reactivalo antes de modificar avances.');

        $datos = $request->validate([
            'etapas' => ['required', 'array', 'min:1', 'max:100'],
            'etapas.*' => ['required', 'array:fecha_inicio_planificada,fecha_fin_planificada,inicio_original,fin_original'],
            'etapas.*.fecha_inicio_planificada' => ['present', 'nullable', 'date_format:Y-m-d'],
            'etapas.*.fecha_fin_planificada' => ['present', 'nullable', 'date_format:Y-m-d'],
            'etapas.*.inicio_original' => ['present', 'nullable', 'date_format:Y-m-d'],
            'etapas.*.fin_original' => ['present', 'nullable', 'date_format:Y-m-d'],
        ], ['etapas.*.*.date_format' => 'Las fechas de planificacion deben ser fechas validas.']);

        $error = fn ($campo, $mensaje) => throw \Illuminate\Validation\ValidationException::withMessages([$campo => $mensaje]);
        $filas = $datos['etapas'];
        foreach (array_keys($filas) as $id) {
            if (!preg_match('/^[1-9][0-9]*$/', (string) $id)) $error('etapas', 'La lista de etapas no es valida.');
        }
        $etapas = EtapaProduccion::whereIn('id', array_keys($filas))->where('alcance', 'plan')->where('activo', true)->get()->keyBy('id');
        if ($etapas->count() !== count($filas)) $error('etapas', 'Solo se pueden planificar etapas generales activas del plan.');

        // Validar el grupo completo antes de escribir. Las filas sin cambios no se guardan.
        $modificadas = [];
        foreach ($filas as $id => $fila) {
            $inicio = $fila['fecha_inicio_planificada'];
            $fin = $fila['fecha_fin_planificada'];
            if ($inicio === $fila['inicio_original'] && $fin === $fila['fin_original']) continue;
            if ($inicio && $fin && $fin < $inicio) {
                $error("etapas.$id.fecha_fin_planificada", $etapas[$id]->nombre.': el fin planificado no puede ser anterior al inicio planificado.');
            }
            $modificadas[$id] = $fila;
        }

        $cantidad = \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $modificadas, $etapas, $error) {
            $actual = PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_if($actual->estado === 'cancelado', 422, 'El plan esta anulado. Reactivalo antes de modificar avances.');
            $avances = $actual->avances()->whereNull('unidad_produccion_id')->whereIn('etapa_id', array_keys($modificadas))->lockForUpdate()->get()->groupBy('etapa_id');
            foreach ($modificadas as $id => $fila) {
                $grupo = $avances->get($id, collect());
                if ($grupo->count() > 1) $error('etapas', $etapas[$id]->nombre.': hay avances duplicados. Revisa esta etapa antes de guardar.');
                $avance = $grupo->first();
                if ($avance?->fecha_inicio_planificada?->format('Y-m-d') !== $fila['inicio_original']
                    || $avance?->fecha_fin_planificada?->format('Y-m-d') !== $fila['fin_original']) {
                    $error('etapas', $etapas[$id]->nombre.': la planificacion cambio mientras editabas. No se guardo ninguna fecha. Abri el plan en otra pestaña para revisar los cambios antes de recargar.');
                }
            }
            foreach ($modificadas as $id => $fila) {
                $avance = $avances->get($id)?->first() ?? new AvanceProduccion([
                    'plan_produccion_id' => $actual->id, 'etapa_id' => $id, 'estado' => 'pendiente',
                ]);
                $avance->fill([
                    'fecha_inicio_planificada' => $fila['fecha_inicio_planificada'],
                    'fecha_fin_planificada' => $fila['fecha_fin_planificada'],
                ])->save();
            }
            return count($modificadas);
        });

        return back()->with('success', $cantidad > 0
            ? "Planificacion guardada: $cantidad etapas actualizadas."
            : 'No habia cambios en las fechas planificadas.');
    }

    public function updatePlan(
    Request $request,
    PlanProduccion $plan,
    EtapaProduccion $etapa
) {
        abort_unless(auth()->user()?->administraAvancesGlobales(), 403, 'No tenés permiso para modificar este avance global.');
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

    if (
        $etapa->alcance !== 'plan' ||
        !$etapa->activo
    ) {
        abort(404);
    }

    $datos = $request->validate([
        'fecha_inicio_planificada' => [
            'nullable',
            'date',
        ],

        'fecha_fin_planificada' => [
            'nullable',
            'date',
            'after_or_equal:fecha_inicio_planificada',
        ],
    ]);

    $avance = AvanceProduccion::firstOrCreate(
        [
            'plan_produccion_id' => $plan->id,
            'etapa_id' => $etapa->id,
        ],
        [
            'estado' => 'pendiente',
        ]
    );

    $avance->update([
        'fecha_inicio_planificada' =>
            $datos['fecha_inicio_planificada'] ?? null,

        'fecha_fin_planificada' =>
            $datos['fecha_fin_planificada'] ?? null,
    ]);

    return back()->with(
        'success',
        'Fechas planificadas actualizadas correctamente.'
    );
}

    public function iniciarPlan(
        PlanProduccion $plan,
        EtapaProduccion $etapa
    ) {
        abort_unless(auth()->user()?->puedeOperarEtapaGlobal($etapa), 403, 'No tenés permiso para modificar este avance global.');
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

        if ($etapa->alcance !== 'plan' || !$etapa->activo) {
            abort(404);
        }

        $etapasAnteriores = EtapaProduccion::query()
            ->where('alcance', 'plan')
            ->where('activo', true)
            ->whereIn('codigo', \App\Services\SectoresProduccion::previas($etapa->codigo))
            ->orderBy('orden')
            ->get();

        foreach ($etapasAnteriores as $etapaAnterior) {
            $avanceAnterior = $plan
                ->avances()
                ->where('etapa_id', $etapaAnterior->id)
                ->first();

            if (
                !$avanceAnterior ||
                $avanceAnterior->estado !== 'completada'
            ) {
                return back()->with(
                    'error',
                    'Debe completar las etapas anteriores del plan.'
                );
            }
        }

        $avance = AvanceProduccion::firstOrCreate(
            [
                'etapa_id' => $etapa->id,
                'plan_produccion_id' => $plan->id,
            ],
            [
                'estado' => 'en_proceso',
                'fecha_inicio' => today(\App\Services\EstimadorEntrega::ZONA),
                'iniciado_por' => auth()->id(),
            ]
        );

        if ($avance->estado === 'pendiente') {
            $avance->update([
                'estado' => 'en_proceso',
                'fecha_inicio' => today(\App\Services\EstimadorEntrega::ZONA),
                'iniciado_por' => auth()->id(),
            ]);
        }

        return back()->with(
            'success',
            'Etapa del plan iniciada correctamente.'
        );
    }

    public function finalizarPlan(
        Request $request,
        PlanProduccion $plan,
        EtapaProduccion $etapa
    ) {
        abort_unless(auth()->user()?->puedeOperarEtapaGlobal($etapa), 403, 'No tenés permiso para modificar este avance global.');
        abort_if($plan->estado==='cancelado',422,'El plan está anulado. Reactivalo antes de modificar avances.');

        if ($etapa->alcance !== 'plan' || !$etapa->activo) {
            abort(404);
        }



        $avance = $plan
            ->avances()
            ->where('etapa_id', $etapa->id)
            ->first();

        if (!$avance) {
            return back()->with(
                'error',
                'La etapa todavía no fue iniciada.'
            );
        }

        $avance->update([
            'estado' => 'completada',
            'fecha_fin' => today(\App\Services\EstimadorEntrega::ZONA),
            'finalizado_por' => auth()->id(),
            'observaciones' => $request->input('observaciones'),
        ]);

        return back()->with(
            'success',
            'Etapa del plan finalizada correctamente.'
        );
    }
}
