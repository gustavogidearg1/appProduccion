<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 3: cronograma mensual. Permite reprogramar la próxima vez de un preventivo sin tocar su historial:
// si fecha_programada tiene valor, manda sobre el cálculo (último registro + frecuencia) hasta que se registre el preventivo.
// Solo agrega una columna: no modifica ni borra datos existentes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mantenimiento_tareas', function (Blueprint $t) {
            if (!Schema::hasColumn('mantenimiento_tareas', 'fecha_programada')) $t->date('fecha_programada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mantenimiento_tareas', function (Blueprint $t) {
            if (Schema::hasColumn('mantenimiento_tareas', 'fecha_programada')) $t->dropColumn('fecha_programada');
        });
    }
};
