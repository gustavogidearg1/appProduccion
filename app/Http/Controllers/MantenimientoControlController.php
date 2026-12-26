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
            ->when($q->filled('desde'), fn ($b) => $b->where('x.fecha', '>=', $q->date('desde')->toDateString()))
            ->when($q->filled('hasta'), fn ($b) => $b->where('x.fecha', '<=', $q->date('hasta')->toDateString()))
            ->select('x.*', 'm.numero', 'm.nombre as maquina_nombre', 'c.nombre as checklist_nombre')->orderByDesc('x.fecha')->orderByDesc('x.id')->paginate(25)->withQueryString();
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->orderBy('numero')->get(['id', 'numero', 'nombre']);
        return view('mantenimiento.controles.index', compact('equipos', 'hechos', 'borradores', 'pendientes', 'sinDecision', 'lista', 'maquinas', 'editar'));
    }

    public function nuevo(Request $q, int $maquina, int $checklist)
    {
        [$m, $c] = $this->aplicable($q, $maquina, $checklist);
        $existente = DB::table('mantenimiento_ejecuciones')->where('maquina_id', $m->id)->where('checklist_id', $c->id)->where('user_id', $q->user()->id)->where('estado', 'borrador')->value('id');
        if ($existente) return redirect()->route('mantenimiento.controles.ver', $existente)->with('warning', 'Tenías este control a medio cargar: seguí desde acá.');
        $contenido = json_decode(DB::table('mantenimiento_checklist_revisiones')->where('id', $c->revision_id)->value('contenido'), true);
        $aviso = $this->habilitacion($q, $contenido['tipo'] ?? []);
        $x = null; $respuestas = collect();
        return view('mantenimiento.controles.form', compact('m', 'c', 'contenido', 'aviso', 'x', 'respuestas'));
    }

    public function crear(Request $q, int $maquina, int $checklist)
    {
        [$m, $c] = $this->aplicable($q, $maquina, $checklist);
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
                    return ['errores' => $errores];
                }
                if (!$completar) {
                    DB::table('mantenimiento_ejecuciones')->where('id', $id)->update($datos);
                    return ['borrador' => true];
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
                if ($noOk) {
                    $c = DB::table('mantenimiento_checklists')->find($x->checklist_id);
                    $detalle = "Control «{$c->nombre}» del ".$q->input('fecha')." por ".$q->user()->name." (control #{$id}).\nÍtems No OK:\n"
                        .collect($noOk)->map(fn ($n) => '- '.$n['item']['texto'].': '.$n['obs'])->implode("\n").($frenar ? "\nEl operador frenó el equipo." : '');
                    $orden = DB::table('mantenimiento_ordenes')->insertGetId(['company_id' => $x->company_id, 'maquina_id' => $x->maquina_id, 'titulo' => mb_substr('No OK en '.$c->nombre.' · '.$m->numero, 0, 255), 'descripcion' => $detalle, 'prioridad' => 'alta', 'estado' => 'pendiente', 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'ejecucion_id' => $id, 'respuesta_id' => count($noOk) === 1 ? DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('item_clave', $noOk[0]['item']['clave'])->value('id') : null, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('mantenimiento_movimientos')->insert(['orden_id' => $orden, 'accion' => 'creada', 'detalle' => $detalle, 'fecha' => today()->toDateString(), 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('mantenimiento_ejecucion_respuestas')->where('ejecucion_id', $id)->where('respuesta', 'no_ok')->update(['orden_id' => $orden]);
                }
                return ['orden' => $orden, 'noOk' => count($noOk), 'frenar' => $frenar];
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($rutas);
            throw $e;
        }
        if (isset($resultado['errores'])) return redirect()->route('mantenimiento.controles.ver', $id)->withErrors($resultado['errores'])->with('warning', 'Se guardó lo cargado como borrador. Completá lo que falta.');
        if (isset($resultado['borrador'])) return redirect()->route('mantenimiento.controles.ver', $id)->with('success', 'Borrador guardado. Podés seguir después desde Controles.');
        $r = redirect()->route('mantenimiento.controles.ver', $id);
        if (!$resultado['orden']) return $r->with('success', 'Control completado y firmado: todo OK.');
        $r->with('success', "Control firmado con {$resultado['noOk']} ítems No OK. Se creó la orden correctiva OT-{$resultado['orden']} con prioridad alta.".($resultado['frenar'] ? ' Equipo frenado hasta que decida el supervisor.' : ' El supervisor debe decidir si el equipo se puede usar.'));
        return $this->avisar($resultado['orden'], $r);
    }

    private function avisar(int $orden, $respuesta)
    {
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
