<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pieza extends Model
{
    protected $table = 'piezas';
    protected $guarded = ['id'];
    protected $casts = ['descriptor_json' => 'array', 'activa' => 'boolean'];

    public function destinos() { return $this->hasMany(PiezaDestino::class)->orderBy('fila_excel'); }

    /** "Cod 00909010" -> "909010". Devuelve null si no hay dígitos. */
    public static function normalizarCodigo(?string $valor): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $valor);
        if ($digitos === '') return null;
        $cod = ltrim($digitos, '0');
        return $cod === '' ? '0' : $cod;
    }
}
