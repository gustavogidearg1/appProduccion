<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Control desde el celular: un control corregido guarda a cuál reemplaza (solo agrega).
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('mantenimiento_ejecuciones', 'corrige_id')) {
            Schema::table('mantenimiento_ejecuciones', function (Blueprint $t) {
                $t->unsignedBigInteger('corrige_id')->nullable()->after('version');
                $t->index('corrige_id', 'mant_ejec_corrige_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mantenimiento_ejecuciones', 'corrige_id')) {
            Schema::table('mantenimiento_ejecuciones', function (Blueprint $t) {
                $t->dropIndex('mant_ejec_corrige_index');
                $t->dropColumn('corrige_id');
            });
        }
    }
};
