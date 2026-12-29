<?php

namespace Tests;

use App\Models\Sector;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Asigna sectores al usuario en memoria (sin tablas de Club Comofra) para el acceso por área.
     * Por defecto Administrador, que ve todo.
     */
    protected function conSectores(User $usuario, array $sectores = ['Administrador' => 'Adm']): User
    {
        $lista = collect($sectores)->map(function ($codigo, $nombre) use ($usuario) {
            $s = (new Sector)->forceFill(['company_id' => $usuario->company_id, 'name' => $nombre, 'code' => $codigo, 'active' => true]);
            return $s->setRelation('pivot', (new Pivot)->forceFill(['active' => true]));
        })->values();
        return $usuario->setRelation('sectors', $lista);
    }
}
