<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesoMantenimiento;
use App\Mail\MantenimientoAsignado;
use App\Services\ChecklistMantenimiento as Checklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Mail, Storage};
use Illuminate\Validation\{Rule, ValidationException};

// Controles con checklist (p. ej. control diario del autoelevador): borrador, firma electrónica simple,
// No OK → orden correctiva de prioridad alta, freno del equipo por el operador y decisión del supervisor.
class MantenimientoControlController extends Controller
{
    use AccesoMantenimiento;

    public function index(Request $q)
    {
        $e = $this->empresa($q); $editar = $this->puedeEditar($q); $hoy = today()->toDateString();
        if (!$editar && !$q->routeIs('mantenimiento.controles.registro')) return $this->inicioOperador($q);
        $equipos = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')->orderBy('numero')->get()
            ->map(function ($m) { $m->checklists = Checklist::aplicables($m); return $m; })->filter(fn ($m) => $m->checklists->isNotEmpty())->values();
        $hechos = DB::table('mantenimiento_ejecuciones')->where('company_id', $e)->where('fecha', $hoy)->where('estado', 'completa')
            ->get(['maquina_id', 'checklist_id', 'resultado', 'user_nombre', 'hora'])->groupBy(fn ($x) => $x->maquina_id.'-'.$x->checklist_id);
        $borradores = DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_maquinas as m', 'm.id', '=', 'x.maquina_id')->where('x.company_id', $e)
            ->where('x.estado', 'borrador')->where('x.user_id', $q->user()->id)->select('x.*', 'm.numero', 'm.nombre as maquina_nombre')->orderByDesc('x.id')->get();
        $pendientes = $editar ? DB::table('mantenimiento_maquinas')->where('company_id', $e)->whereNotNull('bloqueo')->orderBy('numero')->get() : collect();
        $sinDecision = $editar ? DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_maquinas as m', 'm.id', '=', 'x.maquina_id')->where('x.company_id', $e)
            ->where('x.decision_pendiente', true)->where('x.estado', 'completa')->select('x.*', 'm.numero', 'm.nombre as maquina_nombre')->orderByDesc('x.id')->get() : collect();
        $lista = DB::table('mantenimiento_ejecuciones as x')->join('mantenimiento_maquinas as m', 'm.id', '=', 'x.maquina_id')->join('mantenimiento_checklists as c', 'c.id', '=', 'x.checklist_id')
            ->where('x.company_id', $e)->where('x.estado', '!=', 'borrador')
            ->when($q->filled('maquina_id'), fn ($b) => $b->where('x.maquina_id', $q->integer('maquina_id')))
            ->when($q->filled('resultado'), fn ($b) => $b->where('x.resultado', $q->input('resultado')))
            ->when($q->filled('estado'), fn ($b) => $b->where('x.estado', $q->input('estado')))
            ->when($q->filled('checklist_id'), fn ($b) => $b->where('x.checklist_id', $q->integer('checklist_id')))
            ->when($q->filled('firmo'), fn ($b) => $b->where(fn ($b) => $b->where('x.firmado_nombre', 'like', '%'.trim($q->input('firmo')).'%')->orWhere('x.user_nombre', 'like', '%'.trim($q->input('firmo')).'%')))
            ->when($q->filled('desde'), fn ($b) => $b->where('x.fecha', '>=', $q->date('desde')->toDateString()))
            ->when($q->filled('hasta'), fn ($b) => $b->where('x.fecha', '<=', $q->date('hasta')->toDateString()))
            ->select('x.*', 'm.numero', 'm.nombre as maquina_nombre', 'c.nombre as checklist_nombre')->orderByDesc('x.fecha')->orderByDesc('x.id')->paginate(25)->withQueryString();
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->orderBy('numero')->get(['id', 'numero', 'nombre']);
        $checklistsFiltro = DB::table('mantenimiento_checklists')->where('company_id', $e)->orderBy('nombre')->get(['id', 'nombre']);
        return view('mantenimiento.controles.index', compact('equipos', 'hechos', 'borradores', 'pendientes', 'sinDecision', 'lista', 'maquinas', 'editar', 'checklistsFiltro'));
    }

