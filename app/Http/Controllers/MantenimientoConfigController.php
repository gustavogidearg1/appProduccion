<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesoMantenimiento;
use App\Services\ChecklistMantenimiento as Checklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
}
