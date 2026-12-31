<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Links de solo lectura para conectar Excel (Power Query) o Power BI a las exportaciones.
// Se guarda solo el hash de la clave: el link completo se muestra una única vez al generarlo.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exportacion_accesos')) {
            return;
        }
        Schema::create('exportacion_accesos', function (Blueprint $t) {
            $t->id();
            $t->string('nombre', 100);
            $t->char('token_hash', 64)->unique();
            $t->unsignedBigInteger('user_id');
            $t->string('user_nombre');
            $t->timestamp('ultimo_uso_at')->nullable();
            $t->unsignedInteger('usos')->default(0);
            $t->timestamp('revocado_at')->nullable();
            $t->string('revocado_por')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exportacion_accesos');
    }
};
