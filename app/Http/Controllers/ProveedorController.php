<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use App\Services\ChecklistMantenimiento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// ABM de proveedores (Mantenimiento y Administrador). Tabla propia, separada de Clientes.
// Nada se borra si tiene documentos: se pone inactivo. Los documentos se renuevan o anulan con motivo.
class ProveedorController extends Controller
{
    public function index(Request $q)
    {
        $buscar = trim((string) $q->input('buscar'));
        $estado = in_array($q->input('estado'), ['activos', 'inactivos', 'todos'], true) ? $q->input('estado') : 'activos';
        $proveedores = Proveedor::query()
            ->when($buscar !== '', fn ($w) => $w->where(fn ($w) => $w->where('nombre', 'like', "%$buscar%")->orWhere('cuit', 'like', "%$buscar%")
                ->orWhere('rubro', 'like', "%$buscar%")->orWhere('CodSistema', 'like', "%$buscar%")->orWhere('contacto', 'like', "%$buscar%")))
            ->when($estado !== 'todos', fn ($w) => $w->where('activo', $estado === 'activos'))
            ->orderBy('nombre')->paginate(25)->withQueryString();
        // Documentos vigentes de los proveedores de esta página, para mostrar si falta o vence el seguro o la ART.
        $docs = DB::table('proveedor_documentos')->whereIn('proveedor_id', $proveedores->pluck('id'))->whereNull('anulado_en')->whereNull('reemplazado_en')
            ->get()->groupBy('proveedor_id');
        $alertas = $proveedores->getCollection()->mapWithKeys(fn ($p) => [$p->id => $this->alertaDocumentos($docs->get($p->id, collect()))]);
        return view('abm.proveedores.index', compact('proveedores', 'buscar', 'estado', 'alertas'));
    }

    public function show(Proveedor $proveedor)
    {
        $documentos = DB::table('proveedor_documentos')->where('proveedor_id', $proveedor->id)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->each(fn ($d) => $d->estado = ChecklistMantenimiento::estadoDocumento($d));
        $orden = ['vencido' => 0, 'proximo' => 1, 'vigente' => 2, 'sin_vencimiento' => 3];
        [$vigentes, $anteriores] = $documentos->partition(fn ($d) => isset($orden[$d->estado]));
        $vigentes = $vigentes->sortBy(fn ($d) => [$orden[$d->estado], $d->vencimiento ?? '9999-12-31'])->values();
        $faltan = collect(['seguro', 'art'])->reject(fn ($t) => $vigentes->contains(fn ($d) => $d->tipo === $t && $d->estado !== 'vencido'))->values();
        // Trabajos que hizo en órdenes de Mantenimiento (sin los quitados), del más nuevo al más viejo.
        $trabajos = Schema::hasTable('mantenimiento_orden_servicios') ? DB::table('mantenimiento_orden_servicios as s')->join('mantenimiento_ordenes as o', 'o.id', '=', 's.orden_id')
            ->leftJoin('mantenimiento_maquinas as m', 'm.id', '=', 'o.maquina_id')->where('s.proveedor_id', $proveedor->id)->whereNull('s.anulado_en')
            ->orderByDesc('s.fecha')->orderByDesc('s.id')->limit(100)->get(['s.id', 's.orden_id', 's.fecha', 's.trabajo', 's.remito', 's.salio_el', 's.volvio_el', 'o.titulo', 'm.numero', 'm.nombre as maquina']) : collect();
        return view('abm.proveedores.show', compact('proveedor', 'vigentes', 'anteriores', 'faltan', 'trabajos'));
    }

    public function create()
    {
        return view('abm.proveedores.create', ['proveedor' => new Proveedor(['activo' => true])]);
    }

    public function store(Request $q)
    {
        $datos = $this->validar($q);
        $datos['creado_nombre'] = $q->user()->name;
        $p = Proveedor::create($datos);
        return redirect()->route('proveedores.show', $p)->with('success', 'Proveedor creado. Cargá el seguro y la ART con su vencimiento.');
    }

    public function edit(Proveedor $proveedor)
    {
        return view('abm.proveedores.edit', compact('proveedor'));
    }

    public function update(Request $q, Proveedor $proveedor)
    {
        $datos = $this->validar($q, $proveedor);
        $datos['actualizado_nombre'] = $q->user()->name;
        $proveedor->update($datos);
        return redirect()->route('proveedores.show', $proveedor)->with('success', 'Proveedor actualizado.');
    }

    public function destroy(Proveedor $proveedor)
    {
        // Si ya tiene documentos, se conserva como registro: se pone inactivo en lugar de borrarlo.
        if (DB::table('proveedor_documentos')->where('proveedor_id', $proveedor->id)->exists()
            || (Schema::hasTable('mantenimiento_orden_servicios') && DB::table('mantenimiento_orden_servicios')->where('proveedor_id', $proveedor->id)->exists())) {
            return back()->withErrors(['proveedor' => 'No se puede eliminar: tiene documentos o trabajos cargados. Ponelo como inactivo en «Editar».']);
        }
        $proveedor->delete();
        return redirect()->route('proveedores.index')->with('success', 'Proveedor eliminado.');
    }

