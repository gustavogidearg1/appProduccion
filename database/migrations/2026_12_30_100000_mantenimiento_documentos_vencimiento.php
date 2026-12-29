<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Documentos del equipo con vencimiento (certificados, habilitaciones, mediciones de puesta a tierra, etc.).
// Renovar = cargar el documento nuevo y marcar el anterior como reemplazado: el anterior queda en el historial.
// Solo agrega columnas: no modifica ni borra datos existentes.
return new class extends Migration
{
    private array $columnas = ['fecha_emision', 'vencimiento', 'emisor', 'reemplazado_por_id', 'reemplazado_en', 'reemplazado_nombre'];

    public function up(): void
    {
        Schema::table('mantenimiento_maquina_documentos', function (Blueprint $t) {
            $c = fn ($n) => !Schema::hasColumn('mantenimiento_maquina_documentos', $n);
            if ($c('fecha_emision')) $t->date('fecha_emision')->nullable();
            if ($c('vencimiento')) $t->date('vencimiento')->nullable()->index();
            if ($c('emisor')) $t->string('emisor')->nullable();
            if ($c('reemplazado_por_id')) $t->unsignedBigInteger('reemplazado_por_id')->nullable();
            if ($c('reemplazado_en')) $t->timestamp('reemplazado_en')->nullable();
            if ($c('reemplazado_nombre')) $t->string('reemplazado_nombre')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mantenimiento_maquina_documentos', function (Blueprint $t) {
            foreach ($this->columnas as $n) if (Schema::hasColumn('mantenimiento_maquina_documentos', $n)) {
                if ($n === 'vencimiento') $t->dropIndex(['vencimiento']);
                $t->dropColumn($n);
            }
        });
    }
};
