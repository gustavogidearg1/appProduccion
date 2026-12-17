<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('piezas', function (Blueprint $t) {
            $t->id();
            $t->string('cod', 30)->unique();
            $t->string('imagen_ruta')->nullable();
            $t->string('imagen_hash', 64)->nullable();
            $t->json('descriptor_json')->nullable();
            $t->text('descriptor_texto')->nullable();
            $t->boolean('activa')->default(true);
            $t->timestamps();
        });
        Schema::create('pieza_destinos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pieza_id')->constrained('piezas')->cascadeOnDelete();
            $t->string('cod_madre', 30)->nullable();
            $t->string('desc_madre')->nullable();
            $t->string('descripcion')->nullable();
            $t->string('espesor', 50)->nullable();
            $t->string('destino', 100)->nullable();
            $t->string('cod_conjunto', 30)->nullable();
            $t->string('conjunto')->nullable();
            $t->string('nota_control', 500)->nullable();
            $t->unsignedInteger('fila_excel');
            $t->timestamps();
            $t->index(['pieza_id', 'cod_madre']);
        });
        Schema::create('pieza_identificaciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('user_id');
            $t->string('foto_ruta');
            $t->string('estado', 10);
            $t->string('codigo', 30)->nullable();
            $t->json('candidatos')->nullable();
            $t->json('respuesta_json')->nullable();
            $t->string('modelo', 60)->nullable();
            $t->unsignedInteger('tokens_entrada')->default(0);
            $t->unsignedInteger('tokens_salida')->default(0);
            $t->boolean('confirmada')->nullable();
            $t->string('codigo_correcto', 30)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('pieza_identificaciones');
        Schema::dropIfExists('pieza_destinos');
        Schema::dropIfExists('piezas');
    }
};
