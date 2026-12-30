<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Servicios de proveedores externos dentro de la orden de trabajo: quién lo hizo (de la lista de proveedores),
// qué hizo, remito, informe del proveedor y, si el equipo salió de la planta, cuándo salió y volvió.
// Sin costo por ahora. Nada se borra: se quita con motivo. Solo agrega una tabla.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('mantenimiento_orden_servicios')) {
            Schema::create('mantenimiento_orden_servicios', function (Blueprint $t) {
                $t->id();
                $t->foreignId('orden_id')->constrained('mantenimiento_ordenes')->restrictOnDelete();
                $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
                $t->string('proveedor_nombre');
                $t->text('trabajo');
                $t->string('remito', 60)->nullable();
                $t->string('archivo_ruta')->nullable();
                $t->string('archivo_nombre')->nullable();
                $t->date('fecha');
                $t->date('salio_el')->nullable();
                $t->date('volvio_el')->nullable();
                $t->unsignedBigInteger('autor_id');
                $t->string('autor_nombre');
                $t->dateTime('anulado_en')->nullable();
                $t->string('anulado_nombre')->nullable();
                $t->text('anulado_motivo')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mantenimiento_orden_servicios');
    }
};