    public function documentoCrear(Request $q, Proveedor $proveedor)
    {
        $d = $q->validate(['titulo' => 'required|string|max:255', 'tipo' => ['required', Rule::in(array_keys(Proveedor::DOCUMENTOS))],
            'url' => 'nullable|required_without:archivo|url:http,https|max:1000', 'archivo' => 'nullable|required_without:url|file|mimes:pdf,jpg,jpeg,png,webp|max:20480',
            'fecha_emision' => 'nullable|date_format:Y-m-d', 'vencimiento' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_emision', 'renueva' => 'nullable|integer']);
        $anterior = null;
        if (!empty($d['renueva'])) {
            $anterior = DB::table('proveedor_documentos')->where('proveedor_id', $proveedor->id)->where('id', $d['renueva'])->whereNull('anulado_en')->whereNull('reemplazado_en')->first();
            if (!$anterior) throw ValidationException::withMessages(['renueva' => 'El documento a renovar ya no está vigente. Recargá la ficha.']);
        }
        $ruta = null;
        if ($q->hasFile('archivo')) { $ruta = $q->file('archivo')->store('proveedores/documentos', 'local'); abort_unless($ruta, 500, 'No se pudo guardar el archivo.'); }
        try {
            DB::transaction(function () use ($q, $proveedor, $d, $ruta, $anterior) {
                $id = DB::table('proveedor_documentos')->insertGetId(['proveedor_id' => $proveedor->id, 'tipo' => $d['tipo'], 'titulo' => $d['titulo'], 'url' => $d['url'] ?? null,
                    'archivo_ruta' => $ruta, 'archivo_nombre' => $ruta ? mb_substr($q->file('archivo')->getClientOriginalName(), 0, 255) : null,
                    'fecha_emision' => $d['fecha_emision'] ?? null, 'vencimiento' => $d['vencimiento'] ?? null,
                    'autor_id' => $q->user()->id, 'autor_nombre' => $q->user()->name, 'created_at' => now(), 'updated_at' => now()]);
                if ($anterior) {
                    $n = DB::table('proveedor_documentos')->where('id', $anterior->id)->whereNull('reemplazado_en')->whereNull('anulado_en')
                        ->update(['reemplazado_por_id' => $id, 'reemplazado_en' => now(), 'reemplazado_nombre' => $q->user()->name, 'updated_at' => now()]);
                    if ($n !== 1) throw ValidationException::withMessages(['renueva' => 'Otra persona renovó o anuló este documento. Recargá la ficha.']);
                }
            });
        } catch (\Throwable $e) {
            if ($ruta) Storage::disk('local')->delete($ruta);
            throw $e;
        }
        return back()->with('success', $anterior ? 'Documento renovado: el anterior queda guardado.' : 'Documento agregado.');
    }

    public function documentoAnular(Request $q, Proveedor $proveedor, int $documento)
    {
        $d = $q->validate(['motivo' => 'required|string|min:3|max:2000']);
        $n = DB::table('proveedor_documentos')->where('proveedor_id', $proveedor->id)->where('id', $documento)->whereNull('anulado_en')->whereNull('reemplazado_en')
            ->update(['anulado_en' => now(), 'anulado_nombre' => $q->user()->name, 'motivo_anulacion' => $d['motivo'], 'updated_at' => now()]);
        abort_unless($n === 1, 404);
        return back()->with('success', 'Documento anulado; queda guardado con el motivo.');
    }

    public function documento(Proveedor $proveedor, int $documento)
    {
        $doc = DB::table('proveedor_documentos')->where('proveedor_id', $proveedor->id)->where('id', $documento)->first();
        abort_unless($doc && $doc->archivo_ruta && Storage::disk('local')->exists($doc->archivo_ruta), 404);
        return Storage::disk('local')->response($doc->archivo_ruta, $doc->archivo_nombre, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    // Lo que hay que mirar de los documentos de un proveedor: seguro o ART que faltan, vencidos o por vencer.
    private function alertaDocumentos($docs): array
    {
        $r = [];
        foreach (['seguro' => 'Seguro', 'art' => 'ART'] as $tipo => $nombre) {
            $estados = $docs->where('tipo', $tipo)->map(fn ($d) => ChecklistMantenimiento::estadoDocumento($d));
            if ($estados->isEmpty()) $r[] = ['Falta '.$nombre, 'bg-light text-dark border'];
            elseif (!$estados->intersect(['vigente', 'proximo', 'sin_vencimiento'])->count()) $r[] = [$nombre.' vencido', 'bg-danger'];
            elseif (!$estados->intersect(['vigente', 'sin_vencimiento'])->count()) $r[] = [$nombre.' vence pronto', 'bg-warning text-dark'];
        }
        return $r;
    }

    private function validar(Request $q, ?Proveedor $p = null): array
    {
        $q->merge(['cuit' => trim((string) $q->input('cuit')) === '' ? null : $q->input('cuit')]);
        $datos = $q->validate([
            'nombre' => 'required|string|max:255',
            'CodSistema' => ['nullable', 'string', 'max:64', Rule::unique('proveedores', 'CodSistema')->ignore($p?->id)],
            'cuit' => 'nullable|string|max:20',
            'rubro' => 'nullable|string|max:120',
            'contacto' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:50',
            'direccion' => 'nullable|string|max:255',
            'localidad' => 'nullable|string|max:120',
            'observaciones' => 'nullable|string|max:5000',
        ]);
        if ($datos['cuit'] ?? null) {
            $cuit = Proveedor::normalizarCuit($datos['cuit']);
            if (!$cuit) throw ValidationException::withMessages(['cuit' => 'El CUIT no es válido: revisá los 11 números.']);
            if (Proveedor::where('cuit', $cuit)->when($p, fn ($w) => $w->where('id', '!=', $p->id))->exists()) {
                throw ValidationException::withMessages(['cuit' => 'Ya hay un proveedor con ese CUIT.']);
            }
            $datos['cuit'] = $cuit;
        }
        $datos['activo'] = $q->boolean('activo', $p === null);
        return $datos;
    }
}
