<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EstadoMantenimiento as Estado;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Mail, Storage};
use App\Mail\MantenimientoAsignado;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

class MantenimientoController extends Controller
{
    public const TIPOS_ORDEN = ['correctiva' => 'Correctiva (reparar una falla)', 'preventiva' => 'Preventiva (plan o revisión)', 'mejora' => 'Mejora'];
    // Causas para cerrar una orden. "Sin determinar" existe para no inventar una causa que no se sabe.
    public const CAUSAS = [
        'desgaste' => 'Desgaste normal por uso',
        'falta_mantenimiento' => 'Falta de mantenimiento o lubricación',
        'mal_uso' => 'Mal uso u operación incorrecta',
        'rotura' => 'Rotura o golpe',
        'electrica' => 'Falla eléctrica o electrónica',
        'hidraulica' => 'Falla hidráulica o neumática',
        'ajuste' => 'Desajuste o falta de calibración',
        'repuesto' => 'Defecto de fabricación o de un repuesto',
        'externa' => 'Causa externa (energía, clima, terceros)',
        'sin_determinar' => 'Sin determinar',
    ];
    public const UNIDADES = ['u' => 'unidad', 'juego' => 'juego', 'm' => 'metro', 'kg' => 'kg', 'l' => 'litro'];

    /** Horas que el equipo estuvo (o lleva) parado; null si no hubo parada registrada. */
    public static function horasParada($o): ?float
    {
        if (!$o->equipo_parado || !$o->parada_inicio) return null;
        $fin = $o->parada_fin ? CarbonImmutable::parse($o->parada_fin) : CarbonImmutable::now();
        return round(max(0, CarbonImmutable::parse($o->parada_inicio)->diffInMinutes($fin, false)) / 60, 1);
    }

    private function empresa(Request $q): int
    {
        abort_unless($q->user()->activo && $q->user()->company_id, 403);
        return (int) $q->user()->company_id;
    }
    private function puedeEditar(Request $q): bool
    {
        $this->empresa($q);
        if ($q->user()->administraAvancesGlobales()) return true;
        return $q->user()->sectors->contains(fn ($s) => $s->active && $s->pivot->active && $s->company_id == $q->user()->company_id && (in_array(Str::slug($s->code ?? ''), ['mant','mantenimiento','adm','administrador']) || in_array(Str::slug($s->name), ['mantenimiento','administrador'], true)));
    }
    private function escritura(Request $q): void { abort_unless($this->puedeEditar($q), 403, 'Se requiere el sector Mantenimiento o un administrador.'); }
    private function maquinas(Request $q) { return DB::table('mantenimiento_maquinas')->where('company_id', $this->empresa($q)); }
    private function equipo(Request $q, int $id, bool $lock = false)
    {
        $query = $this->maquinas($q)->where('id', $id);
        $m = ($lock ? $query->lockForUpdate() : $query)->first(); abort_unless($m, 404); return $m;
    }
    private function version(Request $q, $fila): void
    {
        if ((string) $fila->version !== (string) $q->input('version')) throw ValidationException::withMessages(['version'=>'Otro usuario actualizó este registro. Recargá antes de guardar.']);
    }
    private function responsables(Request $q) { return User::where('company_id', $this->empresa($q))->where('activo', true)->orderBy('name')->get(['id','name','email']); }
    private function responsable(Request $q): ?User
    {
        if (!$q->filled('responsable_id')) return null;
        $u = $this->responsables($q)->firstWhere('id', (int) $q->input('responsable_id'));
        if (!$u) throw ValidationException::withMessages(['responsable_id'=>'Seleccioná un usuario activo de la empresa.']);
        return $u;
    }
    private function tareas(Request $q)
    {
        $ultimas = DB::table('mantenimiento_registros')->whereNull('anulado_en')->select('tarea_id', DB::raw('MAX(fecha) as ultima'))->groupBy('tarea_id');
        return DB::table('mantenimiento_tareas as t')->join('mantenimiento_maquinas as m','m.id','=','t.maquina_id')
            ->leftJoinSub($ultimas,'r',fn ($j) => $j->on('r.tarea_id','=','t.id'))
            ->where('m.company_id', $this->empresa($q))->where('m.estado','activa')->where('t.activa',true)
            ->select('t.*','m.numero','m.nombre as maquina_nombre','m.marca','m.sector','m.grado','r.ultima')->get()
            ->map(function ($t) { $t->prevision = Estado::calcular($t->ultima, $t->frecuencia_dias, $t->fecha_inicial, null, $t->fecha_programada ?? null); return $t; });
    }
    public function index(Request $q)
    {
        $editar = $this->puedeEditar($q); $tareas = $this->tareas($q); $etiquetas = Estado::ETIQUETAS;
        $todas = $this->maquinas($q)->when(!$q->boolean('inactivas'),fn ($b) => $b->where('estado','activa'))->orderBy('grado')->orderBy('numero')->get();
        $estadisticas = collect(array_keys($etiquetas))->mapWithKeys(fn ($e) => [$e=>$e === 'sin_plan' ? $todas->filter(fn ($m) => !$tareas->contains('maquina_id',$m->id))->count() : $tareas->filter(fn ($t) => $t->prevision['estado']===$e)->count()]);
        $maquinas = $todas->filter(function ($m) use ($q,$tareas) {
            if ($q->filled('buscar') && !Str::contains(Str::lower($m->numero.' '.$m->nombre.' '.$m->marca.' '.$m->sector),Str::lower(trim($q->input('buscar'))))) return false;
            if ($q->filled('grado') && $m->grado != $q->input('grado')) return false;
            if ($q->filled('situacion')) { $ts=$tareas->where('maquina_id',$m->id); return $q->situacion==='sin_plan' ? $ts->isEmpty() : $ts->contains(fn ($t) => $t->prevision['estado']===$q->situacion); }
            return true;
        });
        $ordenesAbiertas = DB::table('mantenimiento_ordenes')->where('company_id',$this->empresa($q))->where(fn ($b) => $b->whereIn('estado',['pendiente','en_proceso'])->orWhere('estado_liberacion','pendiente'))->count();
        $alertas = $this->alertas($q);
        return view('mantenimiento.index', compact('editar','tareas','maquinas','estadisticas','etiquetas','ordenesAbiertas','alertas'));
    }

