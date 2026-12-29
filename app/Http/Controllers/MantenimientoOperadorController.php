<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AccesoMantenimiento;
use App\Models\User;
use App\Services\ChecklistMantenimiento as Checklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Operadores habilitados para autoelevador (cada uno con su usuario) y documentos de la ficha de máquina.
class MantenimientoOperadorController extends Controller
{
    use AccesoMantenimiento;

    public function index(Request $q)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $usuarios = User::where('company_id', $e)->where('activo', true)->orderBy('name')->get(['id', 'name']);
        $operadores = DB::table('mantenimiento_operadores')->where('company_id', $e)->get()->keyBy('user_id');
        $filas = $usuarios->map(function ($u) use ($operadores) {
            $op = $operadores[$u->id] ?? null;
            return (object) ['user' => $u, 'op' => $op, 'vencimientos' => $op ? Checklist::vencimientos($op) : []];
        })->sortByDesc(fn ($f) => $f->op?->habilitado_autoelevador ? 1 : 0)->values();
        $alerta = fn ($f, array $estados) => $f->op?->habilitado_autoelevador && collect($f->vencimientos)->contains(fn ($v) => in_array($v['estado'], $estados));
        $alertas = $filas->filter(fn ($f) => $alerta($f, ['vencido', 'proximo', 'sin_dato']))->count();
        $total = $filas->count();
        $buscar = Str::lower(trim((string) $q->input('buscar')));
        $filas = $filas->filter(function ($f) use ($q, $buscar, $alerta) {
            if ($buscar !== '' && !Str::contains(Str::lower(Str::ascii($f->user->name)), Str::lower(Str::ascii($buscar)))) return false;
            return match ($q->input('estado')) {
                'habilitados' => (bool) $f->op?->habilitado_autoelevador,
                'no_habilitados' => !$f->op?->habilitado_autoelevador,
                'alertas' => $alerta($f, ['vencido', 'proximo', 'sin_dato']),
                'vencidos' => $alerta($f, ['vencido']),
                'sin_dato' => $alerta($f, ['sin_dato']),
                default => true,
            };
        })->values();
        return view('mantenimiento.operadores', compact('filas', 'alertas', 'total'));
    }

    public function guardar(Request $q, int $usuario)
    {
        $this->escritura($q); $e = $this->empresa($q);
        $u = User::where('company_id', $e)->where('activo', true)->find($usuario); abort_unless($u, 404);
        $d = $q->validate(['fecha_capacitacion' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'vencimiento_revalidacion' => 'nullable|date_format:Y-m-d', 'vencimiento_apto_medico' => 'nullable|date_format:Y-m-d', 'vencimiento_credencial' => 'nullable|date_format:Y-m-d', 'observaciones' => 'nullable|string|max:2000']);
        $d['habilitado_autoelevador'] = $q->boolean('habilitado_autoelevador');
        DB::transaction(function () use ($q, $u, $d, $e) {
            $op = DB::table('mantenimiento_operadores')->where('company_id', $e)->where('user_id', $u->id)->lockForUpdate()->first();
            if ($op) {
                $this->version($q, $op);
                DB::table('mantenimiento_operadores')->where('id', $op->id)->update($d + ['user_nombre' => $u->name, 'version' => $op->version + 1, 'updated_at' => now()]);
                $id = $op->id;
            } else {
                $id = DB::table('mantenimiento_operadores')->insertGetId($d + ['company_id' => $e, 'user_id' => $u->id, 'user_nombre' => $u->name, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->historial($q, 'operador', $id, $d['habilitado_autoelevador'] ? 'habilitado' : 'no_habilitado', $u->name);
        });
        return back()->with('success', 'Datos de '.$u->name.' guardados.');
    }

    public function documentoCrear(Request $q, int $maquina)
    {
        $this->escritura($q); $m = $this->equipo($q, $maquina);
        $d = $q->validate(['titulo' => 'required|string|max:255', 'tipo' => ['required', Rule::in(array_keys(Checklist::DOCUMENTOS))], 'url' => 'nullable|required_without:archivo|url:http,https|max:1000', 'archivo' => 'nullable|required_without:url|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
            'emisor' => 'nullable|string|max:255', 'fecha_emision' => 'nullable|date_format:Y-m-d', 'vencimiento' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_emision', 'renueva' => 'nullable|integer']);
        // Renovar: el documento anterior debe ser de este equipo y estar vigente (ni anulado ni ya reemplazado).
        $anterior = null;
        if (!empty($d['renueva'])) {
            $anterior = DB::table('mantenimiento_maquina_documentos')->where('maquina_id', $m->id)->where('id', $d['renueva'])->whereNull('anulado_en')->whereNull('reemplazado_en')->first();
            if (!$anterior) throw ValidationException::withMessages(['renueva' => 'El documento a renovar ya no está vigente. Recargá la ficha.']);
        }
        $ruta = null;
        if ($q->hasFile('archivo')) { $ruta = $q->file('archivo')->store('mantenimiento/documentos', 'local'); abort_unless($ruta, 500, 'No se pudo guardar el archivo.'); }
        try {
            DB::transaction(function () use ($q, $m, $d, $ruta, $anterior) {
                $id = DB::table('mantenimiento_maquina_documentos')->insertGetId(['maquina_id' => $m->id, 'titulo' => $d['titulo'], 'tipo' => $d['tipo'], 'url' => $d['url'] ?? null, 'archivo_ruta' => $ruta, 'archivo_nombre' => $ruta ? mb_substr($q->file('archivo')->getClientOriginalName(), 0, 255) : null,
                    'emisor' => $d['emisor'] ?? null, 'fecha_emision' => $d['fecha_emision'] ?? null, 'vencimiento' => $d['vencimiento'] ?? null, 'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                if ($anterior) {
                    $n = DB::table('mantenimiento_maquina_documentos')->where('id', $anterior->id)->whereNull('reemplazado_en')->whereNull('anulado_en')
                        ->update(['reemplazado_por_id' => $id, 'reemplazado_en' => now(), 'reemplazado_nombre' => $q->user()->name, 'updated_at' => now()]);
                    if ($n !== 1) throw ValidationException::withMessages(['renueva' => 'Otra persona renovó o anuló este documento. Recargá la ficha.']);
                    $this->historial($q, 'maquina', $m->id, 'documento_renovado', $anterior->titulo.' → '.$d['titulo'].($d['vencimiento'] ?? null ? ' (vence '.$d['vencimiento'].')' : ''));
                } else {
                    $this->historial($q, 'maquina', $m->id, 'documento_agregado', $d['titulo'].($d['vencimiento'] ?? null ? ' (vence '.$d['vencimiento'].')' : ''));
                }
            });
        } catch (\Throwable $e) {
            if ($ruta) Storage::disk('local')->delete($ruta);
            throw $e;
        }
        return back()->with('success', $anterior ? 'Documento renovado: el anterior queda en el historial.' : 'Documento agregado a la ficha.');
    }

    public function documentoAnular(Request $q, int $maquina, int $documento)
    {
        $this->escritura($q); $m = $this->equipo($q, $maquina);
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        $doc = DB::table('mantenimiento_maquina_documentos')->where('maquina_id', $m->id)->where('id', $documento)->whereNull('anulado_en')->whereNull('reemplazado_en')->first(); abort_unless($doc, 404);
        DB::table('mantenimiento_maquina_documentos')->where('id', $doc->id)->update(['anulado_en' => now(), 'anulado_nombre' => $q->user()->name, 'motivo_anulacion' => $d['motivo'], 'updated_at' => now()]);
        $this->historial($q, 'maquina', $m->id, 'documento_anulado', $doc->titulo.': '.$d['motivo']);
        return back()->with('success', 'Documento anulado; queda en el historial.');
    }

    public function documento(Request $q, int $maquina, int $documento)
    {
        $m = $this->equipo($q, $maquina);
        $doc = DB::table('mantenimiento_maquina_documentos')->where('maquina_id', $m->id)->where('id', $documento)->first();
        abort_unless($doc && $doc->archivo_ruta && Storage::disk('local')->exists($doc->archivo_ruta), 404);
        return Storage::disk('local')->response($doc->archivo_ruta, $doc->archivo_nombre, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
