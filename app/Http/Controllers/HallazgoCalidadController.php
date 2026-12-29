<?php

namespace App\Http\Controllers;

use App\Models\{HallazgoCalidad as H, HallazgoMovimiento, PlanProduccion, UnidadProduccion, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;
use App\Mail\HallazgoAsignado;
use Illuminate\Support\Facades\Mail;

class HallazgoCalidadController extends Controller
{
    private function consulta(Request $q)
    {
        abort_unless($q->user()->activo, 403);
        $consulta = H::query()->where('company_id', $q->user()->company_id);
        // Fuera de Calidad cada uno ve solo los hallazgos que cargó o que tiene asignados.
        if (!$q->user()->puedeVerArea('calidad')) {
            $yo = $q->user()->id;
            $consulta->where(fn ($c) => $c->where('autor_id', $yo)->orWhere('responsable_id', $yo));
        }
        return $consulta;
    }

    public function index(Request $q)
    {
        $q->validate(['estado' => ['nullable', Rule::in(['pendientes', 'todos', ...array_keys(H::ESTADOS)])], 'buscar' => 'nullable|string|max:200']);
        $q->validate(['responsable'=>'nullable|integer|min:1','desde'=>'nullable|date_format:Y-m-d','hasta'=>'nullable|date_format:Y-m-d|after_or_equal:desde']);
        $usuarios = User::where('company_id', $q->user()->company_id)->orderBy('name')->get(['id','name']);
        $consulta = $this->consulta($q)->with(['responsable', 'plan', 'unidad']);
        $estado = $q->input('estado', 'pendientes');
        if ($estado === 'pendientes') $consulta->whereNotIn('estado', ['cerrado', 'anulado']);
        elseif ($estado !== 'todos') $consulta->where('estado', $estado);
        if ($q->filled('buscar')) {
            $texto = $q->string('buscar')->toString();
            $consulta->where(function ($c) use ($texto) {
                $c->where('titulo', 'like', "%$texto%")
                    ->orWhere('numero', $texto)
                    ->orWhereHas('unidad', fn ($u) => $u->where('chasis', 'like', "%$texto%"))
                    ->orWhereHas('plan', fn ($p) => $p->where('numero', $texto));
            });
        }
        if ($q->boolean('mios')) $consulta->where('responsable_id', $q->user()->id);
        if ($q->boolean('vencidos')) $consulta->whereIn('estado', ['abierto', 'en_accion'])->whereDate('fecha_compromiso', '<', today());
        if ($q->filled('responsable')) $consulta->where('responsable_id', $q->integer('responsable'));
        if ($q->filled('desde')) $consulta->whereDate('created_at','>=',$q->input('desde'));
        if ($q->filled('hasta')) $consulta->whereDate('created_at','<=',$q->input('hasta'));
        $porEstado = (clone $consulta)->reorder()->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->pluck('total','estado');
        $porResponsable = (clone $consulta)->reorder()->select('responsable_id', DB::raw('COUNT(*) as total'))->groupBy('responsable_id')->orderByDesc('total')->get();
        $resumen = ['total'=>$porEstado->sum(), 'abiertos'=>(clone $consulta)->whereNotIn('estado',['cerrado','anulado'])->count(),
            'vencidos'=>(clone $consulta)->whereIn('estado',['abierto','en_accion'])->whereDate('fecha_compromiso','<',today())->count(),
            'verificacion_vencida'=>(clone $consulta)->where('estado','por_verificar')->whereDate('fecha_verificacion_prevista','<',today())->count()];
        $evolucion = [];
        $finGrafico = $q->filled('hasta') ? \Carbon\Carbon::parse($q->input('hasta'))->startOfMonth() : today()->startOfMonth();
        for ($i=5; $i>=0; $i--) {
            $mes=$finGrafico->copy()->subMonths($i); $fin=$mes->copy()->addMonth();
            $evolucion[]=['mes'=>$mes->format('m/Y'), 'creados'=>(clone $consulta)->where('created_at','>=',$mes)->where('created_at','<',$fin)->count(),
                'cerrados'=>(clone $consulta)->where('estado','cerrado')->where('verificado_en','>=',$mes)->where('verificado_en','<',$fin)->count()];
        }
        $hallazgos = $consulta->latest('id')->paginate(25)->withQueryString();
        return view('calidad.hallazgos.index', compact('hallazgos', 'estado', 'usuarios', 'porEstado', 'porResponsable', 'resumen', 'evolucion'));
    }

    public function create(Request $q)
    {
        $this->consulta($q);
        $usuarios = User::where('activo', true)->where('company_id', $q->user()->company_id)->orderBy('name')->get(['id', 'name', 'email']);
        return view('calidad.hallazgos.crear', compact('usuarios'));
    }

    public function store(Request $q)
    {
        $this->consulta($q);
        $d = $q->validate([
            'tipo' => ['required', Rule::in(array_keys(H::TIPOS))],
            'origen' => ['required', Rule::in(H::ORIGENES)],
            'titulo' => 'required|string|max:200', 'descripcion' => 'required|string|max:10000',
            'responsable_id' => 'required|integer', 'numero_plan' => 'nullable|integer|min:1',
            'chasis' => 'nullable|string|max:100', 'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        abort_unless(User::whereKey($d['responsable_id'])->where('activo', true)->where('company_id', $q->user()->company_id)->exists(), 422, 'Elegí un responsable activo de la empresa.');
        $plan = !empty($d['numero_plan']) ? PlanProduccion::where('numero', $d['numero_plan'])->first() : null;
        if (!empty($d['numero_plan']) && !$plan) return back()->withInput()->withErrors(['numero_plan' => 'No existe ese plan.']);
        $unidad = null;
        if (!empty($d['chasis'])) {
            $unidades = UnidadProduccion::where('chasis', $d['chasis'])->when($plan, fn ($c) => $c->whereHas('planProducto', fn ($p) => $p->where('plan_produccion_id', $plan->id)))->limit(2)->get();
            if ($unidades->count() !== 1) return back()->withInput()->withErrors(['chasis' => 'No se encontró un chasis único. Revisá el número e indicá el plan.']);
            $unidad = $unidades->first();
            $plan = $unidad->planProducto->plan;
        }
        $foto = $q->file('foto')?->store('hallazgos', 'local');
        try {
            $h = DB::transaction(function () use ($q, $d, $plan, $unidad, $foto) {
                $seq = DB::table('calidad_hallazgo_secuencias')->where('tipo', $d['tipo'])->lockForUpdate()->first();
                DB::table('calidad_hallazgo_secuencias')->where('tipo', $d['tipo'])->update(['ultimo' => $seq->ultimo + 1]);
                $h = H::create([
                    'tipo' => $d['tipo'], 'numero' => $seq->ultimo + 1, 'origen' => $d['origen'],
                    'titulo' => $d['titulo'], 'descripcion' => $d['descripcion'],
                    'autor_id' => $q->user()->id, 'responsable_id' => $d['responsable_id'], 'company_id' => $q->user()->company_id,
                    'plan_produccion_id' => $plan?->id, 'unidad_produccion_id' => $unidad?->id, 'estado' => 'abierto',
                ]);
                $h->historial()->create(['usuario_id' => $q->user()->id, 'accion' => 'registro', 'estado_nuevo' => 'abierto', 'detalle' => $d['descripcion'], 'foto' => $foto]);
                return $h;
            });
        } catch (\Throwable $e) { if ($foto) Storage::disk('local')->delete($foto); throw $e; }
        $respuesta = redirect()->route('hallazgos.show', $h)->with('success', 'Hallazgo registrado y asignado.');
        $h->load(['responsable', 'autor', 'plan', 'unidad']);
        if (!filter_var($h->responsable?->email, FILTER_VALIDATE_EMAIL)) {
            return $respuesta->with('warning', 'El hallazgo quedó guardado, pero el responsable no tiene un correo válido. No se envió el aviso.');
        }
        try {
            $copias = collect(config('hallazgos.copias', []))->push($h->autor?->email)->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))
                ->reject(fn ($email) => strcasecmp($email, $h->responsable->email) === 0)->unique()->values()->all();
            Mail::to($h->responsable->email)->cc($copias)->send(new HallazgoAsignado($h));
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                return $respuesta->with('warning', 'El correo se preparó en modo de prueba; no se envió a los destinatarios. Falta configurar el servicio de correo.');
            }
            return $respuesta->with('success', 'Hallazgo registrado. El aviso se envió al servicio de correo para el responsable y las copias configuradas.');
        } catch (\Throwable $e) {
            report($e);
            return $respuesta->with('warning', 'El hallazgo quedó guardado, pero no se pudo enviar el correo. Revisá la configuración de correo; no vuelvas a cargar el hallazgo.');
        }
    }

    public function show(Request $q, int $hallazgo)
    {
        $h = $this->consulta($q)->with(['autor', 'responsable', 'plan', 'unidad', 'historial.usuario'])->findOrFail($hallazgo);
        return view('calidad.hallazgos.ver', compact('h'));
    }

    public function editar(Request $q, int $hallazgo)
    {
        $h = $this->consulta($q)->with(['plan', 'unidad', 'responsable', 'historial'])->findOrFail($hallazgo);
        abort_unless((int) $h->autor_id === (int) $q->user()->id, 403);
        abort_if(in_array($h->estado, ['cerrado', 'anulado'], true), 409, 'No se puede editar un hallazgo cerrado o anulado.');
        $usuarios = User::where('company_id', $q->user()->company_id)->where('activo', true)->orderBy('name')->get(['id', 'name', 'email']);
        return view('calidad.hallazgos.editar', compact('h', 'usuarios'));
    }

    public function guardarEdicion(Request $q, int $hallazgo)
    {
        $h = $this->consulta($q)->findOrFail($hallazgo);
        abort_unless((int) $h->autor_id === (int) $q->user()->id, 403);
        $d = $q->validate([
            'titulo' => 'required|string|max:200', 'descripcion' => 'required|string|max:10000',
            'origen' => ['required', Rule::in(H::ORIGENES)],
            'responsable_id' => 'required|integer', 'numero_plan' => 'nullable|integer|min:1',
            'chasis' => 'nullable|string|max:100', 'motivo' => 'required|string|max:1000', 'version' => 'required|integer',
        ]);
        $responsable = User::whereKey($d['responsable_id'])->where('company_id', $q->user()->company_id)->first();
        if (!$responsable || (!$responsable->activo && (int) $responsable->id !== (int) $h->responsable_id)) {
            return back()->withInput()->withErrors(['responsable_id' => 'Elegi un responsable activo de la empresa.']);
        }
        $plan = !empty($d['numero_plan']) ? PlanProduccion::where('numero', $d['numero_plan'])->first() : null;
        if (!empty($d['numero_plan']) && !$plan) return back()->withInput()->withErrors(['numero_plan' => 'No existe ese plan.']);
        $unidad = null;
        if (!empty($d['chasis'])) {
            $unidades = UnidadProduccion::where('chasis', $d['chasis'])->when($plan, fn ($c) => $c->whereHas('planProducto', fn ($p) => $p->where('plan_produccion_id', $plan->id)))->limit(2)->get();
            if ($unidades->count() !== 1) return back()->withInput()->withErrors(['chasis' => 'No se encontro un chasis unico. Revisa el numero e indica el plan.']);
            $unidad = $unidades->first();
            $plan = $unidad->planProducto->plan;
        }
        $reasignado = false;
        DB::transaction(function () use ($q, $hallazgo, $d, $plan, $unidad, &$reasignado) {
            $h = $this->consulta($q)->with(['responsable', 'plan', 'unidad'])->lockForUpdate()->findOrFail($hallazgo);
            abort_unless((int) $h->autor_id === (int) $q->user()->id, 403);
            abort_if(in_array($h->estado, ['cerrado', 'anulado'], true), 409, 'No se puede editar un hallazgo cerrado o anulado.');
            abort_unless((int) $h->historial()->max('id') === (int) $d['version'], 409, 'El hallazgo cambio. Recarga antes de guardar.');
            $campos = ['titulo' => 'Titulo', 'descripcion' => 'Descripcion', 'origen' => 'Origen', 'responsable_id' => 'Responsable', 'plan_produccion_id' => 'Plan', 'unidad_produccion_id' => 'Chasis'];
            $valores = collect($d)->only(['titulo', 'descripcion', 'origen', 'responsable_id'])->all() + ['plan_produccion_id' => $plan?->id, 'unidad_produccion_id' => $unidad?->id];
            $cambios = [];
            foreach ($campos as $campo => $etiqueta) {
                if ((string) $h->$campo === (string) $valores[$campo]) continue;
                $antes = match ($campo) {
                    'responsable_id' => $h->responsable?->name,
                    'plan_produccion_id' => $h->plan?->numero,
                    'unidad_produccion_id' => $h->unidad?->chasis,
                    default => $h->$campo,
                };
                $despues = match ($campo) {
                    'responsable_id' => User::find($valores[$campo])?->name,
                    'plan_produccion_id' => $plan?->numero,
                    'unidad_produccion_id' => $unidad?->chasis,
                    default => $valores[$campo],
                };
                $cambios[] = $etiqueta.': '.($antes ?? 'Sin definir').' → '.($despues ?? 'Sin definir');
            }
            if (!$cambios) return;
            $reasignado = (int) $h->responsable_id !== (int) $d['responsable_id'];
            $h->fill($valores)->save();
            $h->historial()->create(['usuario_id' => $q->user()->id, 'accion' => 'edicion', 'estado_anterior' => $h->estado, 'estado_nuevo' => $h->estado,
                'detalle' => "Edicion del hallazgo. Motivo: ".$d['motivo']."\n".implode("\n", $cambios)]);
        });
        $respuesta = redirect()->route('hallazgos.show', $hallazgo)->with('success', 'Datos guardados. Los cambios realizados quedaron registrados en el historial.');
        if ($reasignado) {
            $h = $h->fresh(['responsable', 'autor', 'plan', 'unidad']);
            if (!filter_var($h->responsable?->email, FILTER_VALIDATE_EMAIL)) return $respuesta->with('warning', 'El cambio se guardo, pero el nuevo responsable no tiene un correo valido.');
            try {
                $copias = collect(config('hallazgos.copias', []))->push($h->autor?->email)->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))->reject(fn ($email) => strcasecmp($email, $h->responsable->email) === 0)->unique()->values()->all();
                Mail::to($h->responsable->email)->cc($copias)->send(new HallazgoAsignado($h));
                if (in_array(config('mail.default'), ['log', 'array'], true)) return $respuesta->with('warning', 'El cambio se guardo; el aviso esta en modo de prueba y no se envio.');
            } catch (\Throwable $e) {
                report($e);
                return $respuesta->with('warning', 'El cambio se guardo, pero no se pudo enviar el aviso al nuevo responsable.');
            }
        }
        return $respuesta;
    }

    public function informe(Request $q, int $hallazgo)
    {
        $h = $this->consulta($q)->with(['autor', 'responsable', 'plan', 'unidad', 'verificador', 'historial.usuario'])->findOrFail($hallazgo);
        return response()->view('calidad.hallazgos.informe', compact('h'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function actualizar(Request $q, int $hallazgo)
    {
        $this->consulta($q)->findOrFail($hallazgo);
        $d = $q->validate([
            'accion_form' => ['required', Rule::in(['responder', 'terminar', 'validar', 'devolver', 'anular'])],
            'version' => 'required|integer', 'detalle' => 'required|string|max:10000',
            'causa' => 'required_if:accion_form,responder|nullable|string|max:10000',
            'contencion' => 'nullable|string|max:10000',
            'accion' => 'required_if:accion_form,responder|nullable|string|max:10000',
            'fecha_compromiso' => 'required_if:accion_form,responder|nullable|date_format:Y-m-d|after_or_equal:today',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'criterio_eficacia' => 'required_if:accion_form,terminar|nullable|string|max:10000',
            'fecha_verificacion_prevista' => 'required_if:accion_form,terminar|nullable|date_format:Y-m-d|after_or_equal:today',
            'resultado_eficacia' => 'required_if:accion_form,validar,devolver|nullable|string|max:10000',
        ]);
        $foto = null;
        try {
            DB::transaction(function () use ($q, $hallazgo, $d, &$foto) {
                $h = $this->consulta($q)->lockForUpdate()->findOrFail($hallazgo);
                abort_unless((int) $h->historial()->max('id') === (int) $d['version'], 409, 'El hallazgo cambió. Recargá antes de guardar.');
                $accion = $d['accion_form'];
                $responsable = in_array($accion, ['responder', 'terminar'], true);
                abort_unless((int) ($responsable ? $h->responsable_id : $h->autor_id) === (int) $q->user()->id, 403);
                $permitidos = ['responder' => ['abierto', 'en_accion'], 'terminar' => ['en_accion'], 'validar' => ['por_verificar'], 'devolver' => ['por_verificar'], 'anular' => ['abierto', 'en_accion', 'por_verificar']];
                abort_unless(in_array($h->estado, $permitidos[$accion], true), 409, 'La acción no corresponde al estado actual.');
                $anterior = $h->estado;
                if ($accion === 'responder') $h->fill(collect($d)->only(['causa', 'contencion', 'accion', 'fecha_compromiso'])->all());
                if ($accion === 'terminar') {
                    $h->criterio_eficacia = $d['criterio_eficacia'];
                    $h->fecha_verificacion_prevista = $d['fecha_verificacion_prevista'];
                    $h->resultado_eficacia = null;
                    $h->verificado_en = null;
                    $h->verificado_por = null;
                }
                if (in_array($accion, ['validar', 'devolver'], true)) {
                    $h->resultado_eficacia = $d['resultado_eficacia'];
                    $h->verificado_en = now();
                    $h->verificado_por = $q->user()->id;
                }
                $h->estado = ['responder' => 'en_accion', 'terminar' => 'por_verificar', 'validar' => 'cerrado', 'devolver' => 'en_accion', 'anular' => 'anulado'][$accion];
                $h->save();
                $foto = $q->file('foto')?->store('hallazgos', 'local');
                $detalle = $d['detalle'];
                if ($accion === 'terminar') $detalle .= "\nCriterio de eficacia: {$d['criterio_eficacia']}\nVerificación prevista: {$d['fecha_verificacion_prevista']}";
                if (in_array($accion, ['validar', 'devolver'], true)) $detalle .= "\nResultado de eficacia: {$d['resultado_eficacia']}\nEvaluación: ".($accion === 'validar' ? 'Eficaz' : 'No eficaz / requiere ajustes');
                if ($accion === 'responder') $detalle .= "\nCausa: {$d['causa']}\nContención: ".($d['contencion'] ?? '')."\nAcción: {$d['accion']}\nCompromiso: {$d['fecha_compromiso']}";
                $h->historial()->create(['usuario_id' => $q->user()->id, 'accion' => $accion, 'estado_anterior' => $anterior, 'estado_nuevo' => $h->estado, 'detalle' => $detalle, 'foto' => $foto]);
            });
        } catch (\Throwable $e) { if ($foto) Storage::disk('local')->delete($foto); throw $e; }
        return redirect()->route('hallazgos.show', $hallazgo)->with('success', 'Seguimiento guardado.');
    }

    public function foto(Request $q, int $hallazgo, int $movimiento)
    {
        $h = $this->consulta($q)->findOrFail($hallazgo);
        $m = $h->historial()->findOrFail($movimiento);
        abort_unless($m->foto && Storage::disk('local')->exists($m->foto), 404);
        return response()->file(Storage::disk('local')->path($m->foto), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
