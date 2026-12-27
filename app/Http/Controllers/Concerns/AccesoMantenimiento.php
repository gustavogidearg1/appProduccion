<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Reglas comunes del módulo de mantenimiento: empresa del usuario, permiso de supervisor
// (sector Mantenimiento o Administrador de Club Comofra, o rol administrador), control de versión e historial de auditoría.
trait AccesoMantenimiento
{
    protected function empresa(Request $q): int
    {
        abort_unless($q->user()->activo && $q->user()->company_id, 403);
        return (int) $q->user()->company_id;
    }

    protected function puedeEditar(Request $q): bool
    {
        $this->empresa($q);
        if ($q->user()->administraAvancesGlobales()) return true;
        return $q->user()->sectors->contains(fn ($s) => $s->active && $s->pivot->active && $s->company_id == $q->user()->company_id && (in_array(Str::slug($s->code ?? ''), ['mant', 'mantenimiento', 'adm', 'administrador']) || in_array(Str::slug($s->name), ['mantenimiento', 'administrador'], true)));
    }

    protected function escritura(Request $q): void
    {
        abort_unless($this->puedeEditar($q), 403, 'Se requiere el sector Mantenimiento o un administrador.');
    }

    protected function equipo(Request $q, int $id, bool $lock = false)
    {
        $b = DB::table('mantenimiento_maquinas')->where('company_id', $this->empresa($q))->where('id', $id);
        $m = ($lock ? $b->lockForUpdate() : $b)->first();
        abort_unless($m, 404);
        return $m;
    }

    protected function version(Request $q, $fila): void
    {
        if ((string) $fila->version !== (string) $q->input('version')) {
            throw ValidationException::withMessages(['version' => 'Otro usuario actualizó este registro. Recargá antes de guardar.']);
        }
    }

    protected function historial(Request $q, string $entidad, int $id, string $accion, ?string $detalle = null): void
    {
        DB::table('mantenimiento_historial')->insert(['company_id' => $this->empresa($q), 'entidad' => $entidad, 'entidad_id' => $id, 'accion' => $accion, 'detalle' => $detalle, 'user_id' => $q->user()->id, 'user_nombre' => $q->user()->name, 'created_at' => now()]);
    }
}
