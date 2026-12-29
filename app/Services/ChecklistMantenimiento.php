<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Reglas del modelo configurable de mantenimiento (checklists, tipos de registro y operadores).
class ChecklistMantenimiento
{
    public const TIPOS_ITEM = ['ok_nook' => 'OK / No OK / No aplica', 'medicion' => 'Medición (valor)', 'texto' => 'Texto corto'];
    public const QUIEN = ['operador' => 'Operador del equipo', 'mantenimiento' => 'Mantenimiento', 'profesional_externo' => 'Profesional externo'];
    public const UNIDADES = ['turno' => 'turno', 'dia' => 'día(s)', 'semana' => 'semana(s)', 'mes' => 'mes(es)', 'anio' => 'año(s)', 'horas' => 'horas de uso'];
    public const DOCUMENTOS = ['manual' => 'Manual del fabricante', 'despiece' => 'Despiece / repuestos', 'certificado' => 'Certificado / habilitación', 'otro' => 'Otro'];
    public const DECISIONES = ['usar' => 'Se puede usar', 'reparacion' => 'Va a reparación', 'rehabilitar' => 'Rehabilitar (reparado)'];
    public const VENCIMIENTOS = ['vencimiento_revalidacion' => 'Revalidación anual', 'vencimiento_apto_medico' => 'Apto médico', 'vencimiento_credencial' => 'Credencial'];
    public const DIAS_AVISO = 30;

