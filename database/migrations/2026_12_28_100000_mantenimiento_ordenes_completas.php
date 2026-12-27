<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 2: orden de trabajo completa (tipo, parada del equipo, causa, solución y repuestos).
// Solo agrega columnas y una tabla: no modifica ni borra datos existentes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mantenimiento_ordenes', function (Blueprint $t) {
            if (!Schema::hasColumn('mantenimiento_ordenes', 'tipo')) $t->string('tipo', 20)->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'equipo_parado')) $t->boolean('equipo_parado')->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'parada_inicio')) $t->dateTime('parada_inicio')->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'parada_fin')) $t->dateTime('parada_fin')->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'causa_categoria')) $t->string('causa_categoria', 30)->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'causa_detalle')) $t->text('causa_detalle')->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'solucion')) $t->text('solucion')->nullable();
            if (!Schema::hasColumn('mantenimiento_ordenes', 'accion_preventiva')) $t->text('accion_preventiva')->nullable();
        });
        if (!Schema::hasTable('mantenimiento_orden_repuestos')) {
            Schema::create('mantenimiento_orden_repuestos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('orden_id')->constrained('mantenimiento_ordenes')->restrictOnDelete();
                $t->string('codigo', 60)->nullable();
                $t->string('descripcion');
                $t->decimal('cantidad', 10, 2);
                $t->string('unidad', 20);
                $t->date('fecha');
                $t->unsignedBigInteger('autor_id'); $t->string('autor_nombre');
                $t->dateTime('anulado_en')->nullable(); $t->string('anulado_nombre')->nullable(); $t->text('anulado_motivo')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mantenimiento_orden_repuestos');
        Schema::table('mantenimiento_ordenes', fn (Blueprint $t) => $t->dropColumn(['tipo', 'equipo_parado', 'parada_inicio', 'parada_fin', 'causa_categoria', 'causa_detalle', 'solucion', 'accion_preventiva']));
    }
};
