<?php
namespace App\Http\Controllers;
use App\Models\{PlanProduccion,PlanProducto,UnidadProduccion,UnidadControlCalidad,EtapaProduccion,AvanceProduccion};
use App\Services\CalidadDocumental as C;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;
class UnidadControlCalidadController extends Controller {
 private function version($rows){return hash('sha256',json_encode($rows->sortBy('id')->map(fn($r)=>$r->getRawOriginal())->values()->all()));}
 public function index(PlanProduccion $plan,PlanProducto $planProducto,UnidadProduccion $unidad){
  $this->validarRelaciones($plan,$planProducto,$unidad);C::preparar($unidad);$planProducto->load('producto');
  $controles=$unidad->controlesCalidad()->with(['control','etapa'])->orderBy('id')->get();$version=$this->version($controles);
  $otrosChasis=UnidadProduccion::where('plan_producto_id',$planProducto->id)->whereKeyNot($unidad->id)->whereNotIn('estado',['entregada','cancelada'])->orderBy('id')->get();
  $seccionInicial=request()->query('seccion');
  if($seccionInicial===null){
   $efectivos=\App\Services\AvancesUnidad::efectivos($unidad)->sortBy(fn($a)=>$a->etapa?->orden ?? 999);
   $actual=$efectivos->firstWhere('estado','en_proceso') ?? $efectivos->firstWhere('estado','pendiente');
   $coincidente=$controles->first(fn($r)=>$r->etapa_produccion_id===$actual?->etapa_id && $r->resultado==='pendiente' && !$r->fecha_control);
   $seccionInicial=$coincidente ? (C::definicion($coincidente)['seccion'] ?: ($coincidente->etapa?->nombre ?? 'Controles')) : '';
  }
  $revision=C::revision($unidad->calidad_revision_id);$vigente=C::vigente($planProducto->producto?->familia_id);
  $historial=DB::table('calidad_respuestas_historial')->where('unidad_produccion_id',$unidad->id)->orderByDesc('id')->paginate(20);
  return view('produccion.planes.calidad.unidad',compact('plan','planProducto','unidad','controles','revision','vigente','version','historial','otrosChasis','seccionInicial'));
 }
 public function update(Request $q,PlanProduccion $plan,PlanProducto $planProducto,UnidadProduccion $unidad){
  // Una unidad entregada todavía puede completar su calidad (entrega sin exigir calidad, ver EntregaUnidadController::EXIGE_CALIDAD).
  $this->validarRelaciones($plan,$planProducto,$unidad);abort_if($plan->estado==='cancelado' || $unidad->estado==='cancelada',422,'El plan o la unidad está cerrado.');
  if ($q->input('modo') === 'rapido') {
   $rapido = $q->validate([
    'rapido_seccion'=>['nullable','string','max:255'],
    'otros_chasis'=>['nullable','array','max:100'], 'otros_chasis.*'=>['integer','distinct','min:1'],
    'confirmar_grupo'=>$q->filled('otros_chasis') ? ['accepted'] : ['nullable'],
    'rapido_ids'=>['required','array','min:1','max:500'], 'rapido_ids.*'=>['required','integer','min:1','distinct'],
    'rapido_fecha'=>['required','date_format:Y-m-d','before_or_equal:'.today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d')],
    'rapido_operario'=>['required','string','max:150'],
    'rapido_controles'=>['nullable','array'],
    'rapido_controles.*.valor'=>['nullable','string','max:2000'],
    'rapido_controles.*.instrumento'=>['nullable','string','max:150'],
    'rapido_controles.*.criterio_medicion'=>['nullable','in:color,gris'],
    'rapido_controles.*.observaciones'=>['nullable','string','max:5000'],
   ], ['rapido_ids.required'=>'Selecciona al menos un control pendiente.']);
   $pendientes = $unidad->controlesCalidad()->get()->keyBy('id');
   $payload = [];
   foreach ($rapido['rapido_ids'] as $id) {
    $row = $pendientes->get((int) $id);
    if (!$row || $row->resultado !== 'pendiente' || $row->fecha_control) {
     throw ValidationException::withMessages(['rapido_ids'=>'Solo se pueden aprobar controles pendientes sin fecha registrada de este chasis. Los controles existentes se corrigen desde el formulario individual.']);
    }
    $input = $rapido['rapido_controles'][$id] ?? [];
    $payload[$id] = [
     'resultado'=>'aprobado', 'fecha_control'=>$rapido['rapido_fecha'], 'operario'=>$rapido['rapido_operario'],
     'valor'=>$input['valor'] ?? $row->valor, 'instrumento'=>$input['instrumento'] ?? $row->instrumento,
     'criterio_medicion'=>$input['criterio_medicion'] ?? $row->criterio_medicion,
     'observaciones'=>$input['observaciones'] ?? $row->observaciones,
    ];
   }
   $q->merge(['controles'=>$payload]);
  }
  $d=$q->validate(['version'=>['required','string','size:64'],'motivo_correccion'=>['nullable','string','max:5000'],'controles'=>['required','array'],
   'controles.*.resultado'=>['required','in:pendiente,aprobado,observado,no_aplica'],'controles.*.valor'=>['nullable','string','max:2000'],
   'controles.*.observaciones'=>['nullable','string','max:5000'],'controles.*.operario'=>['nullable','string','max:150'],'controles.*.instrumento'=>['nullable','string','max:150'],
   'controles.*.criterio_medicion'=>['nullable','in:color,gris'],'controles.*.fecha_control'=>['nullable','date','before_or_equal:today'],
   'controles.*.evidencia'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:5120']]);
  $paths=[];$okCalidadCerrada=false;$replicados=0;
  try{DB::transaction(function()use($q,$d,$unidad,$planProducto,$plan,&$paths,&$okCalidadCerrada,&$replicados){
   $planActual=PlanProduccion::whereKey($plan->id)->lockForUpdate()->firstOrFail();
   $u=UnidadProduccion::whereKey($unidad->id)->lockForUpdate()->firstOrFail();
   abort_if($planActual->estado==='cancelado' || $u->estado==='cancelada',422,'El plan o la unidad esta cerrado.');
   $rows=$u->controlesCalidad()->with('control')->lockForUpdate()->get();
   if(!hash_equals($this->version($rows),$d['version']))throw ValidationException::withMessages(['version'=>'Los controles cambiaron. Recargá antes de guardar.']);
   foreach($d['controles'] as $id=>$input){$r=$rows->firstWhere('id',(int)$id);abort_unless($r,422);$def=C::definicion($r);$estado=$input['resultado'];
    $error=function($m)use($def){throw ValidationException::withMessages(['controles'=>($def['nombre']??'Control').': '.$m]);};
    $valor=trim($input['valor']??'');$obs=trim($input['observaciones']??'');
    if(in_array($estado,['observado','no_aplica']) && !$obs)$error('indicá el motivo en observaciones.');
    if($estado!=='pendiente' && (empty($input['operario']) || empty($input['fecha_control'])))$error('indicá fecha y operario / legajo.');
    if($estado==='aprobado'){
     if(($def['tipo_respuesta']??'')==='valor'){
      $n=str_replace(',','.',$valor);if(!is_numeric($n))$error('registrá una medición numérica.');$min=$def['min']??null;$max=$def['max']??null;
      if(!empty($def['espesor'])){if(empty($input['criterio_medicion']))$error('seleccioná el criterio de pintura color o gris.');[$min,$max]=$input['criterio_medicion']==='gris' ? [35,65] : [50,90];}
      if(($min!==null && (float)$n<(float)$min) || ($max!==null && (float)$n>(float)$max))$error('valor fuera de tolerancia. Registralo como Observado.');
     }elseif(($def['tipo_respuesta']??'')==='texto' && !$valor)$error('completá el valor o número de serie.');
    }
    $nuevo=['resultado'=>$estado,'valor'=>$valor?:null,'observaciones'=>$obs?:null,'operario'=>$input['operario']??null,'instrumento'=>$input['instrumento']??null,'criterio_medicion'=>$input['criterio_medicion']??null,'fecha_control'=>!empty($input['fecha_control']) ? \Carbon\Carbon::parse($input['fecha_control'])->toDateString().' 00:00:00' : null];
    $antes=$r->only(array_keys($nuevo));$antes['fecha_control']=$r->fecha_control?->format('Y-m-d H:i:s');
    $file=$q->file('controles.'.$id.'.evidencia');$cambio=$antes!=$nuevo || $file;
    if(!$cambio)continue;
    if($r->fecha_control && empty($d['motivo_correccion']))$error('para corregir un control registrado, indicá el motivo de corrección al final.');
    $anterior=$r->getAttributes();
    if($file){$path=$file->store('calidad/evidencias-v2','local');$paths[]=$path;$nuevo['evidencia_path']=$path;}
    $usuario=auth()->id();$nuevo['user_id']=$usuario && DB::table('users')->where('id',$usuario)->exists() ? $usuario : null;
    $r->update($nuevo);C::historial($u->id,$r->id,$anterior,$r->getAttributes(),$d['motivo_correccion']??'Registro de autocontrol');
   }
   if($q->input('modo')==='rapido' && $q->filled('otros_chasis')){
    $destinos=UnidadProduccion::where('plan_producto_id',$planProducto->id)->whereIn('id',$q->input('otros_chasis'))->whereKeyNot($u->id)->orderBy('id')->lockForUpdate()->get();
    if($destinos->count()!==count($q->input('otros_chasis')))throw ValidationException::withMessages(['otros_chasis'=>'Selecciona solo otros chasis del mismo producto y plan.']);
    foreach($destinos as $destino){
     if(in_array($destino->estado,['entregada','cancelada']) || DB::table('entregas_unidad')->where('unidad_produccion_id',$destino->id)->exists())throw ValidationException::withMessages(['otros_chasis'=>'Un chasis seleccionado esta cerrado. Recarga la pagina.']);
     C::preparar($destino);
     $destRows=$destino->controlesCalidad()->with('control')->lockForUpdate()->get();
     foreach(array_keys($d['controles']) as $origenId){
      $origen=$rows->firstWhere('id',(int)$origenId);$def=C::definicion($origen);
      // Mediciones y numeros de serie siempre se registran por chasis.
      if(($def['tipo_respuesta']??'')!=='si_no')continue;
      $matches=$destRows->filter(fn($r)=>$r->control_calidad_id===$origen->control_calidad_id && $r->etapa_produccion_id===$origen->etapa_produccion_id && C::definicion($r)===$def);
      if($matches->count()!==1)continue;
      $r=$matches->first();if($r->resultado!=='pendiente' || $r->fecha_control)continue;
      $anterior=$r->getAttributes();
      $r->update($origen->only(['resultado','observaciones','operario','fecha_control','user_id']));
      C::historial($destino->id,$r->id,$anterior,$r->getAttributes(),'Control conjunto verificado con chasis '.$u->chasis);
      $replicados++;
     }
     $this->avanzarEtapaAutomaticamente($destino,$planProducto);
    }
   }
   $okCalidadCerrada=$this->avanzarEtapaAutomaticamente($u,$planProducto);
  });}catch(\Throwable $e){foreach($paths as $path)Storage::disk('local')->delete($path);throw $e;}
  $mensaje=$q->input('modo') === 'rapido' ? count($d['controles']).' controles aprobados con la fecha y el operario indicados.' : 'Controles guardados con fecha, responsable e historial.';
  if($okCalidadCerrada)$mensaje.=' OK Calidad completada automaticamente.';
  if($q->input('modo')==='rapido'){
   if($q->filled('otros_chasis'))$mensaje.=' '.$replicados.' controles adicionales registrados en otros chasis; se conservaron los existentes y las mediciones individuales.';
   return redirect()->route('planes.productos.unidades.calidad',[$plan,$planProducto,$unidad,'seccion'=>$q->input('rapido_seccion','')])->with('success',$mensaje);
  }
  return back()->with('success',$mensaje);
 }
 public function evidencia(UnidadProduccion $unidad,UnidadControlCalidad $controlUnidad){abort_unless($controlUnidad->unidad_produccion_id===$unidad->id && $controlUnidad->evidencia_path,404);$disk=str_starts_with($controlUnidad->evidencia_path,'calidad/evidencias-v2/')?'local':'public';abort_unless(Storage::disk($disk)->exists($controlUnidad->evidencia_path),404);return response()->file(Storage::disk($disk)->path($controlUnidad->evidencia_path));}
 public function evidenciaHistorica(UnidadProduccion $unidad,int $historial,string $lado){abort_unless(in_array($lado,['anterior','nuevo']),404);$h=DB::table('calidad_respuestas_historial')->where('id',$historial)->where('unidad_produccion_id',$unidad->id)->first();abort_unless($h,404);$path=json_decode($h->$lado,true)['evidencia_path']??null;abort_unless($path,404);$disk=str_starts_with($path,'calidad/evidencias-v2/')?'local':'public';abort_unless(Storage::disk($disk)->exists($path),404);return response()->file(Storage::disk($disk)->path($path));}
 private function avanzarEtapaAutomaticamente(UnidadProduccion $unidad,PlanProducto $planProducto): bool {
  // Mantener el cierre existente de una etapa productiva en curso cuando sus controles cumplen.
  $avance=$unidad->avances()->with('etapa')->where('estado','en_proceso')->first();
  if($avance && !in_array($avance->etapa?->codigo,['ENTREGADO','OK_CALIDAD'],true)){
   $rows=$unidad->controlesCalidad()->with('control')->where('etapa_produccion_id',$avance->etapa_id)->get();
   $obligatorios=$rows->filter(fn($r)=>!empty(C::definicion($r)['obligatorio']));
   if($obligatorios->isNotEmpty() && !$obligatorios->contains(fn($r)=>!in_array($r->resultado,['aprobado','no_aplica'],true))){
    $usuario=auth()->id();$local=$usuario && DB::table('users')->where('id',$usuario)->exists()?$usuario:null;
    $avance->update(['estado'=>'completada','fecha_fin'=>now(),'finalizado_por'=>$local]);
   }
  }
  return $this->cerrarOkCalidad($unidad);
 }
 private function cerrarOkCalidad(UnidadProduccion $unidad): bool {
  // También cierra OK Calidad de una unidad ya entregada (calidad cargada después de la entrega); no le cambia el estado.
  if($unidad->estado==='cancelada')return false;
  $entregada=$unidad->estado==='entregada' || DB::table('entregas_unidad')->where('unidad_produccion_id',$unidad->id)->exists();
  $etapa=EtapaProduccion::where('codigo','OK_CALIDAD')->where('alcance','unidad')->where('activo',true)->first();
  if(!$etapa)return false;
  $registrados=$unidad->avances()->with('etapa')->lockForUpdate()->get();
  $coincidentes=$registrados->where('etapa_id',$etapa->id);
  if($coincidentes->count()>1)return false;
  $avance=$coincidentes->first();
  if($avance?->estado==='completada')return false;
  $obligatorios=$unidad->controlesCalidad()->with('control')->get()->filter(fn($r)=>!empty(C::definicion($r)['obligatorio']));
  if($obligatorios->isEmpty() || $obligatorios->contains(fn($r)=>!in_array($r->resultado,['aprobado','no_aplica'],true)))return false;
  $plan=$unidad->planProducto->plan;
  if($plan->estado==='cancelado')return false;
  $plan->setRelation('avances',$plan->avances()->with('etapa')->lockForUpdate()->get());
  $efectivos=\App\Services\AvancesUnidad::efectivos($unidad,$registrados)->keyBy('etapa_id');
  $previas=EtapaProduccion::where('alcance','unidad')->where('activo',true)->where('orden','<',$etapa->orden)->get();
  if($previas->contains(fn($e)=>$efectivos->get($e->id)?->estado!=='completada'))return false;
  // Fecha de liberacion: nunca anterior al ultimo control ni al fin de una etapa previa.
  $fechas=$obligatorios->map(fn($r)=>$r->fecha_control?->format('Y-m-d'))->filter()
    ->concat($previas->map(fn($e)=>$efectivos->get($e->id)?->fecha_fin?->format('Y-m-d'))->filter());
  if($avance?->fecha_inicio)$fechas->push($avance->fecha_inicio->format('Y-m-d'));
  $fecha=$fechas->sort()->last() ?? today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d');
  if($fecha>today(\App\Services\EstimadorEntrega::ZONA)->format('Y-m-d'))return false;
  $fin=\Carbon\Carbon::parse($fecha,\App\Services\EstimadorEntrega::ZONA)->startOfDay();
  if($avance?->fecha_inicio && $avance->fecha_inicio->gt($fin))$fin=$avance->fecha_inicio->copy();
  $antes=['estado_unidad'=>$unidad->estado,'etapa'=>$avance?->getAttributes(),'posteriores'=>[]];
  $usuario=auth()->id();$local=$usuario && DB::table('users')->where('id',$usuario)->exists()?$usuario:null;
  $avance ??= new AvanceProduccion(['unidad_produccion_id'=>$unidad->id,'etapa_id'=>$etapa->id]);
  $avance->fill(['estado'=>'completada','fecha_inicio'=>$avance->fecha_inicio ?? $fin,'fecha_fin'=>$fin,
    'iniciado_por'=>$avance->iniciado_por ?? $local,'finalizado_por'=>$local])->save();
  if(!$entregada)$unidad->update(['estado'=>'terminada']);
  DB::table('avances_correcciones')->insert(['unidad_produccion_id'=>$unidad->id,'etapa_id'=>$etapa->id,
    'motivo'=>'Cierre de OK Calidad al completar los controles obligatorios y las etapas anteriores',
    'responsable'=>auth()->user()?->name ?? 'Usuario autenticado','usuario_id'=>$usuario,
    'anterior'=>json_encode($antes),'nuevo'=>json_encode(['estado_unidad'=>$unidad->estado,'etapa'=>$avance->getAttributes(),'posteriores'=>[]]),
    'created_at'=>now(),'updated_at'=>now()]);
  return true;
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
}