    // Inicio del operador en el celular: "Mis controles de hoy", una tarjeta por equipo y checklist.
    private function inicioOperador(Request $q)
    {
        $e = $this->empresa($q); $hoy = today()->toDateString(); $uid = $q->user()->id;
        $equipos = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')
            ->when($q->filled('maquina'), fn ($b) => $b->where('id', $q->integer('maquina')))->orderBy('numero')->get();
        $hechos = DB::table('mantenimiento_ejecuciones')->where('company_id', $e)->where('fecha', $hoy)->where('estado', 'completa')
            ->orderByDesc('id')->get(['maquina_id', 'checklist_id', 'resultado', 'user_nombre', 'hora', 'firmado_en'])->groupBy(fn ($x) => $x->maquina_id.'-'.$x->checklist_id);
        $borradores = DB::table('mantenimiento_ejecuciones')->where('company_id', $e)->where('estado', 'borrador')->where('user_id', $uid)->orderByDesc('id')->get()->keyBy(fn ($x) => $x->maquina_id.'-'.$x->checklist_id);
        $respondidas = DB::table('mantenimiento_ejecucion_respuestas')->whereIn('ejecucion_id', $borradores->pluck('id'))->where(fn ($b) => $b->whereNotNull('respuesta')->orWhereNotNull('valor'))
            ->groupBy('ejecucion_id')->selectRaw('ejecucion_id, count(*) as n')->pluck('n', 'ejecucion_id');
        $tarjetas = collect();
        foreach ($equipos as $m) {
            foreach (Checklist::aplicables($m) as $cl) {
                if ($cl->quien_completa !== 'operador') continue;
                $k = $m->id.'-'.$cl->id; $b = $borradores[$k] ?? null; $hecho = ($hechos[$k] ?? collect())->first();
                $total = count(json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $b->revision_id ?? $cl->revision_id)->value('contenido'), true)['items'] ?? []);
                $estado = $m->bloqueo ? 'bloqueado' : ($b ? 'a_medias' : ($hecho ? 'hecho' : 'pendiente'));
                $tarjetas->push((object) ['m' => $m, 'cl' => $cl, 'estado' => $estado, 'hecho' => $hecho, 'borrador' => $b, 'respondidas' => $b ? (int) ($respondidas[$b->id] ?? 0) : 0, 'total' => $total]);
            }
        }
        $orden = ['a_medias' => 0, 'pendiente' => 1, 'bloqueado' => 2, 'hecho' => 3];
        $tarjetas = $tarjetas->sortBy(fn ($t) => $orden[$t->estado].'-'.$t->m->numero)->values();
        $todos = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')->orderBy('numero')->get(['id', 'numero', 'nombre']);
        return view('mantenimiento.controles.operador', compact('tarjetas') + ['filtrada' => $q->filled('maquina'), 'hayEquipos' => $todos->isNotEmpty()]);
    }

    // El QR pegado en el equipo abre directo su control (o la lista de sus controles si tiene varios).
    public function qr(Request $q, string $token)
    {
        $m = DB::table('mantenimiento_maquinas')->where('company_id', $this->empresa($q))->where('qr_token', $token)->first();
        abort_unless($m, 404, 'Este código QR ya no es válido. Avisá a Mantenimiento para que lo vuelva a imprimir.');
        $editar = $this->puedeEditar($q);
        $cls = Checklist::aplicables($m)->filter(fn ($c) => $editar || $c->quien_completa === 'operador')->values();
        if ($m->estado === 'activa' && !$m->bloqueo && $cls->count() === 1) return redirect()->route('mantenimiento.controles.nuevo', [$m->id, $cls[0]->id]);
        // Sin un único control para abrir, se explica el motivo en vez de dejar al usuario sin saber qué pasó.
        $motivo = $m->estado !== 'activa' ? 'Este equipo no está activo.'
            : ($m->bloqueo ? 'Este equipo está '.($m->bloqueo === 'frenada' ? 'frenado' : 'en reparación').': no se usa hasta que decida el supervisor.'
            : ($cls->isEmpty() ? ($editar ? 'Este equipo todavía no tiene un checklist publicado. Publicalo en Mantenimiento › Configuración para que el QR abra el control.' : 'Este equipo todavía no tiene un control publicado. Avisá a Mantenimiento.')
            : 'Este equipo tiene varios controles: elegí cuál hacer.'));
        $r = $editar ? redirect()->route('mantenimiento.maquinas.ver', $m->id) : redirect()->route('mantenimiento.controles', ['maquina' => $m->id]);
        return $r->with('warning', $motivo);
    }

    public function qrGenerar(Request $q, int $maquina)
    {
        $this->escritura($q);
        $m = $this->equipo($q, $maquina);
        DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['qr_token' => \Illuminate\Support\Str::random(40), 'updated_at' => now()]);
        $this->historial($q, 'maquina', $m->id, $m->qr_token ? 'qr_regenerado' : 'qr_generado', $m->qr_token ? 'El QR anterior dejó de funcionar.' : null);
        return back()->with('success', $m->qr_token ? 'QR nuevo generado. Imprimí la etiqueta: la anterior ya no funciona.' : 'QR generado. Imprimí la etiqueta y pegala en el equipo.');
    }

    public function qrQuitar(Request $q, int $maquina)
    {
        $this->escritura($q);
        $m = $this->equipo($q, $maquina);
        DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['qr_token' => null, 'updated_at' => now()]);
        $this->historial($q, 'maquina', $m->id, 'qr_quitado');
        return back()->with('success', 'QR quitado. La etiqueta impresa deja de funcionar.');
    }

    public function qrEtiquetas(Request $q)
    {
        $this->escritura($q);
        $b = DB::table('mantenimiento_maquinas')->where('company_id', $this->empresa($q))->whereNotNull('qr_token');
        if ($q->filled('maquina')) $b->where('id', $q->integer('maquina'));
        $maquinas = $b->orderBy('numero')->get()->map(function ($m) {
            $m->svg = (new \Endroid\QrCode\Builder\Builder(writer: new \Endroid\QrCode\Writer\SvgWriter(), data: route('mantenimiento.qr', $m->qr_token),
                encoding: new \Endroid\QrCode\Encoding\Encoding('UTF-8'), errorCorrectionLevel: \Endroid\QrCode\ErrorCorrectionLevel::Medium, size: 300, margin: 10))->build()->getString();
            $m->svg = preg_replace('/^<\?xml[^>]*>\s*/', '', $m->svg);
            return $m;
        });
        return view('mantenimiento.controles.etiquetas', compact('maquinas'));
    }

    public function token(Request $q)
    {
        return response()->json(['token' => csrf_token()]);
    }

    // "Avisar una falla" del operador: crea una orden y, si lo pide, frena el equipo.
    public function avisoForm(Request $q)
    {
        $e = $this->empresa($q);
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')->orderBy('numero')->get(['id', 'numero', 'nombre', 'bloqueo']);
        return view('mantenimiento.controles.aviso', compact('maquinas') + ['elegida' => $q->integer('maquina') ?: null]);
    }

    public function aviso(Request $q)
    {
        $e = $this->empresa($q);
        $d = $q->validate(['maquina_id' => 'required|integer', 'descripcion' => 'required|string|min:3|max:5000', 'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120']);
        $m = $this->equipo($q, (int) $d['maquina_id']);
        $frenar = $q->boolean('frenar');
        $puedeFrenar = $this->puedeEditar($q) || $this->operador($q);
        $ruta = $q->hasFile('foto') ? $q->file('foto')->store('mantenimiento', 'local') : null;
        try {
            $orden = DB::transaction(function () use ($q, $m, $d, $e, $frenar, $puedeFrenar, $ruta) {
                $detalle = $d['descripcion'].($frenar && $puedeFrenar ? "\nEl operador frenó el equipo." : '');
                $id = DB::table('mantenimiento_ordenes')->insertGetId(['company_id' => $e, 'maquina_id' => $m->id, 'titulo' => mb_substr('Aviso de falla · '.$m->numero.' · '.$d['descripcion'], 0, 255), 'descripcion' => $detalle, 'prioridad' => $frenar ? 'alta' : 'media', 'tipo' => 'correctiva', 'estado' => 'pendiente', 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('mantenimiento_movimientos')->insert(['orden_id' => $id, 'accion' => 'creada', 'detalle' => $detalle, 'fecha' => today()->toDateString(), 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                if ($ruta) DB::table('mantenimiento_fotos')->insert(['orden_id' => $id, 'tipo' => 'inicio', 'ruta' => $ruta, 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                if ($frenar && $puedeFrenar) {
                    $mq = $this->equipo($q, $m->id, true);
                    if (!$mq->bloqueo) {
                        DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['bloqueo' => 'frenada', 'bloqueo_desde' => now(), 'bloqueo_motivo' => mb_substr('Aviso de falla OT-'.$id.': '.$d['descripcion'], 0, 2000), 'updated_at' => now()]);
                        // La parada del equipo empieza cuando se frena: queda registrada en la orden.
                        DB::table('mantenimiento_ordenes')->where('id', $id)->update(['equipo_parado' => true, 'parada_inicio' => now()]);
                        $this->historial($q, 'maquina', $m->id, 'frenada', 'Aviso de falla OT-'.$id);
                    }
                }
                return $id;
            });
        } catch (\Throwable $ex) {
            if ($ruta) Storage::disk('local')->delete($ruta);
            throw $ex;
        }
        $r = redirect()->route('mantenimiento.controles')->with('success', 'Aviso enviado. Mantenimiento ya lo recibió (OT-'.$orden.').');
        if ($frenar && !$puedeFrenar) $r->with('warning', 'No figurás como operador registrado, así que el equipo no quedó frenado. Avisale a Mantenimiento.');
        return $this->avisar($orden, $r);
    }

    // Corregir un control firmado (ISO 9001): se anula con motivo y se abre una copia en borrador para volver a firmar.
    public function corregir(Request $q, int $id)
    {
        $this->escritura($q);
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        $nuevo = DB::transaction(function () use ($q, $id, $d) {
            $x = $this->ejecucion($q, $id, true); $this->version($q, $x);
            abort_unless($x->estado === 'completa', 422, 'Solo se corrige un control firmado y vigente.');
            DB::table('mantenimiento_ejecuciones')->where('id', $id)->update(['estado' => 'anulada', 'decision_pendiente' => false, 'anulado_en' => now(), 'anulado_nombre' => $q->user()->name, 'motivo_anulacion' => 'Corrección: '.$d['motivo'], 'version' => $x->version + 1, 'updated_at' => now()]);
            $nuevo = DB::table('mantenimiento_ejecuciones')->insertGetId(['company_id' => $x->company_id, 'maquina_id' => $x->maquina_id, 'checklist_id' => $x->checklist_id, 'revision_id' => $x->revision_id, 'revision_numero' => $x->revision_numero, 'tipo_registro' => $x->tipo_registro, 'fecha' => $x->fecha, 'hora' => $x->hora, 'horometro' => $x->horometro, 'observaciones' => $x->observaciones, 'adjunto_ruta' => $x->adjunto_ruta, 'adjunto_nombre' => $x->adjunto_nombre, 'corrige_id' => $x->id, 'user_id' => $q->user()->id, 'user_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
            foreach (DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->get() as $r) {
                DB::table('mantenimiento_ejecucion_respuestas')->insert(['ejecucion_id' => $nuevo, 'item_clave' => $r->item_clave, 'item' => $r->item, 'respuesta' => $r->respuesta, 'valor' => $r->valor, 'observacion' => $r->observacion, 'foto_ruta' => $r->foto_ruta, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->historial($q, 'ejecucion', $id, 'anulada', 'Corrección: '.$d['motivo'].' · reemplazado por control #'.$nuevo);
            $this->historial($q, 'ejecucion', $nuevo, 'iniciada', 'Corrige el control #'.$id.': '.$d['motivo']);
            return $nuevo;
        });
        return redirect()->route('mantenimiento.controles.ver', $nuevo)->with('success', 'Se anuló el control #'.$id.' con el motivo y se abrió esta copia para corregir. Revisala y firmala.');
    }

    public function informe(Request $q, int $id)
    {
        $x = $this->ejecucion($q, $id);
        abort_if($x->estado === 'borrador', 404);
        $m = $this->equipo($q, $x->maquina_id);
        $c = DB::table('mantenimiento_checklists')->find($x->checklist_id);
        $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $x->revision_id)->value('contenido'), true);
        $respuestas = DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->get()->keyBy('item_clave');
        $ordenes = DB::table('mantenimiento_ordenes')->where('ejecucion_id', $id)->orWhere(fn ($b) => $b->whereNotNull('id')->whereIn('id', $respuestas->pluck('orden_id')->filter()))->get(['id', 'titulo', 'estado']);
        $decisiones = DB::table('mantenimiento_decisiones')->where('ejecucion_id', $id)->orderBy('id')->get();
        return view('mantenimiento.controles.informe', compact('x', 'm', 'c', 'contenido', 'respuestas', 'ordenes', 'decisiones'));
    }

    public function nuevo(Request $q, int $maquina, int $checklist)
    {
        [$m, $c] = $this->aplicable($q, $maquina, $checklist);
        $existente = DB::table('mantenimiento_ejecuciones')->where('maquina_id', $m->id)->where('checklist_id', $c->id)->where('user_id', $q->user()->id)->where('estado', 'borrador')->value('id');
        if ($existente) return redirect()->route('mantenimiento.controles.ver', $existente)->with('warning', 'Tenías este control a medio cargar: seguí desde acá.');
        $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $c->revision_id)->value('contenido'), true);
        $aviso = $this->habilitacion($q, $contenido['tipo'] ?? []);
        $x = null; $respuestas = collect();
        if (!$this->puedeEditar($q)) return view('mantenimiento.controles.movil', compact('m', 'c', 'contenido', 'aviso', 'x', 'respuestas'));
        return view('mantenimiento.controles.form', compact('m', 'c', 'contenido', 'aviso', 'x', 'respuestas'));
    }

    public function crear(Request $q, int $maquina, int $checklist)
    {
        [$m, $c] = $this->aplicable($q, $maquina, $checklist);
        $existente = DB::table('mantenimiento_ejecuciones')->where('maquina_id', $m->id)->where('checklist_id', $c->id)->where('user_id', $q->user()->id)->where('estado', 'borrador')->first();
        if ($existente && $q->wantsJson()) return response()->json(['id' => $existente->id, 'version' => $existente->version, 'existente' => true, 'actualizar' => route('mantenimiento.controles.actualizar', $existente->id)]);
        $rev = DB::table('mantenimiento_checklist_revisiones')->find($c->revision_id);
        $contenido = json_decode($rev->contenido, true);
        $this->exigirHabilitacion($q, $contenido['tipo'] ?? []);
        $this->validar($q, $contenido);
        $id = DB::transaction(function () use ($q, $m, $c, $rev, $contenido) {
            $id = DB::table('mantenimiento_ejecuciones')->insertGetId(['company_id' => $m->company_id, 'maquina_id' => $m->id, 'checklist_id' => $c->id, 'revision_id' => $rev->id, 'revision_numero' => $rev->numero, 'tipo_registro' => json_encode($contenido['tipo'] ?? [], JSON_UNESCAPED_UNICODE), 'fecha' => $q->input('fecha'), 'user_id' => $q->user()->id, 'user_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
            $this->historial($q, 'ejecucion', $id, 'iniciada', $c->nombre);
            return $id;
        });
        return $this->guardar($q, $id);
    }

    public function ver(Request $q, int $id)
    {
        $x = $this->ejecucion($q, $id); $editar = $this->puedeEditar($q);
        $m = $this->equipo($q, $x->maquina_id);
        $c = DB::table('mantenimiento_checklists')->find($x->checklist_id);
        $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $x->revision_id)->value('contenido'), true);
        $respuestas = DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->get()->keyBy('item_clave');
        if ($x->estado === 'borrador') {
            abort_unless($x->user_id == $q->user()->id, 403, 'Este borrador es de otro usuario.');
            $c->revision_id = $x->revision_id; $c->revision_numero = $x->revision_numero;
            $aviso = $this->habilitacion($q, $contenido['tipo'] ?? []);
            if (!$editar) return view('mantenimiento.controles.movil', compact('m', 'c', 'contenido', 'aviso', 'x', 'respuestas'));
            return view('mantenimiento.controles.form', compact('m', 'c', 'contenido', 'aviso', 'x', 'respuestas'));
        }
        $ordenes = DB::table('mantenimiento_ordenes')->where('ejecucion_id', $id)->get(['id', 'titulo', 'estado']);
        $decisiones = DB::table('mantenimiento_decisiones')->where('ejecucion_id', $id)->orderBy('id')->get();
        $historial = DB::table('mantenimiento_historial')->where('company_id', $x->company_id)->where('entidad', 'ejecucion')->where('entidad_id', $id)->orderBy('id')->get();
        return view('mantenimiento.controles.ver', compact('x', 'm', 'c', 'contenido', 'respuestas', 'ordenes', 'decisiones', 'historial', 'editar'));
    }

    public function actualizar(Request $q, int $id)
    {
        $x = $this->ejecucion($q, $id);
        abort_unless($x->estado === 'borrador' && $x->user_id == $q->user()->id, 422, 'Solo se edita un borrador propio.');
        $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $x->revision_id)->value('contenido'), true);
        $this->exigirHabilitacion($q, $contenido['tipo'] ?? []);
        $this->validar($q, $contenido);
        return $this->guardar($q, $id);
    }

    public function anular(Request $q, int $id)
    {
        $this->escritura($q);
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        DB::transaction(function () use ($q, $id, $d) {
            $x = $this->ejecucion($q, $id, true); $this->version($q, $x);
            abort_if($x->estado === 'anulada', 422, 'El control ya estaba anulado.');
            DB::table('mantenimiento_ejecuciones')->where('id', $id)->update(['estado' => 'anulada', 'decision_pendiente' => false, 'anulado_en' => now(), 'anulado_nombre' => $q->user()->name, 'motivo_anulacion' => $d['motivo'], 'version' => $x->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'ejecucion', $id, 'anulada', $d['motivo']);
        });
        return back()->with('success', 'Control anulado. Queda en el historial con el motivo.');
    }

    // El operador (o mantenimiento) puede frenar el equipo; volver a habilitarlo es decisión del supervisor.
    public function frenar(Request $q, int $maquina)
    {
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        $m = $this->equipo($q, $maquina);
        abort_unless($this->puedeEditar($q) || $this->operador($q), 403, 'Solo operadores registrados o Mantenimiento pueden frenar un equipo.');
        DB::transaction(function () use ($q, $m, $d) {
            $m = $this->equipo($q, $m->id, true);
            if ($m->bloqueo) return;
            DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['bloqueo' => 'frenada', 'bloqueo_desde' => now(), 'bloqueo_motivo' => $d['motivo'], 'updated_at' => now()]);
            $this->historial($q, 'maquina', $m->id, 'frenada', $d['motivo']);
        });
        return back()->with('success', 'Equipo frenado. No se usa hasta que decida el supervisor.');
    }

    public function decidir(Request $q, int $maquina)
    {
        $this->escritura($q);
        $d = $q->validate(['decision' => ['required', Rule::in(array_keys(Checklist::DECISIONES))], 'motivo' => 'required|string|min:3|max:2000', 'ejecucion_id' => 'nullable|integer']);
        DB::transaction(function () use ($q, $maquina, $d) {
            $m = $this->equipo($q, $maquina, true);
            if ($d['decision'] === 'rehabilitar' && !$m->bloqueo) throw ValidationException::withMessages(['decision' => 'El equipo no está frenado ni en reparación.']);
            $ejecucion = !empty($d['ejecucion_id']) ? DB::table('mantenimiento_ejecuciones')->where('company_id', $m->company_id)->where('maquina_id', $m->id)->where('id', $d['ejecucion_id'])->value('id') : null;
            DB::table('mantenimiento_decisiones')->insert(['maquina_id' => $m->id, 'ejecucion_id' => $ejecucion, 'decision' => $d['decision'], 'motivo' => $d['motivo'], 'user_id' => $q->user()->id, 'user_nombre' => $q->user()->name, 'decidido_en' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $bloqueo = $d['decision'] === 'reparacion' ? 'en_reparacion' : null;
            DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['bloqueo' => $bloqueo, 'bloqueo_desde' => $bloqueo ? now() : null, 'bloqueo_motivo' => $bloqueo ? $d['motivo'] : null, 'updated_at' => now()]);
            DB::table('mantenimiento_ejecuciones')->where('maquina_id', $m->id)->where('decision_pendiente', true)->update(['decision_pendiente' => false, 'updated_at' => now()]);
            $this->historial($q, 'maquina', $m->id, 'decision_'.$d['decision'], $d['motivo']);
        });
        return back()->with('success', 'Decisión registrada: '.Checklist::DECISIONES[$d['decision']].'.');
    }

    public function foto(Request $q, int $id, int $respuesta)
    {
        $this->ejecucion($q, $id);
        $r = DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('id', $respuesta)->first();
        abort_unless($r && $r->foto_ruta && Storage::disk('local')->exists($r->foto_ruta), 404);
        return Storage::disk('local')->response($r->foto_ruta, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function adjunto(Request $q, int $id)
    {
        $x = $this->ejecucion($q, $id);
        abort_unless($x->adjunto_ruta && Storage::disk('local')->exists($x->adjunto_ruta), 404);
        return Storage::disk('local')->download($x->adjunto_ruta, $x->adjunto_nombre, ['Cache-Control' => 'private, no-store']);
    }

    private function aplicable(Request $q, int $maquina, int $checklist): array
    {
        $m = $this->equipo($q, $maquina);
        abort_unless($m->estado === 'activa', 422, 'La máquina no está activa.');
        $c = Checklist::aplicables($m)->firstWhere('id', $checklist);
        abort_unless($c, 404, 'Este checklist no aplica a la máquina o no tiene revisión vigente.');
        return [$m, $c];
    }

    private function ejecucion(Request $q, int $id, bool $lock = false)
    {
        $b = DB::table('mantenimiento_ejecuciones')->where('company_id', $this->empresa($q))->where('id', $id);
        $x = ($lock ? $b->lockForUpdate() : $b)->first(); abort_unless($x, 404);
        return $x;
    }

    private function operador(Request $q)
    {
        return DB::table('mantenimiento_operadores')->where('company_id', $this->empresa($q))->where('user_id', $q->user()->id)->first();
    }

    // Devuelve [puede, mensajes]: bloquea si no está habilitado o tiene algo vencido; avisa lo "sin dato".
    private function habilitacion(Request $q, array $tipo): array
    {
        if ($this->puedeEditar($q)) return [true, []];
        if (($tipo['quien_completa'] ?? '') !== 'operador') return [false, ['Este control lo completa '.(Checklist::QUIEN[$tipo['quien_completa'] ?? ''] ?? 'Mantenimiento').'.']];
        if (empty($tipo['requiere_habilitacion'])) return [true, []];
        $op = $this->operador($q);
        if (!$op || !$op->habilitado_autoelevador) return [false, ['No figurás como operador habilitado. Pedí al administrador que te habilite en Mantenimiento › Operadores.']];
        $msgs = []; $puede = true;
        foreach (Checklist::vencimientos($op) as $v) {
            if ($v['estado'] === 'vencido') { $puede = false; $msgs[] = "{$v['etiqueta']} vencida el {$v['fecha']}. No podés operar el equipo hasta renovarla."; }
            elseif ($v['estado'] === 'sin_dato') $msgs[] = "{$v['etiqueta']}: sin dato cargado. Avisá al administrador.";
            elseif ($v['estado'] === 'proximo') $msgs[] = "{$v['etiqueta']} vence el {$v['fecha']}.";
        }
        return [$puede, $msgs];
    }

    private function exigirHabilitacion(Request $q, array $tipo): void
    {
        [$puede, $msgs] = $this->habilitacion($q, $tipo);
        abort_unless($puede, 403, implode(' ', $msgs));
    }

    private function validar(Request $q, array $contenido): void
    {
        $claves = collect($contenido['items'] ?? [])->pluck('clave')->all();
        $q->validate([
            'accion' => ['required', Rule::in(['borrador', 'completar'])],
            'version' => 'nullable|integer',
            'fecha' => 'required|date_format:Y-m-d|before_or_equal:today', 'hora' => 'nullable|date_format:H:i',
            'horometro' => 'nullable|numeric|min:0|max:9999999',
            'respuestas' => 'nullable|array', 'respuestas.*' => 'array',
            'respuestas.*.respuesta' => ['nullable', Rule::in(['ok', 'no_ok', 'no_aplica'])],
            'respuestas.*.valor' => 'nullable|string|max:255', 'respuestas.*.observacion' => 'nullable|string|max:2000',
            'fotos' => 'nullable|array|max:'.max(1, count($claves)), 'fotos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'adjunto' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'observaciones' => 'nullable|string|max:5000',
        ]);
        foreach (array_keys($q->input('respuestas', [])) as $k) if (!in_array($k, $claves, true)) throw ValidationException::withMessages(['respuestas' => 'Hay respuestas de ítems que no están en el checklist.']);
    }

    private function guardar(Request $q, int $id)
    {
        $completar = $q->input('accion') === 'completar';
        $rutas = [];
        try {
            $resultado = DB::transaction(function () use ($q, $id, $completar, &$rutas) {
                $x = $this->ejecucion($q, $id, true);
                abort_unless($x->estado === 'borrador', 422, 'El control ya fue completado.');
                if ($x->version > 1 || $q->filled('version')) $this->version($q, $x);
                $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $x->revision_id)->value('contenido'), true);
                $tipo = json_decode($x->tipo_registro, true) ?: [];
                $previas = DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->get()->keyBy('item_clave');
                $errores = []; $noOk = [];
                foreach ($contenido['items'] ?? [] as $item) {
                    $k = $item['clave']; $in = $q->input("respuestas.$k", []);
                    $resp = $in['respuesta'] ?? null; $valor = isset($in['valor']) && trim($in['valor']) !== '' ? trim($in['valor']) : null;
                    $obs = isset($in['observacion']) && trim($in['observacion']) !== '' ? trim($in['observacion']) : null;
                    if ($item['tipo'] === 'medicion' && $valor !== null) {
                        if (!is_numeric(str_replace(',', '.', $valor))) $errores["respuestas.$k.valor"] = "«{$item['texto']}»: el valor debe ser un número.";
                        else {
                            $n = (float) str_replace(',', '.', $valor); $valor = (string) $n;
                            $fuera = ($item['min'] !== null && $n < $item['min']) || ($item['max'] !== null && $n > $item['max']);
                            $resp = $fuera ? 'no_ok' : 'ok';
                        }
                    }
                    if ($item['tipo'] === 'texto' && $valor !== null) $resp = $resp ?: 'ok';
                    $foto = $previas[$k]->foto_ruta ?? null;
                    if ($q->hasFile("fotos.$k")) { $foto = $q->file("fotos.$k")->store('mantenimiento/controles', 'local'); $rutas[] = $foto; }
                    if ($completar) {
                        if (!empty($item['obligatorio']) && !$resp) $errores["respuestas.$k.respuesta"] = "Falta responder «{$item['texto']}».";
                        if ($resp === 'no_ok' && !$obs) $errores["respuestas.$k.observacion"] = "«{$item['texto']}» está No OK: describí qué viste.";
                    }
                    if ($resp === 'no_ok') $noOk[] = ['item' => $item, 'obs' => $obs];
                    DB::table('mantenimiento_ejecucion_respuestas')->updateOrInsert(['ejecucion_id' => $id, 'item_clave' => $k], ['item' => json_encode($item, JSON_UNESCAPED_UNICODE), 'respuesta' => $resp, 'valor' => $valor, 'observacion' => $obs, 'foto_ruta' => $foto, 'created_at' => $previas[$k]->created_at ?? now(), 'updated_at' => now()]);
                }
                $adjunto = [];
                if ($q->hasFile('adjunto')) { $ruta = $q->file('adjunto')->store('mantenimiento/controles', 'local'); $rutas[] = $ruta; $adjunto = ['adjunto_ruta' => $ruta, 'adjunto_nombre' => mb_substr($q->file('adjunto')->getClientOriginalName(), 0, 255)]; }
                if ($completar && !empty($tipo['exige_firma']) && !$q->boolean('declaracion')) $errores['declaracion'] = 'Marcá la declaración para firmar el control.';
                if ($completar && !empty($tipo['exige_adjunto']) && !$x->adjunto_ruta && !$adjunto) $errores['adjunto'] = 'Este registro exige adjuntar el informe o certificado.';
                $datos = ['fecha' => $q->input('fecha'), 'hora' => $q->input('hora') ?: null, 'horometro' => $q->filled('horometro') ? $q->input('horometro') : null, 'observaciones' => $q->input('observaciones'), 'version' => $x->version + 1, 'updated_at' => now()] + $adjunto;
                if ($completar && $errores) {
                    // Se conserva lo cargado como borrador y se informan los faltantes.
                    DB::table('mantenimiento_ejecuciones')->where('id', $id)->update($datos);
                    return ['errores' => $errores, 'version' => $datos['version']];
                }
                if (!$completar) {
                    DB::table('mantenimiento_ejecuciones')->where('id', $id)->update($datos);
                    return ['borrador' => true, 'version' => $datos['version']];
                }
                $frenar = $noOk && $q->boolean('frenar');
                DB::table('mantenimiento_ejecuciones')->where('id', $id)->update($datos + ['estado' => 'completa', 'resultado' => $noOk ? 'no_ok' : 'ok', 'equipo_frenado' => $frenar, 'decision_pendiente' => (bool) $noOk, 'declaracion' => $q->boolean('declaracion'), 'firmado_en' => now(), 'firmado_nombre' => $q->user()->name]);
                $this->historial($q, 'ejecucion', $id, 'completada', ($noOk ? count($noOk).' ítems No OK' : 'Todo OK').($frenar ? ' · equipo frenado' : ''));
                $m = $this->equipo($q, $x->maquina_id, true);
                if ($q->filled('horometro') && ($m->horometro === null || (float) $q->input('horometro') >= (float) $m->horometro)) {
                    DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['horometro' => $q->input('horometro'), 'horometro_fecha' => $q->input('fecha'), 'updated_at' => now()]);
                }
                if ($frenar && !$m->bloqueo) {
                    DB::table('mantenimiento_maquinas')->where('id', $m->id)->update(['bloqueo' => 'frenada', 'bloqueo_desde' => now(), 'bloqueo_motivo' => 'No OK en control #'.$id, 'updated_at' => now()]);
                    $this->historial($q, 'maquina', $m->id, 'frenada', 'No OK en control #'.$id);
                }
                $orden = null;
                $original = !empty($x->corrige_id) ? DB::table('mantenimiento_ordenes')->where('company_id', $x->company_id)->where('ejecucion_id', $x->corrige_id)->orderBy('id')->first() : null;
                if ($noOk && $original) {
                    // Corrección de un control que ya tenía orden: se sigue con la misma orden.
                    DB::table('mantenimiento_movimientos')->insert(['orden_id' => $original->id, 'accion' => 'nota', 'detalle' => 'Control #'.$x->corrige_id.' corregido por el control #'.$id.' ('.count($noOk).' ítems No OK).', 'fecha' => today()->toDateString(), 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('respuesta', 'no_ok')->update(['orden_id' => $original->id]);
                    return ['orden' => null, 'ordenExistente' => $original->id, 'noOk' => count($noOk), 'frenar' => $frenar];
                }
                if ($noOk) {
                    $c = DB::table('mantenimiento_checklists')->find($x->checklist_id);
                    $detalle = "Control «{$c->nombre}» del ".$q->input('fecha')." por ".$q->user()->name." (control #{$id}).\nÍtems No OK:\n"
                        .collect($noOk)->map(fn ($n) => '- '.$n['item']['texto'].': '.$n['obs'])->implode("\n").($frenar ? "\nEl operador frenó el equipo." : '');
                    $orden = DB::table('mantenimiento_ordenes')->insertGetId(['company_id' => $x->company_id, 'maquina_id' => $x->maquina_id, 'titulo' => mb_substr('No OK en '.$c->nombre.' · '.$m->numero, 0, 255), 'descripcion' => $detalle, 'prioridad' => 'alta', 'tipo' => 'correctiva', 'estado' => 'pendiente', 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'ejecucion_id' => $id, 'equipo_parado' => $frenar && !$m->bloqueo ? true : null, 'parada_inicio' => $frenar && !$m->bloqueo ? now() : null, 'respuesta_id' => count($noOk) === 1 ? DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('item_clave', $noOk[0]['item']['clave'])->value('id') : null, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('mantenimiento_movimientos')->insert(['orden_id' => $orden, 'accion' => 'creada', 'detalle' => $detalle, 'fecha' => today()->toDateString(), 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('respuesta', 'no_ok')->update(['orden_id' => $orden]);
                }
                return ['orden' => $orden, 'noOk' => count($noOk), 'frenar' => $frenar];
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($rutas);
            throw $e;
        }
        if ($q->wantsJson()) return $this->respuestaJson($q, $id, $resultado);
        if (isset($resultado['errores'])) return redirect()->route('mantenimiento.controles.ver', $id)->withErrors($resultado['errores'])->with('warning', 'Se guardó lo cargado como borrador. Completá lo que falta.');
        if (isset($resultado['borrador'])) return redirect()->route('mantenimiento.controles.ver', $id)->with('success', 'Borrador guardado. Podés seguir después desde Controles.');
        $r = redirect()->route('mantenimiento.controles.ver', $id);
        if (!empty($resultado['ordenExistente'])) return $r->with('success', "Control corregido y firmado. Sigue abierta la orden OT-{$resultado['ordenExistente']}.");
        if (!$resultado['orden']) return $r->with('success', 'Control completado y firmado: todo OK.');
        $r->with('success', "Control firmado con {$resultado['noOk']} ítems No OK. Se creó la orden correctiva OT-{$resultado['orden']} con prioridad alta.".($resultado['frenar'] ? ' Equipo frenado hasta que decida el supervisor.' : ' El supervisor debe decidir si el equipo se puede usar.'));
        return $this->avisar($resultado['orden'], $r);
    }

    // Respuestas para el control del celular (guardado automático y firma).
    private function respuestaJson(Request $q, int $id, array $resultado)
    {
        if (isset($resultado['errores'])) return response()->json(['message' => 'Falta completar algunos puntos.', 'errors' => $resultado['errores'], 'id' => $id, 'version' => $resultado['version']], 422);
        if (isset($resultado['borrador'])) return response()->json(['ok' => true, 'id' => $id, 'version' => $resultado['version'], 'actualizar' => route('mantenimiento.controles.actualizar', $id)]);
        $msg = !empty($resultado['ordenExistente']) ? "Control corregido y firmado. Sigue abierta la orden OT-{$resultado['ordenExistente']}."
            : (!$resultado['orden'] ? 'Control firmado: todo bien.' : "Control firmado. Mantenimiento ya recibió el aviso de lo que está mal (OT-{$resultado['orden']}).".($resultado['frenar'] ? ' El equipo quedó frenado: no se usa.' : ''));
        $volver = $this->puedeEditar($q) ? route('mantenimiento.controles.ver', $id) : route('mantenimiento.controles');
        // Si el correo falla, avisar() deja el aviso en la sesión y se muestra en la pantalla siguiente.
        if (!empty($resultado['orden'])) $this->avisar($resultado['orden'], redirect($volver));
        session()->flash('success', $msg);
        return response()->json(['ok' => true, 'completo' => true, 'id' => $id, 'mensaje' => $msg, 'redirect' => $volver]);
    }

    private function avisar(int $orden, $respuesta)
    {
        // Copia a quien avisó la falla (operador o quien firmó el control con fallas).
        MantenimientoController::avisarAutor(DB::table('mantenimiento_ordenes')->find($orden), 'recibido');
        $destinos = collect(config('hallazgos.copias', []))->filter(fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL))->unique()->values();
        if ($destinos->isEmpty()) return $respuesta;
        try {
            Mail::to($destinos->all())->send(new MantenimientoAsignado(DB::table('mantenimiento_ordenes')->find($orden), 'equipo de Mantenimiento'));
        } catch (\Throwable $e) {
            report($e);
            return $respuesta->with('warning', 'La orden quedó creada, pero no se pudo enviar el correo de aviso.');
        }
        return $respuesta;
    }
}
