<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Registro de los cambios de producto de una línea del plan: qué había, qué quedó, quién y por qué.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_producto_cambios')) {
            return;
        }
        Schema::create('plan_producto_cambios', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_produccion_id');
            $t->unsignedBigInteger('plan_producto_id');
            $t->unsignedBigInteger('producto_anterior_id');
            $t->string('producto_anterior_nombre');
            $t->unsignedBigInteger('producto_nuevo_id');
            $t->string('producto_nuevo_nombre');
            $t->text('motivo');
            $t->unsignedBigInteger('usuario_id')->nullable();
            $t->string('usuario_nombre');
            $t->timestamp('created_at')->nullable();
            $t->index('plan_produccion_id');
            $t->index('plan_producto_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_producto_cambios');
    }
};