    // Valida y ordena los ítems que llegan del editor. No inventa datos: la ayuda vacía queda vacía.
    // Fallas frecuentes del ítem: botones que ve el operador al marcar "Mal" (siempre se suma "Otro").
    public static function normalizarFallas($fallas): array
    {
        $lista = is_array($fallas) ? $fallas : preg_split('/\r\n|\r|\n/', (string) $fallas);
        $salida = [];
        foreach ($lista as $f) {
            $f = Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $f)), 60, '');
            if ($f === '' || Str::lower($f) === 'otro') continue;
            if (!in_array(Str::lower($f), array_map([Str::class, 'lower'], $salida), true)) $salida[] = $f;
        }
        return array_slice($salida, 0, 12);
    }

    public static function normalizarItems(array $filas): array
    {
        $items = []; $claves = [];
        foreach (array_values($filas) as $i => $f) {
            $texto = trim((string) ($f['texto'] ?? ''));
            if ($texto === '') continue;
            $tipo = array_key_exists($f['tipo'] ?? '', self::TIPOS_ITEM) ? $f['tipo'] : 'ok_nook';
            $base = Str::limit(Str::slug($f['clave'] ?? '') ?: Str::slug($texto), 50, '') ?: 'item';
            $clave = $base; $n = 2;
            while (in_array($clave, $claves, true)) $clave = $base.'-'.$n++;
            $claves[] = $clave;
            $min = isset($f['min']) && $f['min'] !== '' ? (float) $f['min'] : null;
            $max = isset($f['max']) && $f['max'] !== '' ? (float) $f['max'] : null;
            if ($min !== null && $max !== null && $min > $max) throw ValidationException::withMessages(["items.$i.min" => "El mínimo de «{$texto}» es mayor que el máximo."]);
            $items[] = [
                'clave' => $clave, 'texto' => Str::limit($texto, 255, ''), 'tipo' => $tipo,
                'es_ley' => !empty($f['es_ley']), 'obligatorio' => !empty($f['obligatorio']),
                'unidad' => $tipo === 'medicion' ? Str::limit(trim((string) ($f['unidad'] ?? '')), 20, '') : '',
                'min' => $tipo === 'medicion' ? $min : null, 'max' => $tipo === 'medicion' ? $max : null,
                'ayuda_que' => trim((string) ($f['ayuda_que'] ?? '')), 'ayuda_porque' => trim((string) ($f['ayuda_porque'] ?? '')),
                'ayuda_fuente' => trim((string) ($f['ayuda_fuente'] ?? '')),
                'fallas' => $tipo === 'ok_nook' ? self::normalizarFallas($f['fallas'] ?? []) : [],
            ];
        }
        return $items;
    }

    // "Todo OK" solo para ítems que no son legales ni mediciones.
    public static function permiteTodoOk(array $item): bool
    {
        return ($item['tipo'] ?? '') === 'ok_nook' && empty($item['es_ley']);
    }

    public static function snapshotTipo(object $tipo): array
    {
        return collect((array) $tipo)->only(['id', 'nombre', 'es_ley', 'norma', 'obligatorio', 'exige_firma', 'exige_adjunto', 'requiere_habilitacion', 'quien_completa', 'periodicidad_valor', 'periodicidad_unidad', 'ayuda'])->all();
    }

    public static function periodicidad(array|object|null $tipo): string
    {
        $tipo = (array) $tipo;
        if (empty($tipo['periodicidad_unidad'])) return 'Sin periodicidad definida';
        if ($tipo['periodicidad_unidad'] === 'turno') return 'Al inicio de cada turno';
        return 'Cada '.($tipo['periodicidad_valor'] ?: 1).' '.(self::UNIDADES[$tipo['periodicidad_unidad']] ?? $tipo['periodicidad_unidad']);
    }

    // Checklists con revisión vigente que aplican a la máquina (propios o por tipo de máquina).
    public static function aplicables(object $maquina)
    {
        return DB::table('mantenimiento_checklists as c')
            ->join('mantenimiento_checklist_revisiones as r', fn ($j) => $j->on('r.checklist_id', '=', 'c.id')->where('r.estado', 'vigente'))
            ->join('mantenimiento_tipos_registro as t', 't.id', '=', 'c.tipo_registro_id')
            ->where('c.company_id', $maquina->company_id)->where('c.activo', true)
            ->where(fn ($b) => $b->where(fn ($b) => $b->where('c.alcance', 'maquina')->where('c.maquina_id', $maquina->id))
                ->when($maquina->tipo_maquina_id ?? null, fn ($b) => $b->orWhere(fn ($b) => $b->where('c.alcance', 'tipo_maquina')->where('c.tipo_maquina_id', $maquina->tipo_maquina_id))))
            ->select('c.id', 'c.nombre', 'r.id as revision_id', 'r.numero as revision_numero', 't.nombre as tipo_nombre', 't.es_ley', 't.periodicidad_unidad', 't.periodicidad_valor', 't.quien_completa')
            ->orderBy('c.nombre')->get();
    }

    // Estado de cada vencimiento del operador: vencido, proximo (30 días), vigente o sin_dato.
    public static function vencimientos(object $op, ?string $hoy = null): array
    {
        $hoy = CarbonImmutable::parse($hoy ?? today()->toDateString());
        $r = [];
        foreach (self::VENCIMIENTOS as $campo => $etiqueta) {
            $f = $op->$campo ?? null;
            $estado = !$f ? 'sin_dato' : (CarbonImmutable::parse($f)->lt($hoy) ? 'vencido' : (CarbonImmutable::parse($f)->lte($hoy->addDays(self::DIAS_AVISO)) ? 'proximo' : 'vigente'));
            $r[$campo] = ['etiqueta' => $etiqueta, 'fecha' => $f, 'estado' => $estado];
        }
        return $r;
    }

    // Estado de un documento del equipo. Sin fecha de vencimiento no se inventa una: queda "sin_vencimiento".
    public static function estadoDocumento(object $doc, ?string $hoy = null): string
    {
        if ($doc->anulado_en ?? null) return 'anulado';
        if ($doc->reemplazado_en ?? null) return 'reemplazado';
        if (!($doc->vencimiento ?? null)) return 'sin_vencimiento';
        $hoy = CarbonImmutable::parse($hoy ?? today()->toDateString()); $v = CarbonImmutable::parse($doc->vencimiento);
        return $v->lt($hoy) ? 'vencido' : ($v->lte($hoy->addDays(self::DIAS_AVISO)) ? 'proximo' : 'vigente');
    }
    public const ESTADOS_DOCUMENTO = [
        'vigente' => ['Vigente', 'bg-success'], 'proximo' => ['Vence pronto', 'bg-warning text-dark'], 'vencido' => ['Vencido', 'bg-danger'],
        'sin_vencimiento' => ['Sin vencimiento', 'bg-light text-dark border'], 'reemplazado' => ['Reemplazado', 'bg-secondary'], 'anulado' => ['Anulado', 'bg-secondary'],
    ];
}
