<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = [
        'CodSistema', 'nombre', 'cuit', 'rubro', 'contacto', 'email', 'telefono',
        'direccion', 'localidad', 'observaciones', 'activo', 'creado_nombre', 'actualizado_nombre',
    ];

    protected $casts = ['activo' => 'boolean'];

    // Documentos que se le piden al proveedor. Seguro y ART con vencimiento, para que avisen antes de vencer.
    public const DOCUMENTOS = [
        'seguro' => 'Seguro (RC o accidentes personales)',
        'art' => 'ART (nómina del personal)',
        'habilitacion' => 'Habilitación o matrícula',
        'otro' => 'Otro',
    ];

    // Normaliza el CUIT a 20-12345678-9. Devuelve null si no tiene 11 dígitos o el dígito verificador no coincide.
    public static function normalizarCuit(?string $cuit): ?string
    {
        $n = preg_replace('/\D/', '', (string) $cuit);
        if (strlen($n) !== 11) return null;
        $suma = 0;
        foreach ([5, 4, 3, 2, 7, 6, 5, 4, 3, 2] as $i => $p) $suma += (int) $n[$i] * $p;
        $dv = 11 - ($suma % 11);
        $dv = $dv === 11 ? 0 : ($dv === 10 ? 9 : $dv);
        if ($dv !== (int) $n[10]) return null;
        return substr($n, 0, 2).'-'.substr($n, 2, 8).'-'.substr($n, 10);
    }
}
