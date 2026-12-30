<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Proveedores: tabla propia (no se mezcla con Clientes), para Mantenimiento y más adelante Producción y Abastecimiento.
// Sus documentos (seguro, ART) llevan vencimiento y se renuevan sin perder el anterior. Solo agrega tablas.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('proveedores')) {
            Schema::create('proveedores', function (Blueprint $t) {
                $t->id();
                $t->string('CodSistema', 64)->nullable()->unique();
                $t->string('nombre');
                $t->string('cuit', 13)->nullable()->unique();
                $t->string('rubro', 120)->nullable();
                $t->string('contacto')->nullable();
                $t->string('email')->nullable();
                $t->string('telefono', 50)->nullable();
                $t->string('direccion')->nullable();
                $t->string('localidad', 120)->nullable();
                $t->text('observaciones')->nullable();
                $t->boolean('activo')->default(true);
                $t->string('creado_nombre')->nullable();
                $t->string('actualizado_nombre')->nullable();
                $t->timestamps();
                $t->index(['activo', 'nombre']);
            });
        }
        if (!Schema::hasTable('proveedor_documentos')) {
            Schema::create('proveedor_documentos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
                $t->string('tipo', 30);
                $t->string('titulo');
                $t->string('archivo_ruta')->nullable();
                $t->string('archivo_nombre')->nullable();
                $t->string('url', 1000)->nullable();
                $t->date('fecha_emision')->nullable();
                $t->date('vencimiento')->nullable()->index();
                $t->unsignedBigInteger('autor_id');
                $t->string('autor_nombre');
                $t->dateTime('anulado_en')->nullable();
                $t->string('anulado_nombre')->nullable();
                $t->text('motivo_anulacion')->nullable();
                $t->unsignedBigInteger('reemplazado_por_id')->nullable();
                $t->dateTime('reemplazado_en')->nullable();
                $t->string('reemplazado_nombre')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedor_documentos');
        Schema::dropIfExists('proveedores');
    }
};
