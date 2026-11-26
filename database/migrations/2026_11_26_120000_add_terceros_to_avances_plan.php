<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('avances_produccion', function (Blueprint $t) {
            $t->string('modalidad_ejecucion', 16)->default('interno');
            $t->string('proveedor_tercero', 200)->nullable();
            $t->date('tercero_envio')->nullable();
            $t->date('tercero_retorno_previsto')->nullable();
            $t->date('tercero_recepcion')->nullable();
            $t->text('tercero_observaciones')->nullable();
        });
        Schema::create('avances_plan_terceros_historial', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_produccion_id')->constrained('planes_produccion');
            $t->foreignId('etapa_id')->constrained('etapas_produccion');
            $t->unsignedBigInteger('usuario_id')->nullable();
            $t->string('responsable');
            $t->json('anterior');
            $t->json('nuevo');
            $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('avances_plan_terceros_historial');
        Schema::table('avances_produccion', fn (Blueprint $t) => $t->dropColumn(['modalidad_ejecucion','proveedor_tercero','tercero_envio','tercero_retorno_previsto','tercero_recepcion','tercero_observaciones']));
    }
};
