<?php
namespace App\Services;

use App\Models\{UnidadProduccion, PlanProduccion, Venta};
use Illuminate\Validation\ValidationException;

class ColorVenta
{
    private const ETAPAS_BLOQUEADAS = ['PREPINTURA','ESCORIADO','LAVADO','SELLADO','FONDO','PINTURA','MONTAJE_FINAL','TERMINADO','OK_CALIDAD','ENTREGADO'];

    public static function editable(UnidadProduccion $unidad): bool
    {
        $unidad->loadMissing(['avances.etapa','planProducto.plan.avances.etapa']);
        if (in_array($unidad->estado, ['terminada','entregada','cancelada'], true)
            || $unidad->planProducto?->plan?->estado === 'cancelado') return false;
        $avances = $unidad->avances->concat($unidad->planProducto?->plan?->avances->whereNull('unidad_produccion_id') ?? collect());
        return !$avances->contains(fn ($a) => in_array($a->etapa?->codigo, self::ETAPAS_BLOQUEADAS, true)
            && (in_array($a->estado, ['en_proceso','completada'], true) || $a->fecha_inicio || $a->fecha_fin));
    }

    // El llamador mantiene bloqueada la unidad dentro de la transaccion de la venta.
    public static function aplicar(UnidadProduccion $unidad, ?string $color, ?string $original, Venta $venta, int $detalleId, ?int $usuarioId, string $campo): void
    {
        if (!$color || $color === $unidad->color) return;
        $error = fn ($mensaje) => throw ValidationException::withMessages([$campo=>$mensaje]);
        if ((string) $unidad->color !== (string) $original) $error('El color del chasis cambio mientras cargabas la venta. Recarga y revisa el color antes de guardar.');
        $linea = $unidad->planProducto;
        $plan = PlanProduccion::whereKey($linea->plan_produccion_id)->lockForUpdate()->firstOrFail();
        $plan->setRelation('avances', $plan->avances()->whereNull('unidad_produccion_id')->with('etapa')->lockForUpdate()->get());
        $linea->setRelation('plan', $plan);
        $unidad->setRelation('avances', $unidad->avances()->with('etapa')->lockForUpdate()->get());
        if (!self::editable($unidad)) $error('No se puede cambiar el color: el chasis ya inicio Prepintura, Pintura o una etapa posterior. La venta no se guardo; revisa el color actual y vuelve a intentar sin modificarlo.');
        $anterior = $unidad->color;
        $unidad->update(['color'=>$color]);
        $venta->historial()->create([
            'user_id'=>$usuarioId, 'accion'=>'color_actualizado', 'campo'=>'color',
            'valor_anterior'=>$anterior, 'valor_nuevo'=>$color,
            'datos'=>['venta_detalle_id'=>$detalleId,'unidad_produccion_id'=>$unidad->id,'chasis'=>$unidad->chasis,
                'responsable'=>auth()->user()?->name, 'origen'=>'venta'],
        ]);
    }
}