    // Tablero de alertas de la maquinaria: frenados, decisiones pendientes, fallas recientes, controles de hoy y vencimientos.
    private function alertas(Request $q): array
    {
        $e = $this->empresa($q); $hoy = today()->toDateString();
        $frenados = DB::table('mantenimiento_maquinas')->where('company_id', $e)->whereNotNull('bloqueo')->orderBy('bloqueo_desde')->get(['id','numero','nombre','bloqueo','bloqueo_desde','bloqueo_motivo']);
        $sinDecision = DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_maquinas as m','m.id','=','x.maquina_id')->where('x.company_id', $e)
            ->where('x.estado','completa')->where('x.decision_pendiente', true)->orderByDesc('x.id')->limit(10)->get(['x.id','x.fecha','x.user_nombre','m.numero','m.nombre']);
        $fallas = DB::table('mantenimiento_ejecucion_respuestas as r')->join('mantenimiento_ejecuciones as x','x.id','=','r.ejecucion_id')->join('mantenimiento_maquinas as m','m.id','=','x.maquina_id')
            ->where('x.company_id', $e)->where('x.estado','completa')->where('r.respuesta','no_ok')->where('x.fecha','>=', today()->subDays(30)->toDateString())
            ->groupBy('m.id','m.numero','m.nombre')->selectRaw('m.id, m.numero, m.nombre, count(*) as fallas, max(x.fecha) as ultima')->orderByDesc('fallas')->limit(8)->get();
        $detalle = DB::table('mantenimiento_ejecucion_respuestas as r')->join('mantenimiento_ejecuciones as x','x.id','=','r.ejecucion_id')
            ->where('x.company_id', $e)->where('x.estado','completa')->where('r.respuesta','no_ok')->where('x.fecha','>=', today()->subDays(30)->toDateString())
            ->whereIn('x.maquina_id', $fallas->pluck('id'))->get(['x.maquina_id','r.item'])
            ->groupBy('maquina_id')->map(fn ($g) => $g->map(fn ($r) => json_decode($r->item, true)['texto'] ?? '')->countBy()->sortDesc()->take(3));
        $fallas->each(fn ($f) => $f->items = $detalle[$f->id] ?? collect());
        // Controles del día que completa el operador y todavía no se hicieron.
        $checklists = DB::table('mantenimiento_checklists as c')->join('mantenimiento_checklist_revisiones as r', fn ($j) => $j->on('r.checklist_id','=','c.id')->where('r.estado','vigente'))
            ->join('mantenimiento_tipos_registro as t','t.id','=','c.tipo_registro_id')->where('c.company_id', $e)->where('c.activo', true)
            ->where('t.quien_completa','operador')->whereIn('t.periodicidad_unidad',['turno','dia'])->get(['c.id','c.nombre','c.alcance','c.maquina_id','c.tipo_maquina_id']);
        $hechos = DB::table('mantenimiento_ejecuciones')->where('company_id', $e)->where('fecha', $hoy)->where('estado','completa')->get(['maquina_id','checklist_id'])->map(fn ($x) => $x->maquina_id.'-'.$x->checklist_id)->flip();
        $pendientesHoy = collect();
        if ($checklists->isNotEmpty()) {
            $equipos = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado','activa')->whereNull('bloqueo')
                ->where(fn ($b) => $b->whereIn('id', $checklists->pluck('maquina_id')->filter())->orWhereIn('tipo_maquina_id', $checklists->pluck('tipo_maquina_id')->filter()))->orderBy('numero')->get(['id','numero','nombre','tipo_maquina_id']);
            foreach ($equipos as $m) foreach ($checklists as $c) {
                $aplica = $c->alcance === 'maquina' ? $c->maquina_id == $m->id : ($c->tipo_maquina_id && $c->tipo_maquina_id == $m->tipo_maquina_id);
                if ($aplica && !isset($hechos[$m->id.'-'.$c->id])) $pendientesHoy->push((object) ['id' => $m->id, 'numero' => $m->numero, 'nombre' => $m->nombre, 'checklist' => $c->nombre]);
            }
        }
        $ordenesAlta = DB::table('mantenimiento_ordenes')->where('company_id', $e)->where('prioridad','alta')->whereIn('estado',['pendiente','en_proceso'])->orderBy('id')->limit(8)->get(['id','titulo','estado','created_at']);
        $vencimientos = collect();
        foreach (DB::table('mantenimiento_operadores')->where('company_id', $e)->where('habilitado_autoelevador', true)->get() as $op) {
            $mal = collect(\App\Services\ChecklistMantenimiento::vencimientos($op))->whereIn('estado', ['vencido','proximo']);
            if ($mal->isNotEmpty()) $vencimientos->push((object) ['nombre' => $op->user_nombre ?? ('Usuario #'.$op->user_id), 'items' => $mal->values()]);
        }
        // Documentos del equipo (certificados, habilitaciones) vencidos o que vencen en los próximos días. Solo los vigentes: ni anulados ni reemplazados.
        $documentosVencen = DB::table('mantenimiento_maquina_documentos as d')->join('mantenimiento_maquinas as m','m.id','=','d.maquina_id')->where('m.company_id', $e)->where('m.estado','activa')
            ->whereNull('d.anulado_en')->whereNull('d.reemplazado_en')->whereNotNull('d.vencimiento')->where('d.vencimiento','<=', today()->addDays(\App\Services\ChecklistMantenimiento::DIAS_AVISO)->toDateString())
            ->orderBy('d.vencimiento')->limit(20)->get(['d.id','d.titulo','d.vencimiento','m.id as maquina_id','m.numero','m.nombre']);
        // Seguro, ART y demás documentos de proveedores activos, vencidos o por vencer (la tabla puede no existir todavía en el hosting).
        $proveedoresVencen = \Illuminate\Support\Facades\Schema::hasTable('proveedor_documentos') ? DB::table('proveedor_documentos as d')->join('proveedores as p','p.id','=','d.proveedor_id')->where('p.activo', true)
            ->whereNull('d.anulado_en')->whereNull('d.reemplazado_en')->whereNotNull('d.vencimiento')->where('d.vencimiento','<=', today()->addDays(\App\Services\ChecklistMantenimiento::DIAS_AVISO)->toDateString())
            ->orderBy('d.vencimiento')->limit(20)->get(['d.id','d.titulo','d.vencimiento','p.id as proveedor_id','p.nombre']) : collect();
        return compact('frenados','sinDecision','fallas','pendientesHoy','ordenesAlta','vencimientos','documentosVencen','proveedoresVencen');
    }
    public function maquinaForm(Request $q) { $this->escritura($q); $m=null; return view('mantenimiento.maquina-form',compact('m')+['editarMant'=>true]); }
    public function maquinaGuardar(Request $q, ?int $id = null)
    {
        $this->escritura($q); $empresa=$this->empresa($q);
        $d=$q->validate(['numero'=>['required','string','max:60',Rule::unique('mantenimiento_maquinas')->where('company_id',$empresa)->ignore($id)],'nombre'=>'required|string|max:255','marca'=>'nullable|string|max:255','sector'=>'nullable|string|max:255','grado'=>'required|integer|between:1,3','estado'=>['required',Rule::in(['activa','fuera_servicio','vendida','desarmada'])],'observaciones'=>'nullable|string|max:10000','tipo_maquina_id'=>['nullable','integer',Rule::exists('mantenimiento_tipos_maquina','id')->where('company_id',$empresa)],'serie'=>'nullable|string|max:120','modelo'=>'nullable|string|max:120','anio'=>'nullable|integer|between:1900,2100']);
        $id=DB::transaction(function () use ($q,$id,$d,$empresa) {
            if ($id) { $m=$this->equipo($q,$id,true); $this->version($q,$m); DB::table('mantenimiento_maquinas')->where('id',$id)->update($d+['version'=>$m->version+1,'updated_at'=>now()]); return $id; }
            return DB::table('mantenimiento_maquinas')->insertGetId($d+['company_id'=>$empresa,'created_at'=>now(),'updated_at'=>now()]);
        });
        return redirect()->route('mantenimiento.maquinas.ver',$id)->with('success','Máquina guardada.');
    }
    public function maquina(Request $q, int $id)
    {
        $m=$this->equipo($q,$id); $editar=$this->puedeEditar($q); $etiquetas=Estado::ETIQUETAS;
        $tareas=DB::table('mantenimiento_tareas')->where('maquina_id',$id)->orderBy('id')->get();
        $registros=DB::table('mantenimiento_registros as r')->join('mantenimiento_tareas as t','t.id','=','r.tarea_id')->where('t.maquina_id',$id)->select('r.*','t.nombre as tarea_nombre')->orderByDesc('r.fecha')->orderByDesc('r.id')->get();
        foreach ($tareas as $t) { $ultima=$registros->where('tarea_id',$t->id)->whereNull('anulado_en')->max('fecha'); $t->prevision=Estado::calcular($ultima,$t->frecuencia_dias,$t->fecha_inicial,null,$t->fecha_programada ?? null); }
        $tiposMaquina=DB::table('mantenimiento_tipos_maquina')->where('company_id',$m->company_id)->where('activo',true)->orderBy('nombre')->get(['id','nombre']);
        $tipoMaquina=$tiposMaquina->firstWhere('id',$m->tipo_maquina_id);
        $documentos=DB::table('mantenimiento_maquina_documentos')->where('maquina_id',$id)->orderBy('titulo')->orderByDesc('id')->get()->each(fn ($d) => $d->estado=\App\Services\ChecklistMantenimiento::estadoDocumento($d));
        $checklists=\App\Services\ChecklistMantenimiento::aplicables($m);
        $controles=DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_checklists as c','c.id','=','x.checklist_id')->where('x.maquina_id',$id)->where('x.estado','!=','borrador')->select('x.*','c.nombre as checklist_nombre')->orderByDesc('x.fecha')->orderByDesc('x.id')->limit(15)->get();
        $decisiones=DB::table('mantenimiento_decisiones')->where('maquina_id',$id)->orderByDesc('id')->limit(10)->get();
        $esOperador=DB::table('mantenimiento_operadores')->where('company_id',$m->company_id)->where('user_id',$q->user()->id)->exists();
        return view('mantenimiento.maquina',compact('m','editar','tareas','registros','etiquetas','tiposMaquina','tipoMaquina','documentos','checklists','controles','decisiones','esOperador'));
    }
    // Historial del equipo: todo lo que le pasó en una sola línea de tiempo (preventivos, órdenes, controles, habilitación, documentos).
    // Solo muestra lo registrado: lo que no tiene hora figura sin hora; nada se estima.
    public const HISTORIAL_TIPOS = ['preventivo' => ['Preventivos', 'bi-tools'], 'orden' => ['Órdenes de trabajo', 'bi-wrench-adjustable'], 'control' => ['Controles', 'bi-clipboard-check'],
        'habilitacion' => ['Habilitación de uso', 'bi-sign-stop'], 'documento' => ['Documentos', 'bi-file-earmark-text'], 'equipo' => ['Datos del equipo', 'bi-gear']];
    private const HISTORIAL_ORDEN = ['planificar' => 'Planificada', 'iniciar' => 'Trabajo iniciado', 'finalizar' => 'Trabajo terminado', 'liberar' => 'Prueba aprobada: equipo liberado', 'rechazar' => 'Prueba no aprobada',
        'anular' => 'Orden anulada', 'reabrir' => 'Orden reabierta', 'nota' => 'Nota', 'editar' => 'Orden editada',
        'servicio_externo' => 'Servicio de proveedor externo', 'servicio_vuelta' => 'Volvió del proveedor', 'servicio_quitado' => 'Servicio de proveedor quitado'];
    private const HISTORIAL_EQUIPO = ['frenada' => ['habilitacion', 'Equipo frenado: no usar'], 'qr_generado' => ['equipo', 'QR generado'], 'qr_regenerado' => ['equipo', 'QR generado de nuevo'],
        'qr_quitado' => ['equipo', 'QR quitado'], 'datos_completados' => ['equipo', 'Datos del equipo completados']];
    public function maquinaHistorial(Request $q, int $id)
    {
        $m = $this->equipo($q, $id); $C = \App\Services\ChecklistMantenimiento::class;
        $f = $q->validate(['desde' => 'nullable|date_format:Y-m-d', 'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde', 'tipo' => ['nullable', Rule::in(array_keys(self::HISTORIAL_TIPOS))]]);
        $ev = collect();
        $add = function (string $tipo, $cuando, string $titulo, ?string $detalle = null, ?string $quien = null, ?string $link = null, bool $anulado = false, bool $automatico = false) use ($ev) {
            if (!$cuando) return;
            $c = (string) $cuando; $hora = strlen($c) > 10 ? substr($c, 11, 5) : null;
            $ev->push((object) ['tipo' => $tipo, 'fecha' => substr($c, 0, 10), 'hora' => $hora, 'titulo' => $titulo, 'detalle' => $detalle, 'quien' => $automatico ? null : ($quien ?? ''), 'link' => $link, 'anulado' => $anulado, 'orden' => $ev->count()]);
        };
        $tareas = DB::table('mantenimiento_tareas')->where('maquina_id', $id)->pluck('nombre', 'id');
        foreach (DB::table('mantenimiento_registros')->whereIn('tarea_id', $tareas->keys())->orderBy('id')->get() as $r) {
            $det = trim($r->intervencion.($r->repuestos ? "\nRepuestos: ".$r->repuestos : '').($r->horas !== null ? "\nHoras: ".rtrim(rtrim(number_format((float) $r->horas, 2, ',', '.'), '0'), ',') : ''));
            $add('preventivo', $r->fecha, 'Preventivo: '.($tareas[$r->tarea_id] ?? 'tarea #'.$r->tarea_id), $det.($r->anulado_en ? "\nAnulado: ".$r->motivo_anulacion : ''), $r->autor_nombre, null, (bool) $r->anulado_en);
        }
        foreach (DB::table('mantenimiento_historial')->where('entidad', 'tarea')->whereIn('entidad_id', $tareas->keys())->where('accion', 'reprogramada')->orderBy('id')->get() as $h)
            $add('preventivo', $h->created_at, 'Preventivo reprogramado: '.($tareas[$h->entidad_id] ?? ''), $h->detalle, $h->user_nombre);
        $ordenes = DB::table('mantenimiento_ordenes')->where('maquina_id', $id)->orderBy('id')->get();
        foreach ($ordenes as $o) {
            // Orden cargada después del hecho (ej. historial importado del Excel): manda la fecha de inicio real, sin hora; la fecha de carga se aclara.
            $cargaTarde = $o->fecha_inicio && $o->fecha_inicio < substr((string) $o->created_at, 0, 10);
            $det = ($o->tipo ? ucfirst(str_replace('_', ' ', $o->tipo)).' · ' : '').'Prioridad '.$o->prioridad.($o->equipo_parado ? ' · equipo parado' : '').($cargaTarde ? ' · cargada el '.\Carbon\Carbon::parse($o->created_at)->format('d/m/Y') : '')
                ."\n".Str::limit(preg_replace('/\s+/', ' ', (string) $o->descripcion), 160);
            $add('orden', $cargaTarde ? $o->fecha_inicio : $o->created_at, 'OT-'.$o->id.' abierta: '.$o->titulo, $det, $o->autor_nombre, route('mantenimiento.ordenes.ver', $o->id));
        }
        $titulos = $ordenes->pluck('titulo', 'id');
        foreach (DB::table('mantenimiento_movimientos')->whereIn('orden_id', $titulos->keys())->where('accion', '!=', 'creada')->orderBy('id')->get() as $v) {
            $det = trim($v->detalle.($v->repuestos ? "\nRepuestos: ".$v->repuestos : '').($v->horas !== null ? "\nHoras: ".rtrim(rtrim(number_format((float) $v->horas, 2, ',', '.'), '0'), ',') : ''));
            $add('orden', $v->fecha, 'OT-'.$v->orden_id.' · '.(self::HISTORIAL_ORDEN[$v->accion] ?? ucfirst(str_replace('_', ' ', $v->accion))), $det, $v->autor_nombre, route('mantenimiento.ordenes.ver', $v->orden_id), $v->accion === 'anular');
        }
        $ejec = DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_checklists as c', 'c.id', '=', 'x.checklist_id')->where('x.maquina_id', $id)->where('x.estado', '!=', 'borrador')->orderBy('x.id')->get(['x.*', 'c.nombre as checklist_nombre']);
        foreach ($ejec as $x) {
            $res = $x->estado === 'anulada' ? 'Anulado: '.$x->motivo_anulacion : ($x->resultado === 'no_ok' ? 'Con fallas'.($x->equipo_frenado ? ' · equipo frenado' : '') : 'Todo OK');
            $add('control', $x->fecha.($x->hora ? ' '.$x->hora : ''), 'Control: '.$x->checklist_nombre, $res.($x->observaciones ? "\n".$x->observaciones : ''), $x->user_nombre, route('mantenimiento.controles.ver', $x->id), $x->estado === 'anulada');
        }
        foreach (DB::table('mantenimiento_decisiones')->where('maquina_id', $id)->orderBy('id')->get() as $d)
            $add('habilitacion', $d->decidido_en, 'Decisión: '.($C::DECISIONES[$d->decision] ?? $d->decision), $d->motivo, $d->user_nombre);
        foreach (DB::table('mantenimiento_historial')->where('entidad', 'maquina')->where('entidad_id', $id)->whereIn('accion', array_keys(self::HISTORIAL_EQUIPO))->orderBy('id')->get() as $h)
            $add(self::HISTORIAL_EQUIPO[$h->accion][0], $h->created_at, self::HISTORIAL_EQUIPO[$h->accion][1], $h->detalle, $h->user_nombre);
        $docs = DB::table('mantenimiento_maquina_documentos')->where('maquina_id', $id)->orderBy('id')->get(); $hoy = today()->toDateString();
        foreach ($docs as $d) {
            $previo = $docs->firstWhere('reemplazado_por_id', $d->id);
            $det = trim(($C::DOCUMENTOS[$d->tipo] ?? $d->tipo).($d->emisor ? ' · '.$d->emisor : '').($d->vencimiento ? ' · vence el '.\Carbon\Carbon::parse($d->vencimiento)->format('d/m/Y') : ''));
            $link = $d->url ?: ($d->archivo_ruta ? route('mantenimiento.documentos.ver', [$id, $d->id]) : null);
            $add('documento', $d->created_at, ($previo ? 'Documento renovado: ' : 'Documento cargado: ').$d->titulo, $det.($previo ? "\nReemplaza a: ".$previo->titulo : ''), $d->autor_nombre, $link);
            if ($d->anulado_en) $add('documento', $d->anulado_en, 'Documento anulado: '.$d->titulo, $d->motivo_anulacion, $d->anulado_nombre, null, true);
            // Vencimiento cumplido sin renovar a tiempo: queda como hecho del historial.
            if ($d->vencimiento && $d->vencimiento < $hoy && (!$d->anulado_en || substr((string) $d->anulado_en, 0, 10) > $d->vencimiento) && (!$d->reemplazado_en || substr((string) $d->reemplazado_en, 0, 10) > $d->vencimiento))
                $add('documento', $d->vencimiento, 'Documento vencido: '.$d->titulo, 'No estaba renovado al vencer.', null, null, false, true);
        }
        $conteo = $ev->countBy('tipo');
        $eventos = $ev->when($f['tipo'] ?? null, fn ($c, $t) => $c->where('tipo', $t))->when($f['desde'] ?? null, fn ($c, $d) => $c->where('fecha', '>=', $d))->when($f['hasta'] ?? null, fn ($c, $h) => $c->where('fecha', '<=', $h))
            ->sort(fn ($a, $b) => [$b->fecha, $b->hora ?? '', $b->orden] <=> [$a->fecha, $a->hora ?? '', $a->orden])->values();
        $tipoMaquina = $m->tipo_maquina_id ? DB::table('mantenimiento_tipos_maquina')->where('id', $m->tipo_maquina_id)->value('nombre') : null;
        return view('mantenimiento.historial', compact('m', 'eventos', 'conteo', 'f', 'tipoMaquina') + ['tipos' => self::HISTORIAL_TIPOS, 'editarMant' => $this->puedeEditar($q)]);
    }
    public function tareaGuardar(Request $q, int $id, ?int $tarea = null)
    {
        $this->escritura($q); $this->equipo($q,$id);
        $d=$q->validate(['nombre'=>'required|string|max:255','instrucciones'=>'nullable|string|max:10000','frecuencia_dias'=>'nullable|integer|min:1|max:3650','frecuencia_detalle'=>'nullable|string|max:255','fecha_inicial'=>'nullable|date_format:Y-m-d']);
        $d['activa']=$q->boolean('activa');
        DB::transaction(function () use ($q,$id,$tarea,$d) {
            if ($tarea) { $t=DB::table('mantenimiento_tareas')->where('id',$tarea)->where('maquina_id',$id)->lockForUpdate()->first(); abort_unless($t,404); $this->version($q,$t); DB::table('mantenimiento_tareas')->where('id',$tarea)->update($d+['version'=>$t->version+1,'updated_at'=>now()]); }
            else DB::table('mantenimiento_tareas')->insert($d+['maquina_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
        });
        return back()->with('success','Tarea preventiva guardada.');
    }
    public function registrar(Request $q, int $id, int $tarea)
    {
        $this->escritura($q); $this->equipo($q,$id);
        $d=$q->validate(['fecha'=>'required|date_format:Y-m-d|before_or_equal:today','intervencion'=>'required|string|max:10000','repuestos'=>'nullable|string|max:10000','horas'=>'nullable|numeric|min:0|max:999999.99']);
        DB::transaction(function () use ($q,$id,$tarea,$d) {
            $t=DB::table('mantenimiento_tareas')->where('id',$tarea)->where('maquina_id',$id)->lockForUpdate()->first(); abort_unless($t && $t->activa,404); $this->version($q,$t);
            DB::table('mantenimiento_registros')->insert($d+['tarea_id'=>$tarea,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
            // Al registrarlo, la reprogramación manual deja de aplicar: la próxima sale del registro y la frecuencia.
            DB::table('mantenimiento_tareas')->where('id',$tarea)->update(['version'=>$t->version+1,'fecha_programada'=>null,'updated_at'=>now()]);
        });
        // Si durante el preventivo apareció una falla, se sigue directo a registrar la orden de ese equipo.
        if ($q->boolean('falla')) {
            $nombre = DB::table('mantenimiento_tareas')->where('id',$tarea)->value('nombre');
            return redirect()->route('mantenimiento.ordenes.nueva', ['maquina_id'=>$id, 'titulo'=>Str::limit('Falla en preventivo: '.$nombre, 250, '')])
                ->with('success','Preventivo registrado. Ahora describí la falla que encontraste.');
        }
        return back()->with('success','Preventivo registrado. El historial anterior se conserva.');
    }
    public function anularRegistro(Request $q, int $id, int $registro)
    {
        $this->escritura($q); $this->equipo($q,$id); $q->validate(['motivo'=>'required|string|min:3|max:2000']);
        DB::transaction(function () use ($q,$id,$registro) {
            $r=DB::table('mantenimiento_registros')->where('id',$registro)->first(); abort_unless($r,404);
            $t=DB::table('mantenimiento_tareas')->where('id',$r->tarea_id)->where('maquina_id',$id)->lockForUpdate()->first(); abort_unless($t,404);
            DB::table('mantenimiento_registros')->where('id',$registro)->whereNull('anulado_en')->update(['anulado_en'=>now(),'anulado_por'=>$q->user()->id,'motivo_anulacion'=>$q->motivo,'updated_at'=>now()]);
            DB::table('mantenimiento_tareas')->where('id',$t->id)->update(['version'=>$t->version+1,'updated_at'=>now()]);
        });
        return back()->with('success','Registro anulado. Se conserva para consulta y se recalcula la próxima fecha.');
    }
    public function calendario(Request $q)
    {
        $q->validate(['mes'=>'nullable|date_format:Y-m']); $mes=CarbonImmutable::parse(($q->input('mes') ?: today()->format('Y-m')).'-01');
        $eventos=$this->tareas($q)->filter(fn ($t) => $t->prevision['fecha'] && substr($t->prevision['fecha'],0,7)===$mes->format('Y-m'))->groupBy(fn ($t) => $t->prevision['fecha']);
        $ordenes=DB::table('mantenimiento_ordenes')->where('company_id',$this->empresa($q))->whereIn('estado',['pendiente','en_proceso'])->whereBetween('fecha_compromiso',[$mes->toDateString(),$mes->endOfMonth()->toDateString()])->get()->groupBy('fecha_compromiso');
        return view('mantenimiento.calendario',compact('mes','eventos','ordenes')+['editarMant'=>$this->puedeEditar($q)]);
    }
    // "Mis tareas": lo que le toca a quien entra. Órdenes asignadas a él; para Mantenimiento, además,
    // los preventivos vencidos o de esta semana (los ve todo el sector) y lo que espera una decisión.
    public function misTareas(Request $q)
    {
        $e = $this->empresa($q); $yo = (int) $q->user()->id; $hoy = today()->toDateString(); $editar = $this->puedeEditar($q);
        $peso = ['alta'=>0, 'media'=>1, 'baja'=>2];
        $misOrdenes = DB::table('mantenimiento_ordenes as o')->leftJoin('mantenimiento_maquinas as m','m.id','=','o.maquina_id')
            ->where('o.company_id', $e)->where('o.responsable_id', $yo)->whereIn('o.estado', ['pendiente','en_proceso'])
            ->get(['o.*','m.numero','m.nombre as maquina_nombre'])
            ->sortBy(fn ($o) => [($o->fecha_compromiso && $o->fecha_compromiso < $hoy) ? 0 : 1, $peso[$o->prioridad] ?? 3, $o->fecha_compromiso ?: '9999-12-31', $o->id])->values();
        $preventivos = collect(); $sinFecha = 0; $porLiberar = collect(); $sinResponsable = collect(); $sinDecision = collect(); $frenados = collect();
        if ($editar) {
            $tareas = $this->tareas($q);
            $preventivos = $tareas->filter(fn ($t) => in_array($t->prevision['estado'], ['vencida','proxima'], true))
                ->sortBy(fn ($t) => [$t->prevision['fecha'], $t->numero])->values();
            $sinFecha = $tareas->filter(fn ($t) => $t->prevision['estado'] === 'sin_registro')->count();
            $ordenes = DB::table('mantenimiento_ordenes as o')->leftJoin('mantenimiento_maquinas as m','m.id','=','o.maquina_id')->where('o.company_id', $e);
            $porLiberar = (clone $ordenes)->where('o.estado_liberacion','pendiente')->orderBy('o.id')->limit(30)->get(['o.*','m.numero','m.nombre as maquina_nombre']);
            $sinResponsable = (clone $ordenes)->whereIn('o.estado',['pendiente','en_proceso'])->whereNull('o.responsable_id')->orderBy('o.id')->limit(30)->get(['o.*','m.numero','m.nombre as maquina_nombre'])
                ->sortBy(fn ($o) => [$peso[$o->prioridad] ?? 3, $o->id])->values();
            $sinDecision = DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_maquinas as m','m.id','=','x.maquina_id')->where('x.company_id', $e)
                ->where('x.estado','completa')->where('x.decision_pendiente', true)->orderBy('x.id')->limit(30)->get(['x.id','x.fecha','x.user_nombre','m.numero','m.nombre']);
            $frenados = DB::table('mantenimiento_maquinas')->where('company_id', $e)->whereNotNull('bloqueo')->orderBy('bloqueo_desde')->get(['id','numero','nombre','bloqueo','bloqueo_desde','bloqueo_motivo']);
        }
        return view('mantenimiento.mis-tareas', compact('misOrdenes','preventivos','sinFecha','porLiberar','sinResponsable','sinDecision','frenados','editar','hoy')+['editarMant'=>$editar]);
    }
    // Mis órdenes de mantenimiento: para cualquier usuario (grupo Operación). Las asignadas a mí para trabajar
    // y las fallas que avisé, para saber qué pasó con ellas. Solo lectura de la lista; cada orden limita adentro.
    public function misOrdenes(Request $q)
    {
        $e = $this->empresa($q); $yo = (int) $q->user()->id; $hoy = today()->toDateString();
        $peso = ['alta'=>0, 'media'=>1, 'baja'=>2];
        $base = fn () => DB::table('mantenimiento_ordenes as o')->leftJoin('mantenimiento_maquinas as m','m.id','=','o.maquina_id')->where('o.company_id', $e);
        $asignadas = $base()->where('o.responsable_id', $yo)->whereIn('o.estado', ['pendiente','en_proceso'])
            ->get(['o.*','m.numero','m.nombre as maquina_nombre'])
            ->sortBy(fn ($o) => [($o->fecha_compromiso && $o->fecha_compromiso < $hoy) ? 0 : 1, $peso[$o->prioridad] ?? 3, $o->fecha_compromiso ?: '9999-12-31', $o->id])->values();
        // Avisadas por mí: las abiertas y las cerradas de los últimos 60 días (las más nuevas primero).
        $desde = today()->subDays(60)->toDateString();
        $avisadas = $base()->where('o.autor_id', $yo)
            ->where(fn ($c) => $c->whereIn('o.estado', ['pendiente','en_proceso'])->orWhere('o.estado_liberacion', 'pendiente')
                ->orWhereDate('o.updated_at', '>=', $desde))
            ->orderByDesc('o.created_at')->orderByDesc('o.id')->limit(50)->get(['o.*','m.numero','m.nombre as maquina_nombre']);
        $editarMant = $this->puedeEditar($q);
        return view('mantenimiento.mis-ordenes', compact('asignadas','avisadas','hoy','editarMant'));
    }

    // Indicadores (ISO 9001, 9.1): todo sale de datos cargados; lo que no está, se cuenta como "sin dato".
    public const PERIODOS_INDICADORES = ['30' => 'Últimos 30 días', '90' => 'Últimos 90 días', '365' => 'Último año', 'todo' => 'Todo el historial'];
    public function indicadores(Request $q)
    {
        $e = $this->empresa($q);
        $q->validate(['periodo' => ['nullable', Rule::in(array_keys(self::PERIODOS_INDICADORES))]]);
        $periodo = (string) $q->input('periodo', '90');
        $hoy = CarbonImmutable::today(); $ahora = CarbonImmutable::now();
        $desde = $periodo === 'todo' ? null : $hoy->subDays((int) $periodo - 1);
        $enPeriodo = fn (?string $f) => $f && (!$desde || $f >= $desde->toDateString());
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->get(['id', 'numero', 'nombre'])->keyBy('id');
        $nombre = fn ($id) => $id && isset($maquinas[$id]) ? $maquinas[$id]->numero.' · '.$maquinas[$id]->nombre : 'General de planta';

        // Preventivos: estado de hoy.
        $tareas = $this->tareas($q);
        $prev = ['al_dia' => 0, 'proxima' => 0, 'vencida' => 0, 'sin_fecha' => 0];
        foreach ($tareas as $t) { $s = $t->prevision['estado']; $prev[isset($prev[$s]) ? $s : 'sin_fecha']++; }
        $conFecha = $prev['al_dia'] + $prev['proxima'] + $prev['vencida'];
        $prevAlDia = $conFecha ? (int) round(($prev['al_dia'] + $prev['proxima']) * 100 / $conFecha) : null;
        $registros = DB::table('mantenimiento_registros as r')->join('mantenimiento_tareas as t', 't.id', '=', 'r.tarea_id')->join('mantenimiento_maquinas as m', 'm.id', '=', 't.maquina_id')
            ->where('m.company_id', $e)->whereNull('r.anulado_en')->when($desde, fn ($b) => $b->where('r.fecha', '>=', $desde->toDateString()))->get(['r.horas']);

        // Órdenes. Fecha de la orden = la más temprana entre el alta y el inicio (las importadas traen su fecha real en fecha_inicio).
        $ordenes = DB::table('mantenimiento_ordenes')->where('company_id', $e)->get();
        foreach ($ordenes as $o) { $alta = substr((string) $o->created_at, 0, 10); $o->fecha = $o->fecha_inicio && $o->fecha_inicio < $alta ? $o->fecha_inicio : $alta; }
        $abiertas = $ordenes->whereIn('estado', ['pendiente', 'en_proceso']);
        $vencidas = $abiertas->filter(fn ($o) => $o->fecha_compromiso && $o->fecha_compromiso < $hoy->toDateString())->count();
        $creadas = $ordenes->filter(fn ($o) => $o->estado !== 'anulada' && $enPeriodo($o->fecha));
        $cerradas = $ordenes->filter(fn ($o) => $o->estado === 'finalizada' && $enPeriodo($o->fecha_fin));
        // Días de cierre solo para órdenes registradas en la app antes de cerrarse (las importadas no tienen ese dato).
        $dias = $cerradas->filter(fn ($o) => substr((string) $o->created_at, 0, 10) <= $o->fecha_fin)
            ->map(fn ($o) => CarbonImmutable::parse(substr((string) $o->created_at, 0, 10))->diffInDays(CarbonImmutable::parse($o->fecha_fin)));
        $cierre = ['promedio' => $dias->isEmpty() ? null : round($dias->avg(), 1), 'n' => $dias->count()];

        // Parada: horas dentro del período (una parada abierta cuenta hasta ahora).
        $parada = []; $paradaTotal = 0.0;
        foreach ($ordenes->filter(fn ($o) => $o->equipo_parado && $o->parada_inicio && $o->estado !== 'anulada') as $o) {
            $ini = CarbonImmutable::parse($o->parada_inicio); $fin = $o->parada_fin ? CarbonImmutable::parse($o->parada_fin) : $ahora;
            if ($desde && $ini->lt($desde)) $ini = $desde;
            if ($fin->lte($ini)) continue;
            $h = $ini->diffInMinutes($fin) / 60; $paradaTotal += $h;
            $parada[$o->maquina_id ?? 0] = ($parada[$o->maquina_id ?? 0] ?? 0) + $h;
        }
        arsort($parada);
        $parada = collect($parada)->map(fn ($h, $id) => ['nombre' => $nombre($id), 'valor' => round($h, 1), 'url' => $id ? route('mantenimiento.maquinas.ver', $id) : null])->values()->take(10);
        $paradaSinDato = $cerradas->filter(fn ($o) => $o->equipo_parado === null)->count();

        // Causas de las órdenes cerradas en el período.
        $causas = $cerradas->groupBy(fn ($o) => $o->causa_categoria ?: 'sin_dato')->map->count()->sortDesc()
            ->map(fn ($n, $k) => ['nombre' => $k === 'sin_dato' ? 'Sin dato (cerradas antes de pedir la causa)' : (self::CAUSAS[$k] ?? $k), 'valor' => $n, 'sinDato' => $k === 'sin_dato'])->values();

        // Equipos con más órdenes en el período (fallas repetidas).
        $porEquipo = $creadas->whereNotNull('maquina_id')->groupBy('maquina_id')->map->count()->sortDesc()->take(10)
            ->map(fn ($n, $id) => ['nombre' => $nombre($id), 'valor' => $n, 'url' => route('mantenimiento.maquinas.ver', $id)])->values();

        // Horas-hombre: intervenciones en órdenes + preventivos registrados.
        $hhOrdenes = (float) DB::table('mantenimiento_movimientos as v')->join('mantenimiento_ordenes as o', 'o.id', '=', 'v.orden_id')->where('o.company_id', $e)
            ->when($desde, fn ($b) => $b->where('v.fecha', '>=', $desde->toDateString()))->sum('v.horas');
        $hhPreventivos = (float) $registros->sum('horas');

        // Repuestos más usados.
        $repuestos = DB::table('mantenimiento_orden_repuestos as r')->join('mantenimiento_ordenes as o', 'o.id', '=', 'r.orden_id')->where('o.company_id', $e)->whereNull('r.anulado_en')
            ->when($desde, fn ($b) => $b->where('r.fecha', '>=', $desde->toDateString()))->get(['r.descripcion', 'r.cantidad', 'r.unidad', 'r.orden_id'])
            ->groupBy(fn ($r) => Str::lower(trim($r->descripcion)).'|'.$r->unidad)
            ->map(fn ($g) => ['nombre' => $g->first()->descripcion, 'cantidad' => (float) $g->sum('cantidad'), 'unidad' => self::UNIDADES[$g->first()->unidad] ?? $g->first()->unidad, 'ordenes' => $g->pluck('orden_id')->unique()->count()])
            ->sortByDesc('ordenes')->values()->take(8);

        // Controles firmados.
        $controles = DB::table('mantenimiento_ejecuciones as x')->where('x.company_id', $e)->where('x.estado', 'completa')
            ->when($desde, fn ($b) => $b->where('x.fecha', '>=', $desde->toDateString()))
            ->selectRaw("count(*) as total, sum(case when exists (select 1 from mantenimiento_ejecucion_respuestas r where r.ejecucion_id = x.id and r.respuesta = 'no_ok') then 1 else 0 end) as con_falla")->first();
        $frenados = DB::table('mantenimiento_maquinas')->where('company_id', $e)->whereNotNull('bloqueo')->count();

        return view('mantenimiento.indicadores', [
            'periodo' => $periodo, 'periodos' => self::PERIODOS_INDICADORES, 'desde' => $desde, 'hoy' => $hoy,
            'prev' => $prev, 'prevAlDia' => $prevAlDia, 'prevRegistrados' => $registros->count(),
            'abiertas' => $abiertas->count(), 'vencidas' => $vencidas, 'porLiberar' => $ordenes->where('estado_liberacion', 'pendiente')->count(),
            'creadas' => $creadas->count(), 'cerradas' => $cerradas->count(), 'cierre' => $cierre,
            'parada' => $parada, 'paradaTotal' => round($paradaTotal, 1), 'paradaSinDato' => $paradaSinDato,
            'causas' => $causas, 'porEquipo' => $porEquipo, 'hhOrdenes' => round($hhOrdenes, 1), 'hhPreventivos' => round($hhPreventivos, 1),
            'repuestos' => $repuestos, 'controles' => $controles, 'frenados' => $frenados, 'editarMant' => $this->puedeEditar($q),
        ]);
    }
    // Cronograma mensual: equipos en filas, días en columnas. Preventivos hechos, pendientes y previstos,
    // compromisos de órdenes y días con el equipo parado.
    public function cronograma(Request $q)
    {
        $e = $this->empresa($q);
        $q->validate(['mes' => 'nullable|date_format:Y-m', 'tipo' => 'nullable|string|max:20', 'buscar' => 'nullable|string|max:100']);
        $mes = CarbonImmutable::parse(($q->input('mes') ?: today()->format('Y-m')).'-01');
        $ini = $mes->toDateString(); $fin = $mes->endOfMonth()->toDateString(); $hoy = today()->toDateString();
        $dias = collect(range(1, $mes->daysInMonth))->map(fn ($d) => $mes->setDay($d));
        $noLaborables = [];
        foreach (DB::table('calendario_no_laboral')->where('activo', true)->where('desde', '<=', $fin)->where('hasta', '>=', $ini)->get() as $c)
            for ($d = CarbonImmutable::parse(max($c->desde, $ini)); $d->toDateString() <= min($c->hasta, $fin); $d = $d->addDay()) $noLaborables[$d->toDateString()] = $c->motivo;

        $celdas = []; $atrasados = []; // [maquina_id][fecha][] = item
        $agregar = function ($m, $f, $item) use (&$celdas) { $celdas[$m][$f][] = $item; };
        $tareas = $this->tareas($q)->keyBy('id');
        foreach ($tareas as $t) {
            $f = $t->prevision['fecha'];
            if (!$f) continue;
            $base = ['tipo' => 'prev', 'id' => $t->id, 'nombre' => $t->nombre, 'version' => $t->version, 'fecha' => $f, 'reprogramada' => (bool) ($t->fecha_programada ?? null)];
            if ($f >= $ini && $f <= $fin) $agregar($t->maquina_id, $f, $base + ['estado' => $t->prevision['estado'], 'mover' => true]);
            elseif ($f < $ini && $t->prevision['estado'] === 'vencida' && $fin >= $hoy) $atrasados[$t->maquina_id][] = $base + ['estado' => 'vencida', 'mover' => true];
            // Las vueltas siguientes dentro del mes, según la frecuencia (previstas, no se mueven). Si está atrasado no se proyecta:
            // la próxima depende de cuándo se haga.
            if ($t->frecuencia_dias && $t->prevision['estado'] !== 'vencida') for ($p = CarbonImmutable::parse($f)->addDays($t->frecuencia_dias); $p->toDateString() <= $fin; $p = $p->addDays($t->frecuencia_dias))
                if ($p->toDateString() >= $ini) $agregar($t->maquina_id, $p->toDateString(), ['tipo' => 'prev', 'id' => $t->id, 'nombre' => $t->nombre, 'estado' => 'prevista', 'mover' => false]);
        }
        $hechos = DB::table('mantenimiento_registros as r')->join('mantenimiento_tareas as t', 't.id', '=', 'r.tarea_id')->join('mantenimiento_maquinas as m', 'm.id', '=', 't.maquina_id')
            ->where('m.company_id', $e)->whereNull('r.anulado_en')->whereBetween('r.fecha', [$ini, $fin])->get(['r.fecha', 'r.autor_nombre', 't.id', 't.nombre', 't.maquina_id']);
        foreach ($hechos as $r) $agregar($r->maquina_id, $r->fecha, ['tipo' => 'prev', 'id' => $r->id, 'nombre' => $r->nombre, 'estado' => 'hecha', 'mover' => false, 'quien' => $r->autor_nombre]);
        $ordenes = DB::table('mantenimiento_ordenes')->where('company_id', $e)->whereIn('estado', ['pendiente', 'en_proceso'])->whereBetween('fecha_compromiso', [$ini, $fin])->get(['id', 'titulo', 'maquina_id', 'fecha_compromiso', 'prioridad']);
        foreach ($ordenes as $o) $agregar($o->maquina_id ?? 0, $o->fecha_compromiso, ['tipo' => 'orden', 'id' => $o->id, 'nombre' => $o->titulo, 'estado' => $o->fecha_compromiso < $hoy ? 'vencida' : $o->prioridad, 'mover' => false]);
        $paradas = [];
        foreach (DB::table('mantenimiento_ordenes')->where('company_id', $e)->where('equipo_parado', true)->whereNotNull('parada_inicio')->where('estado', '!=', 'anulada')
            ->where('parada_inicio', '<=', $fin.' 23:59:59')->where(fn ($b) => $b->whereNull('parada_fin')->orWhere('parada_fin', '>=', $ini))->get(['maquina_id', 'parada_inicio', 'parada_fin']) as $o) {
            $hasta = min($o->parada_fin ? substr($o->parada_fin, 0, 10) : $hoy, $fin);
            for ($d = CarbonImmutable::parse(max(substr($o->parada_inicio, 0, 10), $ini)); $d->toDateString() <= $hasta; $d = $d->addDay()) $paradas[$o->maquina_id ?? 0][$d->toDateString()] = true;
        }

        $tipos = DB::table('mantenimiento_tipos_maquina')->where('company_id', $e)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        $conActividad = array_keys($celdas + $atrasados + $paradas);
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')->whereIn('id', $conActividad)
            ->when($q->input('tipo') === 'sin', fn ($b) => $b->whereNull('tipo_maquina_id'))
            ->when($q->filled('tipo') && $q->input('tipo') !== 'sin', fn ($b) => $b->where('tipo_maquina_id', (int) $q->input('tipo')))
            ->when($q->filled('buscar'), fn ($b) => $b->where(fn ($w) => $w->where('numero', 'like', '%'.trim($q->input('buscar')).'%')->orWhere('nombre', 'like', '%'.trim($q->input('buscar')).'%')))
            ->orderByRaw('LENGTH(numero), numero')->get(['id', 'numero', 'nombre', 'bloqueo']);
        if (in_array(0, $conActividad, true) && !$q->filled('tipo') && !$q->filled('buscar')) $maquinas->push((object) ['id' => 0, 'numero' => '', 'nombre' => 'General de planta', 'bloqueo' => null]);
        // Carga por día: preventivos pendientes y órdenes con compromiso, de los equipos que se muestran.
        $carga = [];
        foreach ($maquinas as $m) foreach ($celdas[$m->id] ?? [] as $f => $items) { $n = collect($items)->whereNotIn('estado', ['hecha', 'prevista'])->count(); if ($n) $carga[$f] = ($carga[$f] ?? 0) + $n; }
        return view('mantenimiento.cronograma', compact('mes', 'dias', 'noLaborables', 'celdas', 'atrasados', 'paradas', 'maquinas', 'tipos', 'carga', 'hoy') + ['editar' => $this->puedeEditar($q), 'editarMant' => $this->puedeEditar($q)]);
    }

    // Reprogramar la próxima vez de un preventivo, con motivo. Queda en el historial.
    public function tareaMover(Request $q, int $tarea)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate(['fecha' => 'required|date_format:Y-m-d|after_or_equal:today', 'motivo' => 'required|string|min:5|max:1000', 'version' => 'required|integer', 'mes' => 'nullable|date_format:Y-m'],
            ['fecha.after_or_equal' => 'La nueva fecha tiene que ser hoy o más adelante.', 'motivo.required' => 'Escribí el motivo del cambio.', 'motivo.min' => 'El motivo tiene que tener al menos 5 letras.']);
        $texto = DB::transaction(function () use ($q, $e, $tarea, $d) {
            $t = DB::table('mantenimiento_tareas as t')->join('mantenimiento_maquinas as m', 'm.id', '=', 't.maquina_id')->where('t.id', $tarea)->where('m.company_id', $e)->where('t.activa', true)->lockForUpdate()->first(['t.*', 'm.numero']);
            abort_unless($t, 404); $this->version($q, $t);
            $ultima = DB::table('mantenimiento_registros')->where('tarea_id', $t->id)->whereNull('anulado_en')->max('fecha');
            $antes = Estado::calcular($ultima, $t->frecuencia_dias, $t->fecha_inicial, null, $t->fecha_programada)['fecha'];
            if ($antes === $d['fecha']) throw ValidationException::withMessages(['fecha' => 'Es la misma fecha que ya tiene.']);
            DB::table('mantenimiento_tareas')->where('id', $t->id)->update(['fecha_programada' => $d['fecha'], 'version' => $t->version + 1, 'updated_at' => now()]);
            $de = $antes ? CarbonImmutable::parse($antes)->format('d/m/Y') : 'sin fecha'; $a = CarbonImmutable::parse($d['fecha'])->format('d/m/Y');
            DB::table('mantenimiento_historial')->insert(['company_id' => $e, 'entidad' => 'tarea', 'entidad_id' => $t->id, 'accion' => 'reprogramada', 'detalle' => "De $de a $a. Motivo: ".trim($d['motivo']), 'user_id' => $q->user()->id, 'user_nombre' => $q->user()->name, 'created_at' => now()]);
            return "«{$t->nombre}» ({$t->numero}) pasó del $de al $a.";
        });
        return redirect()->route('mantenimiento.cronograma', array_filter(['mes' => $d['mes'] ?? substr($d['fecha'], 0, 7), 'tipo' => $q->input('tipo'), 'buscar' => $q->input('buscar')]))->with('success', $texto);
    }
    public function ordenes(Request $q)
    {
        $this->empresa($q); $base=DB::table('mantenimiento_ordenes')->where('company_id',$this->empresa($q));
        $porLiberar=(clone $base)->where('estado_liberacion','pendiente')->count();
        $conteos=(clone $base)->select('estado',DB::raw('COUNT(*) as total'))->groupBy('estado')->pluck('total','estado');
        $abiertas=(clone $base)->whereIn('estado',['pendiente','en_proceso']);
        $prioridades=(clone $abiertas)->select('prioridad',DB::raw('COUNT(*) as total'))->groupBy('prioridad')->pluck('total','prioridad');
        $vencidas=(clone $abiertas)->whereDate('fecha_compromiso','<',today())->count();
        $evolucion=[];
        for ($i=5; $i>=0; $i--) {
            $mes=today()->startOfMonth()->subMonths($i); $fin=$mes->copy()->addMonth();
            $evolucion[]=['mes'=>$mes->format('m/Y'),
                'creadas'=>(clone $base)->where('created_at','>=',$mes)->where('created_at','<',$fin)->count(),
                'finalizadas'=>(clone $base)->where('estado','finalizada')->where('fecha_fin','>=',$mes->toDateString())->where('fecha_fin','<',$fin->toDateString())->count()];
        }
        $ordenes=$base->when($q->filled('estado'),fn ($b) => $b->when($q->estado !== 'todas',fn ($b) => $b->where('estado',$q->estado)),fn ($b) => $b->where(fn ($b) => $b->whereIn('estado',['pendiente','en_proceso'])->orWhere('estado_liberacion','pendiente')))->when($q->filled('buscar'),fn ($b) => $b->where(function ($b) use ($q) { $b->where('titulo','like','%'.$q->buscar.'%')->orWhere('id',$q->buscar); }))->orderByDesc('id')->paginate(25)->withQueryString();
        return view('mantenimiento.ordenes',compact('ordenes','conteos','prioridades','vencidas','evolucion','porLiberar')+['editarMant'=>$this->puedeEditar($q)]);
    }
    public function ordenForm(Request $q)
    {
        $maquinas=$this->maquinas($q)->where('estado','activa')->orderBy('numero')->get(); $usuarios=$this->responsables($q);
        return view('mantenimiento.orden-form',compact('maquinas','usuarios')+['editarMant'=>$this->puedeEditar($q)]);
    }
    public function ordenCrear(Request $q)
    {
        $this->validarFotos($q);
        $empresa=$this->empresa($q);
        $d=$q->validate(['maquina_id'=>'nullable|integer','titulo'=>'required|string|max:255','descripcion'=>'required|string|max:10000','prioridad'=>['required',Rule::in(['alta','media','baja'])],'tipo'=>['nullable',Rule::in(array_keys(self::TIPOS_ORDEN))],'responsable_id'=>'nullable|integer','fecha_compromiso'=>'nullable|date_format:Y-m-d']);
        $d['tipo']=$d['tipo'] ?? 'correctiva';
        if (!empty($d['maquina_id'])) $this->equipo($q,(int)$d['maquina_id']); else $d['maquina_id']=null;
        $u=$this->responsable($q); $d['responsable_id']=$u?->id; $d['responsable_nombre']=$u?->name;
        $id=DB::transaction(function () use ($q,$d,$empresa) {
            $id=DB::table('mantenimiento_ordenes')->insertGetId($d+['company_id'=>$empresa,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
            $this->movimiento($q,$id,'creada',$d['descripcion'],today()->toDateString()); return $id;
        });
        $this->guardarFotos($q,$id,'inicio');
        $copia=self::avisarAutor($this->buscarOrden($q,$id),'recibido');
        return $this->avisar($q,$id,redirect()->route('mantenimiento.ordenes.ver',$id)->with('success','Hallazgo registrado como orden de trabajo.'.($copia ? ' Te enviamos una copia por correo.' : '')),false);
    }
    private function buscarOrden(Request $q, int $id, bool $lock=false)
    {
        $b=DB::table('mantenimiento_ordenes')->where('company_id',$this->empresa($q))->where('id',$id); $o=($lock ? $b->lockForUpdate() : $b)->first(); abort_unless($o,404); return $o;
    }
    public function orden(Request $q, int $id)
    {
        $o=$this->buscarOrden($q,$id); $m=$o->maquina_id ? $this->equipo($q,$o->maquina_id) : null; $gestionar=$this->puedeEditar($q); $editar=$gestionar || (int)$o->responsable_id===(int)$q->user()->id; $usuarios=$this->responsables($q);
        [$movimientos,$fotos,$repuestos,$servicios]=$this->detalleOrden($id);
        $horasHombre=$movimientos->sum(fn ($v) => (float) $v->horas); $paradaHoras=self::horasParada($o);
        $trabajar=$editar && $o->estado!=='anulada' && $o->estado_liberacion!=='liberada';
        $proveedores=$trabajar && \Illuminate\Support\Facades\Schema::hasTable('mantenimiento_orden_servicios') ? DB::table('proveedores')->where('activo',true)->orderBy('nombre')->get(['id','nombre','rubro']) : null;
        return view('mantenimiento.orden',compact('o','m','editar','gestionar','usuarios','movimientos','fotos','repuestos','servicios','proveedores','horasHombre','paradaHoras','trabajar'));
    }
    private function detalleOrden(int $id): array
    {
        return [DB::table('mantenimiento_movimientos')->where('orden_id',$id)->orderByDesc('id')->get(),
            DB::table('mantenimiento_fotos')->where('orden_id',$id)->orderBy('id')->get(),
            DB::table('mantenimiento_orden_repuestos')->where('orden_id',$id)->orderBy('id')->get(),
            // La tabla de servicios llega con el paquete de proveedores; si todavía no está, la orden se ve igual.
            \Illuminate\Support\Facades\Schema::hasTable('mantenimiento_orden_servicios') ? DB::table('mantenimiento_orden_servicios')->where('orden_id',$id)->orderBy('id')->get() : collect()];
    }
    public function ordenInforme(Request $q, int $id)
    {
        $o=$this->buscarOrden($q,$id); $m=$o->maquina_id ? $this->equipo($q,$o->maquina_id) : null;
        [$movimientos,,$repuestos,$servicios]=$this->detalleOrden($id);
        $horasHombre=$movimientos->sum(fn ($v) => (float) $v->horas); $paradaHoras=self::horasParada($o);
        return view('mantenimiento.orden-informe',compact('o','m','movimientos','repuestos','servicios','horasHombre','paradaHoras'));
    }
    /** Trabajan la orden el supervisor o su responsable, mientras siga abierta o esperando liberación. */
    private function ordenParaTrabajar(Request $q, int $id, bool $lock=false)
    {
        $o=$this->buscarOrden($q,$id,$lock);
        abort_unless($this->puedeEditar($q) || (int)$o->responsable_id===(int)$q->user()->id,403);
        if ($o->estado==='anulada' || $o->estado_liberacion==='liberada') throw ValidationException::withMessages(['accion'=>'La orden está cerrada. Reabrila para modificarla.']);
        return $o;
    }
    public function ordenParada(Request $q, int $id)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['version'=>'required','equipo_parado'=>'required|boolean','parada_inicio'=>'exclude_unless:equipo_parado,1|required|date_format:Y-m-d\TH:i|before_or_equal:now','parada_fin'=>'exclude_unless:equipo_parado,1|nullable|date_format:Y-m-d\TH:i|after_or_equal:parada_inicio|before_or_equal:now','detalle'=>'nullable|string|max:2000'],
            ['parada_inicio.required'=>'Indicá desde cuándo está parado el equipo.','parada_fin.after_or_equal'=>'El fin de la parada no puede ser anterior al inicio.','before_or_equal'=>'No se pueden cargar fechas futuras.']);
        DB::transaction(function () use ($q,$id,$d) {
            $o=$this->ordenParaTrabajar($q,$id,true); $this->version($q,$o);
            $parado=(bool)$d['equipo_parado'];
            $c=['equipo_parado'=>$parado,'parada_inicio'=>$parado ? str_replace('T',' ',$d['parada_inicio']).':00' : null,'parada_fin'=>$parado && !empty($d['parada_fin']) ? str_replace('T',' ',$d['parada_fin']).':00' : null];
            DB::table('mantenimiento_ordenes')->where('id',$id)->update($c+['version'=>$o->version+1,'updated_at'=>now()]);
            $texto=$parado ? 'Equipo parado desde '.substr($c['parada_inicio'],0,16).($c['parada_fin'] ? ' hasta '.substr($c['parada_fin'],0,16).' ('.self::horasParada((object)$c).' h)' : ' (sigue parado)') : 'El equipo no quedó parado.';
            $this->movimiento($q,$id,'parada',$texto.(!empty($d['detalle']) ? "\n".$d['detalle'] : ''),today()->toDateString());
        });
        return back()->with('success','Parada del equipo guardada.');
    }
    public function ordenRepuesto(Request $q, int $id)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['codigo'=>'nullable|string|max:60','descripcion'=>'required|string|max:255','cantidad'=>'required|numeric|min:0.01|max:99999999','unidad'=>['required',Rule::in(array_keys(self::UNIDADES))],'fecha'=>'required|date_format:Y-m-d|before_or_equal:today'],
            ['descripcion.required'=>'Indicá qué repuesto se usó.','cantidad.min'=>'La cantidad tiene que ser mayor que cero.']);
        DB::transaction(function () use ($q,$id,$d) {
            $this->ordenParaTrabajar($q,$id,true);
            DB::table('mantenimiento_orden_repuestos')->insert($d+['orden_id'=>$id,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
            $this->movimiento($q,$id,'repuesto','Repuesto: '.rtrim(rtrim(number_format((float)$d['cantidad'],2,',',''),'0'),',').' '.$d['unidad'].' · '.$d['descripcion'].(!empty($d['codigo']) ? ' (código '.$d['codigo'].')' : ''),$d['fecha']);
        });
        return back()->with('success','Repuesto agregado.');
    }
    public function ordenRepuestoQuitar(Request $q, int $id, int $repuesto)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['motivo'=>'required|string|min:3|max:2000'],['motivo.required'=>'Escribí por qué se quita el repuesto.']);
        DB::transaction(function () use ($q,$id,$repuesto,$d) {
            $this->ordenParaTrabajar($q,$id,true);
            $r=DB::table('mantenimiento_orden_repuestos')->where('orden_id',$id)->where('id',$repuesto)->whereNull('anulado_en')->lockForUpdate()->first(); abort_unless($r,404);
            DB::table('mantenimiento_orden_repuestos')->where('id',$repuesto)->update(['anulado_en'=>now(),'anulado_nombre'=>$q->user()->name,'anulado_motivo'=>$d['motivo'],'updated_at'=>now()]);
            $this->movimiento($q,$id,'repuesto_quitado','Se quitó el repuesto «'.$r->descripcion.'». Motivo: '.$d['motivo'],today()->toDateString());
        });
        return back()->with('success','Repuesto quitado. Queda en el historial.');
    }
    // Servicio de un proveedor externo dentro de la orden. Sin costo por ahora; el informe del proveedor queda adjunto.
    public function ordenServicio(Request $q, int $id)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['proveedor_id'=>'required|integer','trabajo'=>'required|string|min:3|max:5000','remito'=>'nullable|string|max:60','fecha'=>'required|date_format:Y-m-d|before_or_equal:today',
            'archivo'=>'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:20480','fuera_planta'=>'nullable|boolean',
            'salio_el'=>'exclude_unless:fuera_planta,1|required|date_format:Y-m-d|before_or_equal:today','volvio_el'=>'exclude_unless:fuera_planta,1|nullable|date_format:Y-m-d|after_or_equal:salio_el|before_or_equal:today'],
            ['proveedor_id.required'=>'Elegí el proveedor.','trabajo.required'=>'Escribí qué hizo el proveedor.','salio_el.required'=>'Indicá cuándo salió el equipo o la pieza.',
             'volvio_el.after_or_equal'=>'La vuelta no puede ser anterior a la salida.','before_or_equal'=>'No se pueden cargar fechas futuras.']);
        $p=DB::table('proveedores')->where('id',$d['proveedor_id'])->where('activo',true)->first();
        if (!$p) throw ValidationException::withMessages(['proveedor_id'=>'Elegí un proveedor activo de la lista.']);
        $ruta=null;
        if ($q->hasFile('archivo')) { $ruta=$q->file('archivo')->store('mantenimiento/servicios','local'); abort_unless($ruta,500,'No se pudo guardar el archivo.'); }
        try {
            DB::transaction(function () use ($q,$id,$d,$p,$ruta) {
                $this->ordenParaTrabajar($q,$id,true);
                DB::table('mantenimiento_orden_servicios')->insert(['orden_id'=>$id,'proveedor_id'=>$p->id,'proveedor_nombre'=>$p->nombre,'trabajo'=>$d['trabajo'],'remito'=>$d['remito']??null,
                    'archivo_ruta'=>$ruta,'archivo_nombre'=>$ruta ? mb_substr($q->file('archivo')->getClientOriginalName(),0,255) : null,'fecha'=>$d['fecha'],
                    'salio_el'=>$d['salio_el']??null,'volvio_el'=>$d['volvio_el']??null,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
                $fuera=!empty($d['salio_el']) ? ' Fuera de planta desde el '.CarbonImmutable::parse($d['salio_el'])->format('d/m/Y').(!empty($d['volvio_el']) ? ' hasta el '.CarbonImmutable::parse($d['volvio_el'])->format('d/m/Y') : ' (todavía no volvió)').'.' : '';
                $this->movimiento($q,$id,'servicio_externo','Servicio de '.$p->nombre.': '.$d['trabajo'].(!empty($d['remito']) ? ' · Remito/informe '.$d['remito'] : '').'.'.$fuera,$d['fecha']);
            });
        } catch (\Throwable $e) {
            if ($ruta) Storage::disk('local')->delete($ruta);
            throw $e;
        }
        return back()->with('success','Servicio del proveedor agregado a la orden.');
    }
    public function ordenServicioVuelta(Request $q, int $id, int $servicio)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['volvio_el'=>'required|date_format:Y-m-d|before_or_equal:today'],['volvio_el.required'=>'Indicá cuándo volvió.','before_or_equal'=>'No se pueden cargar fechas futuras.']);
        DB::transaction(function () use ($q,$id,$servicio,$d) {
            $this->ordenParaTrabajar($q,$id,true);
            $s=DB::table('mantenimiento_orden_servicios')->where('orden_id',$id)->where('id',$servicio)->whereNull('anulado_en')->whereNotNull('salio_el')->whereNull('volvio_el')->lockForUpdate()->first(); abort_unless($s,404);
            if ($d['volvio_el'] < $s->salio_el) throw ValidationException::withMessages(['volvio_el'=>'La vuelta no puede ser anterior a la salida ('.CarbonImmutable::parse($s->salio_el)->format('d/m/Y').').']);
            DB::table('mantenimiento_orden_servicios')->where('id',$s->id)->update(['volvio_el'=>$d['volvio_el'],'updated_at'=>now()]);
            $this->movimiento($q,$id,'servicio_vuelta','Volvió de '.$s->proveedor_nombre.' el '.CarbonImmutable::parse($d['volvio_el'])->format('d/m/Y').' ('.(CarbonImmutable::parse($s->salio_el)->diffInDays(CarbonImmutable::parse($d['volvio_el']))).' días fuera de planta).',$d['volvio_el']);
        });
        return back()->with('success','Vuelta registrada.');
    }
    public function ordenServicioQuitar(Request $q, int $id, int $servicio)
    {
        $this->ordenParaTrabajar($q,$id);
        $d=$q->validate(['motivo'=>'required|string|min:3|max:2000'],['motivo.required'=>'Escribí por qué se quita el servicio.']);
        DB::transaction(function () use ($q,$id,$servicio,$d) {
            $this->ordenParaTrabajar($q,$id,true);
            $s=DB::table('mantenimiento_orden_servicios')->where('orden_id',$id)->where('id',$servicio)->whereNull('anulado_en')->lockForUpdate()->first(); abort_unless($s,404);
            DB::table('mantenimiento_orden_servicios')->where('id',$s->id)->update(['anulado_en'=>now(),'anulado_nombre'=>$q->user()->name,'anulado_motivo'=>$d['motivo'],'updated_at'=>now()]);
            $this->movimiento($q,$id,'servicio_quitado','Se quitó el servicio de '.$s->proveedor_nombre.'. Motivo: '.$d['motivo'],today()->toDateString());
        });
        return back()->with('success','Servicio quitado. Queda en el historial.');
    }
    public function ordenServicioArchivo(Request $q, int $id, int $servicio)
    {
        $this->buscarOrden($q,$id);
        $s=DB::table('mantenimiento_orden_servicios')->where('orden_id',$id)->where('id',$servicio)->first();
        abort_unless($s && $s->archivo_ruta && Storage::disk('local')->exists($s->archivo_ruta),404);
        return Storage::disk('local')->response($s->archivo_ruta,$s->archivo_nombre,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    private function movimiento(Request $q, int $id, string $accion, string $detalle, string $fecha, array $extra=[]): void
    {
        DB::table('mantenimiento_movimientos')->insert($extra+['orden_id'=>$id,'accion'=>$accion,'detalle'=>$detalle,'fecha'=>$fecha,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function ordenActualizar(Request $q, int $id)
    {
        $orden=$this->buscarOrden($q,$id); $gestionar=$this->puedeEditar($q);
        abort_unless($gestionar || ((int)$orden->responsable_id===(int)$q->user()->id && in_array($q->accion,['nota','iniciar','finalizar'])),403);
        $this->validarFotos($q);
        $d=$q->validate(['accion'=>['required',Rule::in(['editar','planificar','iniciar','finalizar','anular','reabrir','nota','liberar','rechazar'])],'detalle'=>'required|string|min:3|max:10000','fecha'=>'required|date_format:Y-m-d|before_or_equal:today','repuestos'=>'nullable|string|max:10000','horas'=>'nullable|numeric|min:0|max:999999.99','fecha_compromiso'=>'nullable|date_format:Y-m-d','responsable_id'=>'nullable|integer','prueba_funcionamiento'=>'required_if:accion,liberar,rechazar|nullable|string|max:10000']);
        // Cerrar el trabajo exige la causa; el detalle es el trabajo realizado (la solución).
        $cierre=$d['accion']==='finalizar' ? $q->validate(['causa_categoria'=>['required',Rule::in(array_keys(self::CAUSAS))],'causa_detalle'=>'nullable|string|max:5000','accion_preventiva'=>'nullable|string|max:5000','parada_fin'=>'nullable|date_format:Y-m-d\TH:i|before_or_equal:now'],
            ['causa_categoria.required'=>'Elegí la causa de la falla. Si no se sabe, elegí «Sin determinar».','parada_fin.before_or_equal'=>'El fin de la parada no puede ser una fecha futura.']) : [];
        DB::transaction(function () use ($q,$id,$d,$cierre) {
            $o=$this->buscarOrden($q,$id,true); $this->version($q,$o); $a=$d['accion']; $c=[]; $extraDetalle='';
            if ($a==='editar') {
                if ($o->estado==='anulada') throw ValidationException::withMessages(['accion'=>'Reabrí la orden antes de editarla.']);
                $campos=$q->validate(['titulo'=>'required|string|max:255','descripcion'=>'required|string|max:10000','prioridad'=>['required',Rule::in(['alta','media','baja'])],'tipo'=>['nullable',Rule::in(array_keys(self::TIPOS_ORDEN))]]);
                $c=$campos;
                $this->movimiento($q,$id,'valores_anteriores',json_encode(['titulo'=>$o->titulo,'descripcion'=>$o->descripcion,'prioridad'=>$o->prioridad,'tipo'=>$o->tipo],JSON_UNESCAPED_UNICODE),$d['fecha']);
            }
            if ($a==='planificar') { if (!in_array($o->estado,['pendiente','en_proceso'])) throw ValidationException::withMessages(['accion'=>'Reabrí la orden antes de planificarla.']); $u=$this->responsable($q); $c=['responsable_id'=>$u?->id,'responsable_nombre'=>$u?->name,'fecha_compromiso'=>$d['fecha_compromiso']??null]; }
            if ($a==='iniciar') { if ($o->estado!=='pendiente') throw ValidationException::withMessages(['accion'=>'Solo se inicia una orden pendiente.']); $c=['estado'=>'en_proceso','fecha_inicio'=>$d['fecha']]; }
            if ($a==='finalizar') { if ($o->estado!=='en_proceso' || $d['fecha'] < $o->fecha_inicio) throw ValidationException::withMessages(['fecha'=>'Iniciá la orden primero. El cierre debe ser igual o posterior al inicio.']); $c=['estado'=>'finalizada','fecha_fin'=>$d['fecha'],'estado_liberacion'=>'pendiente','prueba_funcionamiento'=>null,'liberado_en'=>null,'liberado_por'=>null,'liberado_nombre'=>null,
                    'causa_categoria'=>$cierre['causa_categoria'],'causa_detalle'=>$cierre['causa_detalle']??null,'solucion'=>$d['detalle'],'accion_preventiva'=>$cierre['accion_preventiva']??null];
                if ($o->equipo_parado && !$o->parada_fin) {
                    if (empty($cierre['parada_fin'])) throw ValidationException::withMessages(['parada_fin'=>'El equipo figura parado: indicá cuándo volvió a funcionar.']);
                    $fin=str_replace('T',' ',$cierre['parada_fin']).':00';
                    if ($fin < $o->parada_inicio) throw ValidationException::withMessages(['parada_fin'=>'El fin de la parada no puede ser anterior al inicio ('.substr($o->parada_inicio,0,16).').']);
                    $c['parada_fin']=$fin;
                }
                $extraDetalle="\nCausa: ".self::CAUSAS[$cierre['causa_categoria']].(!empty($cierre['causa_detalle']) ? ' · '.$cierre['causa_detalle'] : '').(!empty($cierre['accion_preventiva']) ? "\nPara que no se repita: ".$cierre['accion_preventiva'] : '');
            }
            if (in_array($a,['liberar','rechazar'],true)) {
                if ($o->estado!=='finalizada' || $o->estado_liberacion!=='pendiente') throw ValidationException::withMessages(['accion'=>'Se requiere un trabajo finalizado pendiente de liberación.']);
                if ($d['fecha'] < $o->fecha_fin) throw ValidationException::withMessages(['fecha'=>'La prueba no puede ser anterior al fin del trabajo.']);
                $c=['estado_liberacion'=>$a==='liberar' ? 'liberada' : 'rechazada','prueba_funcionamiento'=>$d['prueba_funcionamiento'],'liberado_en'=>$d['fecha'],'liberado_por'=>$q->user()->id,'liberado_nombre'=>$q->user()->name];
                if ($a==='rechazar') $c+=['estado'=>'en_proceso','fecha_fin'=>null];
            }
            if ($a==='anular') { if (!in_array($o->estado,['pendiente','en_proceso'])) throw ValidationException::withMessages(['accion'=>'Solo se anulan órdenes abiertas.']); $c=['estado'=>'anulada']; }
            if ($a==='reabrir') { if (!in_array($o->estado,['finalizada','anulada'])) throw ValidationException::withMessages(['accion'=>'La orden ya está abierta.']); $c=['estado'=>'pendiente','fecha_inicio'=>null,'fecha_fin'=>null,'estado_liberacion'=>null,'prueba_funcionamiento'=>null,'liberado_en'=>null,'liberado_por'=>null,'liberado_nombre'=>null]; }
            DB::table('mantenimiento_ordenes')->where('id',$id)->update($c+['version'=>$o->version+1,'updated_at'=>now()]);
            $this->movimiento($q,$id,$a,$d['detalle'].$extraDetalle.(in_array($a,['liberar','rechazar'],true) ? "\nPrueba y resultado: {$d['prueba_funcionamiento']}" : ''),$d['fecha'],['repuestos'=>$d['repuestos']??null,'horas'=>$d['horas']??null]);
        });
        $this->guardarFotos($q,$id,$q->accion==='finalizar' ? 'final' : 'inicio');
        $respuesta=back()->with('success','Seguimiento guardado.');
        if (in_array($q->accion,['liberar','anular'],true)) {
            $tipo=$q->accion==='liberar' ? 'resuelto' : 'anulado';
            if (self::avisarAutor($this->buscarOrden($q,$id),$tipo,$q->user()->id,$d['detalle'])) $respuesta->with('success','Seguimiento guardado. Se le avisó por correo a quien cargó el hallazgo ('.$orden->autor_nombre.').');
        }
        return $q->accion==='planificar' && (int)$orden->responsable_id!==(int)$q->responsable_id ? $this->avisar($q,$id,$respuesta) : $respuesta;
    }

    private function validarFotos(Request $q): void
    {
        $q->validate(['fotos'=>'nullable|array|max:10','fotos.*'=>'required|image|mimes:jpg,jpeg,png,webp|max:5120']);
    }
    private function guardarFotos(Request $q, int $id, string $tipo): void
    {
        $rutas=[];
        try {
            DB::transaction(function () use ($q,$id,$tipo,&$rutas) {
                foreach ($q->file('fotos',[]) as $foto) {
                    $ruta=$foto->store('mantenimiento','local');
                    if (!$ruta) throw new \RuntimeException('No se pudo guardar la foto.');
                    $rutas[]=$ruta;
                    DB::table('mantenimiento_fotos')->insert(['orden_id'=>$id,'tipo'=>$tipo,'ruta'=>$ruta,'autor_id'=>$q->user()->id,'autor_nombre'=>$q->user()->name,'created_at'=>now(),'updated_at'=>now()]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($rutas);
            report($e);
            session()->flash('warning','El hallazgo quedó guardado, pero no se pudieron guardar las fotos. Podés agregarlas desde el seguimiento.');
        }
    }
    public function foto(Request $q, int $id, int $foto)
    {
        $this->buscarOrden($q,$id);
        $f=DB::table('mantenimiento_fotos')->where('orden_id',$id)->where('id',$foto)->first();
        abort_unless($f && Storage::disk('local')->exists($f->ruta),404);
        return Storage::disk('local')->response($f->ruta,null,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    private function avisar(Request $q, int $id, $respuesta, bool $copiaAutor=true)
    {
        $o=$this->buscarOrden($q,$id);
        if (!$o->responsable_id) return $respuesta;
        $u=User::where('company_id',$this->empresa($q))->where('activo',true)->find($o->responsable_id);
        if (!$u || !filter_var($u->email,FILTER_VALIDATE_EMAIL)) return $respuesta->with('warning','El hallazgo quedó guardado. El responsable no tiene un correo válido.');
        try {
            $autor=User::where('company_id',$this->empresa($q))->find($o->autor_id);
            $cc=collect(config('hallazgos.copias',[]))->push($copiaAutor ? $autor?->email : null)->filter(fn($v)=>filter_var($v,FILTER_VALIDATE_EMAIL))->map(fn($v)=>strtolower(trim($v)))->reject(fn($v)=>strcasecmp($v,$u->email)===0)->unique()->values()->all();
            Mail::to($u->email)->cc($cc)->send(new MantenimientoAsignado($o,$u->name));
            if (in_array(config('mail.default'),['log','array'],true)) return $respuesta->with('warning','El hallazgo quedó guardado. El correo está en modo de prueba; no se envió a los destinatarios.');
            return $respuesta;
        } catch (\Throwable $e) {
            report($e);
            return $respuesta->with('warning','El hallazgo quedó guardado, pero no se pudo enviar el correo. No vuelvas a cargarlo.');
        }
    }

    // Correo a quien cargó el hallazgo: cuando se recibe, cuando queda resuelto (prueba aprobada) y cuando se anula.
    // No avisa a quien hizo la acción, ni manda "recibido" si quien avisó es también el responsable (ya le llega la asignación).
    // Un error de correo nunca frena la carga: se registra y sigue. Devuelve true si el correo salió de verdad (no en modo de prueba).
    public const AVISOS_AUTOR = [
        'recibido' => ['Recibimos tu aviso OT-%d', 'Recibimos tu aviso'],
        'resuelto' => ['Tu aviso OT-%d quedó resuelto', 'Tu aviso quedó resuelto'],
        'anulado' => ['Tu aviso OT-%d fue anulado', 'Tu aviso fue anulado'],
    ];
    public static function avisarAutor(object $o, string $tipo, ?int $quienActua=null, ?string $detalle=null): bool
    {
        if (!$o->autor_id || ($quienActua && (int)$o->autor_id===$quienActua)) return false;
        if ($tipo==='recibido' && $o->responsable_id && (int)$o->responsable_id===(int)$o->autor_id) return false;
        $u=User::where('company_id',$o->company_id)->where('activo',true)->find($o->autor_id);
        if (!$u || !filter_var($u->email,FILTER_VALIDATE_EMAIL)) return false;
        $maquina=$o->maquina_id ? DB::table('mantenimiento_maquinas')->where('id',$o->maquina_id)->first(['numero','nombre']) : null;
        $datos=['orden'=>$o,'tipo'=>$tipo,'nombre'=>$u->name,'detalle'=>$detalle,'maquina'=>$maquina,'titular'=>self::AVISOS_AUTOR[$tipo][1]];
        // Clase anónima: un archivo de clase nuevo obligaría a regenerar el autoload en el hosting.
        $correo=new class($datos, sprintf(self::AVISOS_AUTOR[$tipo][0],$o->id).' · App Producción') extends \Illuminate\Mail\Mailable {
            public function __construct(public array $datos, public string $asunto) {}
            public function build() { return $this->subject($this->asunto)->view('emails.mantenimiento.autor',$this->datos); }
        };
        try {
            Mail::to($u->email,$u->name)->send($correo);
        } catch (\Throwable $e) {
            report($e);
            return false;
        }
        return !in_array(config('mail.default'),['log','array'],true);
    }

    public function exportar(Request $q)
    {
        $tareas=$this->tareas($q);
        return response()->streamDownload(function () use ($tareas) {
            $f=fopen('php://output','w'); fwrite($f,"\xEF\xBB\xBF");
            fputcsv($f,['Máquina','Descripción','Sector','Grado','Tarea','Frecuencia días','Última intervención','Próxima fecha','Situación'],';');
            foreach ($tareas as $t) { $r=[$t->numero,$t->maquina_nombre,$t->sector,$t->grado,$t->nombre,$t->frecuencia_dias,$t->ultima,$t->prevision['fecha'],Estado::ETIQUETAS[$t->prevision['estado']]]; fputcsv($f,array_map(fn ($v) => preg_match('/^[\s]*[=+@-]/u',(string)$v) ? "'".$v : $v,$r),';'); } fclose($f);
        },'mantenimiento-preventivo.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}
