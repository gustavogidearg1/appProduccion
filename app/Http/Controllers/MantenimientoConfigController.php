<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesoMantenimiento;
use App\Services\ChecklistMantenimiento as Checklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use Illuminate\Validation\{Rule, ValidationException};

// Configuración sin programador: tipos de máquina, tipos de registro y checklists con revisiones
// (borrador → vigente → obsoleta). Cada control guarda la definición usada como JSON.
class MantenimientoConfigController extends Controller
{
    use AccesoMantenimiento;

    public function index(Request $q)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $tiposMaquina = DB::table('mantenimiento_tipos_maquina')->where('company_id', $e)->orderBy('nombre')->get();
        $cantidades = DB::table('mantenimiento_maquinas')->where('company_id', $e)->whereNotNull('tipo_maquina_id')->groupBy('tipo_maquina_id')->selectRaw('tipo_maquina_id, count(*) as n')->pluck('n', 'tipo_maquina_id');
        $tiposRegistro = DB::table('mantenimiento_tipos_registro')->where('company_id', $e)->orderBy('nombre')->get();
        $checklists = DB::table('mantenimiento_checklists as c')->leftJoin('mantenimiento_tipos_registro as t', 't.id', '=', 'c.tipo_registro_id')
            ->leftJoin('mantenimiento_tipos_maquina as tm', 'tm.id', '=', 'c.tipo_maquina_id')->leftJoin('mantenimiento_maquinas as m', 'm.id', '=', 'c.maquina_id')
            ->where('c.company_id', $e)->select('c.*', 't.nombre as tipo_nombre', 'tm.nombre as tipo_maquina_nombre', 'm.numero as maquina_numero', 'm.nombre as maquina_nombre')->orderBy('c.nombre')->get();
        $revisiones = DB::table('mantenimiento_checklist_revisiones')->whereIn('checklist_id', $checklists->pluck('id'))->whereIn('estado', ['borrador', 'vigente'])->get()->groupBy('checklist_id');
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')->orderBy('numero')->get(['id', 'numero', 'nombre']);
        return view('mantenimiento.config.index', compact('tiposMaquina', 'cantidades', 'tiposRegistro', 'checklists', 'revisiones', 'maquinas'));
    }

    public function tipoMaquinaGuardar(Request $q, ?int $id = null)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate(['nombre' => ['required', 'string', 'max:120', Rule::unique('mantenimiento_tipos_maquina')->where('company_id', $e)->ignore($id)], 'descripcion' => 'nullable|string|max:5000']);
        $d['activo'] = $q->boolean('activo', true);
        DB::transaction(function () use ($q, $id, $d, $e) {
            if ($id) {
                $t = DB::table('mantenimiento_tipos_maquina')->where('company_id', $e)->where('id', $id)->lockForUpdate()->first(); abort_unless($t, 404); $this->version($q, $t);
                DB::table('mantenimiento_tipos_maquina')->where('id', $id)->update($d + ['version' => $t->version + 1, 'updated_at' => now()]);
            } else {
                $id = DB::table('mantenimiento_tipos_maquina')->insertGetId($d + ['company_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->historial($q, 'tipo_maquina', $id, 'guardado', $d['nombre']);
        });
        return back()->with('success', 'Tipo de máquina guardado.');
    }

    public function tipoRegistroGuardar(Request $q, ?int $id = null)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate([
            'nombre' => ['required', 'string', 'max:160', Rule::unique('mantenimiento_tipos_registro')->where('company_id', $e)->ignore($id)],
            'descripcion' => 'nullable|string|max:5000', 'norma' => 'nullable|string|max:255', 'ayuda' => 'nullable|string|max:5000',
            'quien_completa' => ['required', Rule::in(array_keys(Checklist::QUIEN))],
            'periodicidad_unidad' => ['nullable', Rule::in(array_keys(Checklist::UNIDADES))],
            'periodicidad_valor' => 'nullable|integer|min:1|max:100000',
        ]);
        foreach (['es_ley', 'obligatorio', 'exige_firma', 'exige_adjunto', 'requiere_habilitacion', 'activo'] as $b) $d[$b] = $q->boolean($b);
        if (!$d['periodicidad_unidad']) $d['periodicidad_valor'] = null;
        if ($d['es_ley'] && !$d['norma']) return back()->withInput()->withErrors(['norma' => 'Si es obligación legal, indicá la norma o ley de origen (aunque sea "a confirmar").']);
        $nuevas = 0;
        DB::transaction(function () use ($q, &$id, $d, $e, &$nuevas) {
            if (!$id) {
                $id = DB::table('mantenimiento_tipos_registro')->insertGetId($d + ['company_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
                $this->historial($q, 'tipo_registro', $id, 'creado', $d['nombre']); return;
            }
            $t = DB::table('mantenimiento_tipos_registro')->where('company_id', $e)->where('id', $id)->lockForUpdate()->first(); abort_unless($t, 404); $this->version($q, $t);
            DB::table('mantenimiento_tipos_registro')->where('id', $id)->update($d + ['version' => $t->version + 1, 'updated_at' => now()]);
            $critico = (bool) $t->es_ley !== $d['es_ley'] || $t->periodicidad_unidad !== $d['periodicidad_unidad'] || (string) $t->periodicidad_valor !== (string) $d['periodicidad_valor'];
            $this->historial($q, 'tipo_registro', $id, 'modificado', $critico ? 'Cambio de obligación legal o periodicidad' : null);
            if (!$critico) return;
            // Cambiar "es ley" o la periodicidad exige una revisión nueva de cada checklist que lo usa.
            $tipo = DB::table('mantenimiento_tipos_registro')->find($id);
            foreach (DB::table('mantenimiento_checklists')->where('tipo_registro_id', $id)->pluck('id') as $cid) {
                if ($this->nuevaRevision($q, $cid, $tipo)) { $nuevas++; continue; }
                // Ya había borrador: se actualiza su copia del tipo para que al publicarse quede el cambio.
                $b = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $cid)->where('estado', 'borrador')->first();
                $contenido = json_decode($b->contenido, true); $contenido['tipo'] = Checklist::snapshotTipo($tipo);
                DB::table('mantenimiento_checklist_revisiones')->where('id', $b->id)->update(['contenido' => json_encode($contenido, JSON_UNESCAPED_UNICODE), 'version' => $b->version + 1, 'updated_at' => now()]);
                $nuevas++;
            }
        });
        $msg = 'Tipo de registro guardado.'.($nuevas ? " Quedaron {$nuevas} checklists con revisión en borrador por el cambio de obligación legal o periodicidad: revisalas y publicalas." : '');
        return back()->with('success', $msg);
    }

    public function checklistCrear(Request $q)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $this->datosChecklist($q, $e);
        $id = DB::transaction(function () use ($q, $d, $e) {
            $id = DB::table('mantenimiento_checklists')->insertGetId($d + ['company_id' => $e, 'created_at' => now(), 'updated_at' => now()]);
            $tipo = DB::table('mantenimiento_tipos_registro')->find($d['tipo_registro_id']);
            DB::table('mantenimiento_checklist_revisiones')->insert(['checklist_id' => $id, 'numero' => 1, 'estado' => 'borrador', 'contenido' => json_encode(['tipo' => Checklist::snapshotTipo($tipo), 'items' => []], JSON_UNESCAPED_UNICODE), 'preparado_por' => $q->user()->id, 'preparado_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
            $this->historial($q, 'checklist', $id, 'creado', $d['nombre']);
            return $id;
        });
        return redirect()->route('mantenimiento.config.checklist', $id)->with('success', 'Checklist creado. Cargá los ítems y publicalo.');
    }

    public function checklistGuardar(Request $q, int $id)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $this->datosChecklist($q, $e, $id);
        DB::transaction(function () use ($q, $id, $d, $e) {
            $c = $this->checklistDe($e, $id, true); $this->version($q, $c);
            DB::table('mantenimiento_checklists')->where('id', $id)->update($d + ['version' => $c->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'checklist', $id, 'modificado', 'Alcance: '.$d['alcance'].($d['activo'] ? '' : ' · desactivado'));
        });
        return back()->with('success', 'Checklist guardado.');
    }

    public function checklist(Request $q, int $id)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $c = $this->checklistDe($e, $id);
        $revisiones = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $id)->orderByDesc('numero')->get();
        $borrador = $revisiones->firstWhere('estado', 'borrador');
        $vigente = $revisiones->firstWhere('estado', 'vigente');
        $tiposRegistro = DB::table('mantenimiento_tipos_registro')->where('company_id', $e)->orderBy('nombre')->get(['id', 'nombre']);
        $tiposMaquina = DB::table('mantenimiento_tipos_maquina')->where('company_id', $e)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        $maquinas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->orderBy('numero')->get(['id', 'numero', 'nombre', 'tipo_maquina_id']);
        $historial = DB::table('mantenimiento_historial')->where('company_id', $e)->where('entidad', 'checklist')->where('entidad_id', $id)->orderByDesc('id')->limit(50)->get();
        return view('mantenimiento.config.checklist', compact('c', 'revisiones', 'borrador', 'vigente', 'tiposRegistro', 'tiposMaquina', 'maquinas', 'historial'));
    }

    public function revisionNueva(Request $q, int $id)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $c = $this->checklistDe($e, $id);
        $creada = DB::transaction(fn () => $this->nuevaRevision($q, $id, DB::table('mantenimiento_tipos_registro')->find($c->tipo_registro_id)));
        return back()->with($creada ? 'success' : 'warning', $creada ? 'Nueva revisión en borrador, copiada de la última.' : 'Ya hay una revisión en borrador.');
    }

    public function revisionGuardar(Request $q, int $revision)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $q->validate(['items' => 'nullable|array|max:200', 'items.*.texto' => 'nullable|string|max:255', 'items.*.ayuda_que' => 'nullable|string|max:2000', 'items.*.ayuda_porque' => 'nullable|string|max:2000', 'items.*.ayuda_fuente' => 'nullable|string|max:500']);
        $items = Checklist::normalizarItems($q->input('items', []));
        DB::transaction(function () use ($q, $revision, $e, $items) {
            [$r, $c] = $this->revisionEditable($e, $revision); $this->version($q, $r);
            $tipo = DB::table('mantenimiento_tipos_registro')->find($c->tipo_registro_id);
            DB::table('mantenimiento_checklist_revisiones')->where('id', $r->id)->update(['contenido' => json_encode(['tipo' => Checklist::snapshotTipo($tipo), 'items' => $items], JSON_UNESCAPED_UNICODE), 'preparado_por' => $q->user()->id, 'preparado_nombre' => $q->user()->name, 'version' => $r->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'checklist', $c->id, 'borrador_guardado', 'Revisión '.$r->numero.' · '.count($items).' ítems');
        });
        return back()->with('success', 'Borrador guardado.');
    }

    public function revisionPublicar(Request $q, int $revision)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        DB::transaction(function () use ($q, $revision, $e, $d) {
            [$r, $c] = $this->revisionEditable($e, $revision); $this->version($q, $r);
            $contenido = json_decode($r->contenido, true);
            abort_if(empty($contenido['items']), 422, 'La revisión necesita al menos un ítem para publicarse.');
            DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $c->id)->where('estado', 'vigente')->update(['estado' => 'obsoleta', 'updated_at' => now()]);
            DB::table('mantenimiento_checklist_revisiones')->where('id', $r->id)->update(['estado' => 'vigente', 'motivo' => $d['motivo'], 'aprobado_por' => $q->user()->id, 'aprobado_nombre' => $q->user()->name, 'vigente_desde' => now(), 'version' => $r->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'checklist', $c->id, 'publicada', 'Revisión '.$r->numero.': '.$d['motivo']);
        });
        return back()->with('success', 'Revisión publicada. Los controles nuevos usan esta versión; los anteriores conservan la suya.');
    }

    // Edición punto por punto (como en Calidad): el primer cambio crea la copia de trabajo (borrador)
    // y la revisión con su motivo se completa una sola vez al publicar.
    public function puntoForm(Request $q, int $id, ?string $clave = null)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $c = $this->checklistDe($e, $id);
        $r = $this->revisionBase($id);
        $items = $r ? (json_decode($r->contenido, true)['items'] ?? []) : [];
        $indice = $clave === null ? null : collect($items)->search(fn ($i) => $i['clave'] === $clave);
        abort_if($clave !== null && $indice === false, 404);
        $item = $indice === null ? ['tipo' => 'ok_nook', 'obligatorio' => true, 'es_ley' => !empty(json_decode($r->contenido ?? '{}', true)['tipo']['es_ley'])] : $items[$indice];
        $orden = $indice === null ? count($items) + 1 : $indice + 1;
        $base = $r ? $r->id.'-'.$r->version : '0-0';
        return view('mantenimiento.config.punto', compact('c', 'r', 'item', 'clave', 'orden', 'base') + ['total' => count($items)]);
    }

    public function puntoGuardar(Request $q, int $id, ?string $clave = null)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate([
            'base' => 'required|string|max:50', 'texto' => 'required|string|max:255',
            'tipo' => ['required', Rule::in(array_keys(Checklist::TIPOS_ITEM))], 'orden' => 'required|integer|min:1|max:500',
            'unidad' => 'nullable|string|max:20', 'min' => 'nullable|numeric', 'max' => 'nullable|numeric',
            'fallas' => 'nullable|string|max:2000',
            'ayuda_que' => 'nullable|string|max:2000', 'ayuda_porque' => 'nullable|string|max:2000', 'ayuda_fuente' => 'nullable|string|max:500',
        ]);
        DB::transaction(function () use ($q, $id, $e, $clave, $d) {
            [$r, $c, $items] = $this->copiaDeTrabajo($q, $e, $id, $d['base']);
            $nuevo = ['texto' => $d['texto'], 'tipo' => $d['tipo'], 'unidad' => $d['unidad'] ?? '', 'min' => $d['min'] ?? '', 'max' => $d['max'] ?? '',
                'es_ley' => $q->boolean('es_ley'), 'obligatorio' => $q->boolean('obligatorio'), 'fallas' => $d['fallas'] ?? '',
                'ayuda_que' => $d['ayuda_que'] ?? '', 'ayuda_porque' => $d['ayuda_porque'] ?? '', 'ayuda_fuente' => $d['ayuda_fuente'] ?? ''];
            if ($clave !== null) {
                $i = collect($items)->search(fn ($x) => $x['clave'] === $clave);
                abort_if($i === false, 404, 'El punto ya no existe en la copia de trabajo.');
                $nuevo['clave'] = $clave;
                array_splice($items, $i, 1);
            }
            array_splice($items, min((int) $d['orden'], count($items) + 1) - 1, 0, [$nuevo]);
            $this->guardarItems($q, $r, $c, $items, ($clave === null ? 'Punto agregado: ' : 'Punto modificado: ').$d['texto']);
        });
        return redirect()->route('mantenimiento.config.checklist', $id)->with('success', 'Punto guardado en la copia de trabajo. Cuando termines, publicá la revisión con su motivo.');
    }

    public function puntoQuitar(Request $q, int $id, string $clave)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate(['base' => 'required|string|max:50']);
        DB::transaction(function () use ($q, $id, $e, $clave, $d) {
            [$r, $c, $items] = $this->copiaDeTrabajo($q, $e, $id, $d['base']);
            $i = collect($items)->search(fn ($x) => $x['clave'] === $clave);
            abort_if($i === false, 404);
            $texto = $items[$i]['texto'];
            array_splice($items, $i, 1);
            $this->guardarItems($q, $r, $c, $items, 'Punto quitado: '.$texto);
        });
        return redirect()->route('mantenimiento.config.checklist', $id)->with('success', 'Punto quitado de la copia de trabajo. Los controles ya firmados conservan su versión.');
    }

    // Revisión que se muestra y edita: el borrador si existe; si no, la vigente o la última.
    private function revisionBase(int $checklistId)
    {
        $revs = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $checklistId)->orderByDesc('numero')->get();
        return $revs->firstWhere('estado', 'borrador') ?? $revs->firstWhere('estado', 'vigente') ?? $revs->first();
    }

    private function copiaDeTrabajo(Request $q, int $e, int $id, string $base): array
    {
        $c = $this->checklistDe($e, $id, true);
        $actual = $this->revisionBase($id);
        if (($actual ? $actual->id.'-'.$actual->version : '0-0') !== $base) {
            throw \Illuminate\Validation\ValidationException::withMessages(['base' => 'Otro usuario cambió este checklist mientras editabas. Volvé a abrir el punto y repetí el cambio.']);
        }
        $this->nuevaRevision($q, $id, DB::table('mantenimiento_tipos_registro')->find($c->tipo_registro_id));
        $r = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $id)->where('estado', 'borrador')->lockForUpdate()->first();
        return [$r, $c, json_decode($r->contenido, true)['items'] ?? []];
    }

    private function guardarItems(Request $q, object $r, object $c, array $items, string $detalle): void
    {
        $items = Checklist::normalizarItems($items);
        $tipo = DB::table('mantenimiento_tipos_registro')->find($c->tipo_registro_id);
        DB::table('mantenimiento_checklist_revisiones')->where('id', $r->id)->update(['contenido' => json_encode(['tipo' => Checklist::snapshotTipo($tipo), 'items' => $items], JSON_UNESCAPED_UNICODE), 'preparado_por' => $q->user()->id, 'preparado_nombre' => $q->user()->name, 'version' => $r->version + 1, 'updated_at' => now()]);
        $this->historial($q, 'checklist', $c->id, 'borrador_guardado', 'Revisión '.$r->numero.' · '.$detalle);
    }

    private function datosChecklist(Request $q, int $e, ?int $id = null): array
    {
        $d = $q->validate([
            'nombre' => ['required', 'string', 'max:160', Rule::unique('mantenimiento_checklists')->where('company_id', $e)->ignore($id)],
            'tipo_registro_id' => ['required', 'integer', Rule::exists('mantenimiento_tipos_registro', 'id')->where('company_id', $e)],
            'alcance' => ['required', Rule::in(['maquina', 'tipo_maquina'])],
            'maquina_id' => ['nullable', 'required_if:alcance,maquina', 'integer', Rule::exists('mantenimiento_maquinas', 'id')->where('company_id', $e)],
            'tipo_maquina_id' => ['nullable', 'required_if:alcance,tipo_maquina', 'integer', Rule::exists('mantenimiento_tipos_maquina', 'id')->where('company_id', $e)],
        ]);
        if ($d['alcance'] === 'maquina') $d['tipo_maquina_id'] = null; else $d['maquina_id'] = null;
        $d['activo'] = $q->boolean('activo', true);
        return $d;
    }

    private function checklistDe(int $e, int $id, bool $lock = false)
    {
        $b = DB::table('mantenimiento_checklists')->where('company_id', $e)->where('id', $id);
        $c = ($lock ? $b->lockForUpdate() : $b)->first(); abort_unless($c, 404);
        return $c;
    }

    private function revisionEditable(int $e, int $revision): array
    {
        $r = DB::table('mantenimiento_checklist_revisiones')->where('id', $revision)->lockForUpdate()->first(); abort_unless($r, 404);
        $c = $this->checklistDe($e, $r->checklist_id);
        abort_unless($r->estado === 'borrador', 422, 'Solo se edita o publica una revisión en borrador. Creá una revisión nueva.');
        return [$r, $c];
    }

    // Crea un borrador copiando la última revisión. Devuelve false si ya había un borrador.
    private function nuevaRevision(Request $q, int $checklistId, object $tipo): bool
    {
        $ultima = DB::table('mantenimiento_checklist_revisiones')->where('checklist_id', $checklistId)->lockForUpdate()->orderByDesc('numero')->first();
        if ($ultima && $ultima->estado === 'borrador') return false;
        $contenido = $ultima ? json_decode($ultima->contenido, true) : ['items' => []];
        $contenido['tipo'] = Checklist::snapshotTipo($tipo);
        DB::table('mantenimiento_checklist_revisiones')->insert(['checklist_id' => $checklistId, 'numero' => ($ultima->numero ?? 0) + 1, 'estado' => 'borrador', 'contenido' => json_encode($contenido, JSON_UNESCAPED_UNICODE), 'preparado_por' => $q->user()->id, 'preparado_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
        $this->historial($q, 'checklist', $checklistId, 'revision_nueva', 'Revisión '.(($ultima->numero ?? 0) + 1));
        return true;
    }

    // ===== Datos faltantes: completar en tandas lo que hoy figura "sin dato" =====

    // Tareas preventivas activas de máquinas activas que no tienen registro ni fecha inicial: la app no sabe cuándo tocan.
    private function tareasSinFecha(int $e)
    {
        return DB::table('mantenimiento_tareas as t')->join('mantenimiento_maquinas as m', 'm.id', '=', 't.maquina_id')
            ->where('m.company_id', $e)->where('m.estado', 'activa')->where('t.activa', true)->whereNull('t.fecha_inicial')->whereNull('t.fecha_programada')
            ->whereNotExists(fn ($s) => $s->from('mantenimiento_registros as r')->whereColumn('r.tarea_id', 't.id')->whereNull('r.anulado_en'));
    }

    private function maquinasIncompletas(int $e)
    {
        return DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa')
            ->where(fn ($b) => $b->whereNull('tipo_maquina_id')->orWhereNull('serie')->orWhere('serie', '')->orWhereNull('modelo')->orWhere('modelo', '')->orWhereNull('anio')->orWhereNull('horometro'));
    }

    public function datos(Request $q)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $q->validate(['vista' => 'nullable|in:preventivos,maquinas', 'tipo' => 'nullable|string|max:20', 'buscar' => 'nullable|string|max:100']);
        $vista = $q->input('vista', 'preventivos');
        $tipos = DB::table('mantenimiento_tipos_maquina')->where('company_id', $e)->where('activo', true)->orderBy('nombre')->get(['id', 'nombre']);
        $filtrar = function ($b, string $p = '') use ($q) {
            if ($q->input('tipo') === 'sin') $b->whereNull($p.'tipo_maquina_id');
            elseif ($q->filled('tipo')) $b->where($p.'tipo_maquina_id', (int) $q->input('tipo'));
            if ($q->filled('buscar')) { $v = '%'.trim($q->input('buscar')).'%'; $b->where(fn ($w) => $w->where($p.'numero', 'like', $v)->orWhere($p.'nombre', 'like', $v)); }
            return $b;
        };
        $activas = DB::table('mantenimiento_maquinas')->where('company_id', $e)->where('estado', 'activa');
        $totalTareas = DB::table('mantenimiento_tareas as t')->join('mantenimiento_maquinas as m', 'm.id', '=', 't.maquina_id')->where('m.company_id', $e)->where('m.estado', 'activa')->where('t.activa', true)->count();
        $avance = [
            'tareas_total' => $totalTareas, 'tareas_sin' => $this->tareasSinFecha($e)->count(),
            'maquinas_total' => (clone $activas)->count(), 'maquinas_sin_tipo' => (clone $activas)->whereNull('tipo_maquina_id')->count(),
            'maquinas_incompletas' => $this->maquinasIncompletas($e)->count(),
        ];
        $tareas = collect(); $maquinas = null;
        if ($vista === 'preventivos') {
            // Se pagina por equipo para poder completar todas sus tareas juntas.
            $ids = $filtrar($this->tareasSinFecha($e), 'm.')->select('m.id', 'm.numero')->distinct();
            $maquinas = DB::query()->fromSub($ids, 'x')->orderByRaw('LENGTH(numero), numero')->paginate(15)->withQueryString();
            $detalle = DB::table('mantenimiento_maquinas as m')->leftJoin('mantenimiento_tipos_maquina as tm', 'tm.id', '=', 'm.tipo_maquina_id')
                ->whereIn('m.id', collect($maquinas->items())->pluck('id'))->get(['m.id', 'm.numero', 'm.nombre', 'tm.nombre as tipo_nombre'])->keyBy('id');
            $tareas = $this->tareasSinFecha($e)->whereIn('t.maquina_id', $detalle->keys())->orderBy('t.nombre')
                ->get(['t.id', 't.maquina_id', 't.nombre', 't.instrucciones', 't.frecuencia_dias', 't.frecuencia_detalle', 't.version'])->groupBy('maquina_id');
            $maquinas->setCollection(collect($maquinas->items())->map(fn ($x) => $detalle[$x->id]));
        } else {
            $maquinas = $filtrar($this->maquinasIncompletas($e))->orderByRaw('LENGTH(numero), numero')->paginate(20)->withQueryString();
        }
        return view('mantenimiento.datos', compact('vista', 'tipos', 'avance', 'tareas', 'maquinas') + ['editarMant' => true]);
    }

    // Una tarea: "se hizo por última vez el ..." (la próxima sale de la frecuencia) o "no se sabe: hacerla por primera vez el ...".
    public function datosTarea(Request $q, int $tarea)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate(['modo' => 'required|in:ultima,proxima', 'fecha' => ['required', 'date_format:Y-m-d', $q->input('modo') === 'ultima' ? 'before_or_equal:today' : 'after_or_equal:today'], 'version' => 'required|integer'],
            ['fecha.before_or_equal' => 'La última vez no puede ser una fecha futura.', 'fecha.after_or_equal' => 'La primera vez tiene que ser hoy o más adelante.', 'fecha.required' => 'Elegí la fecha.']);
        $proxima = DB::transaction(function () use ($q, $e, $tarea, $d) {
            $t = $this->tareasSinFecha($e)->where('t.id', $tarea)->lockForUpdate()->first(['t.*']);
            if (!$t) throw ValidationException::withMessages(['fecha' => 'Esta tarea ya tiene fecha o un registro. Recargá la página.']);
            $this->version($q, $t);
            if ($d['modo'] === 'ultima') {
                if (!$t->frecuencia_dias) throw ValidationException::withMessages(['modo' => 'Esta tarea no tiene frecuencia en días: indicá cuándo hacerla por primera vez.']);
                $proxima = CarbonImmutable::parse($d['fecha'])->addDays($t->frecuencia_dias)->toDateString();
                $detalle = 'Última vez informada: '.CarbonImmutable::parse($d['fecha'])->format('d/m/Y').'. Próxima: '.CarbonImmutable::parse($proxima)->format('d/m/Y').'.';
            } else {
                $proxima = $d['fecha'];
                $detalle = 'No se sabe cuándo se hizo. Primera vez: '.CarbonImmutable::parse($proxima)->format('d/m/Y').'.';
            }
            DB::table('mantenimiento_tareas')->where('id', $t->id)->update(['fecha_inicial' => $proxima, 'version' => $t->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'tarea', $t->id, 'fecha_completada', $detalle);
            return $proxima;
        });
        $texto = 'Guardado. Próxima: '.CarbonImmutable::parse($proxima)->format('d/m/Y').'.';
        return $q->expectsJson() ? response()->json(['ok' => true, 'mensaje' => $texto]) : back()->with('success', $texto);
    }

    // Todas las tareas sin fecha de un equipo: hacerlas por primera vez el mismo día.
    public function datosTareasEquipo(Request $q, int $maquina)
    {
        $this->escritura($q); $e = $this->empresa($q); $this->equipo($q, $maquina);
        $d = $q->validate(['fecha' => 'required|date_format:Y-m-d|after_or_equal:today'], ['fecha.after_or_equal' => 'La primera vez tiene que ser hoy o más adelante.', 'fecha.required' => 'Elegí la fecha.']);
        $n = DB::transaction(function () use ($q, $e, $maquina, $d) {
            $ts = $this->tareasSinFecha($e)->where('t.maquina_id', $maquina)->lockForUpdate()->get(['t.id', 't.version']);
            foreach ($ts as $t) {
                DB::table('mantenimiento_tareas')->where('id', $t->id)->update(['fecha_inicial' => $d['fecha'], 'version' => $t->version + 1, 'updated_at' => now()]);
                $this->historial($q, 'tarea', $t->id, 'fecha_completada', 'No se sabe cuándo se hizo. Primera vez: '.CarbonImmutable::parse($d['fecha'])->format('d/m/Y').' (todas las del equipo).');
            }
            return $ts->count();
        });
        $texto = $n ? "Guardado: $n ".($n === 1 ? 'tarea' : 'tareas').' para el '.CarbonImmutable::parse($d['fecha'])->format('d/m/Y').'.' : 'Este equipo ya no tenía tareas sin fecha.';
        return $q->expectsJson() ? response()->json(['ok' => true, 'mensaje' => $texto, 'cantidad' => $n]) : back()->with('success', $texto);
    }

    // Tipo, serie, modelo, año y horómetro de una máquina. Lo que se deja vacío queda "sin dato".
    public function datosMaquina(Request $q, int $maquina)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $d = $q->validate([
            'tipo_maquina_id' => ['nullable', 'integer', Rule::exists('mantenimiento_tipos_maquina', 'id')->where('company_id', $e)],
            'serie' => 'nullable|string|max:120', 'modelo' => 'nullable|string|max:120',
            'anio' => 'nullable|integer|between:1900,'.now()->year, 'horometro' => 'nullable|numeric|min:0|max:9999999', 'version' => 'required|integer',
        ], ['anio.between' => 'El año tiene que estar entre 1900 y '.now()->year.'.']);
        $version = DB::transaction(function () use ($q, $maquina, $d) {
            $m = $this->equipo($q, $maquina, true); $this->version($q, $m);
            $nuevo = ['tipo_maquina_id' => $d['tipo_maquina_id'] ?? null, 'serie' => trim((string) ($d['serie'] ?? '')) ?: null, 'modelo' => trim((string) ($d['modelo'] ?? '')) ?: null, 'anio' => $d['anio'] ?? null, 'horometro' => $d['horometro'] ?? null];
            $cambios = [];
            foreach ($nuevo as $k => $v) if ((string) $m->$k !== (string) $v && !(is_numeric($m->$k) && is_numeric($v) && (float) $m->$k === (float) $v)) $cambios[] = $k.': '.($m->$k ?? 'sin dato').' → '.($v ?? 'sin dato');
            if (!$cambios) return $m->version;
            $extra = in_array('horometro', array_map(fn ($c) => strstr($c, ':', true), $cambios), true) ? ['horometro_fecha' => $nuevo['horometro'] === null ? null : today()->toDateString()] : [];
            DB::table('mantenimiento_maquinas')->where('id', $m->id)->update($nuevo + $extra + ['version' => $m->version + 1, 'updated_at' => now()]);
            $this->historial($q, 'maquina', $m->id, 'datos_completados', implode('; ', $cambios));
            return $m->version + 1;
        });
        return $q->expectsJson() ? response()->json(['ok' => true, 'mensaje' => 'Guardado.', 'version' => $version]) : back()->with('success', 'Datos de la máquina guardados.');
    }
}
