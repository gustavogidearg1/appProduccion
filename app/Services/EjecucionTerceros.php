<?php
namespace App\Services;

use App\Models\AvanceProduccion;

class EjecucionTerceros
{
    public const CAMPOS = ['modalidad_ejecucion', 'proveedor_tercero', 'tercero_envio', 'tercero_retorno_previsto', 'tercero_recepcion', 'tercero_observaciones'];

    public static function datos(?AvanceProduccion $avance): array
    {
        return [
            'modalidad_ejecucion' => $avance?->modalidad_ejecucion ?? 'interno',
            'proveedor_tercero' => $avance?->proveedor_tercero,
            'tercero_envio' => $avance?->tercero_envio?->format('Y-m-d'),
            'tercero_retorno_previsto' => $avance?->tercero_retorno_previsto?->format('Y-m-d'),
            'tercero_recepcion' => $avance?->tercero_recepcion?->format('Y-m-d'),
            'tercero_observaciones' => $avance?->tercero_observaciones,
        ];
    }

    public static function version(?AvanceProduccion $avance): string
    {
        return hash('sha256', json_encode(self::datos($avance)));
    }

    public static function enTerceros(AvanceProduccion $avance): bool
    {
        return $avance->modalidad_ejecucion === 'tercero' && !$avance->tercero_recepcion
            && ($avance->tercero_envio || $avance->estado === 'en_proceso');
    }
}
