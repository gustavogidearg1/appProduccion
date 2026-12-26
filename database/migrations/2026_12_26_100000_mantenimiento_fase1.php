<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mantenimiento fase 1: modelo configurable (tipos, checklists con revisiones), ficha de máquina,
// controles (ejecuciones) con respuestas, decisiones del supervisor, operadores habilitados e historial.
// Solo agrega tablas y columnas; no modifica ni borra datos existentes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mantenimiento_tipos_maquina', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index();
            $t->string('nombre', 120); $t->text('descripcion')->nullable();
            $t->boolean('activo')->default(true); $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['company_id', 'nombre']);
        });
        Schema::create('mantenimiento_tipos_registro', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index();
            $t->string('nombre', 160); $t->text('descripcion')->nullable();
            $t->boolean('es_ley')->default(false); $t->string('norma')->nullable();
            $t->boolean('obligatorio')->default(true);
            $t->boolean('exige_firma')->default(true); $t->boolean('exige_adjunto')->default(false);
            $t->boolean('requiere_habilitacion')->default(false);
            $t->string('quien_completa', 30)->default('mantenimiento');
            $t->unsignedInteger('periodicidad_valor')->nullable(); $t->string('periodicidad_unidad', 15)->nullable();
            $t->text('ayuda')->nullable();
            $t->boolean('activo')->default(true); $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['company_id', 'nombre']);
        });
        Schema::create('mantenimiento_checklists', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index();
            $t->foreignId('tipo_registro_id')->constrained('mantenimiento_tipos_registro')->restrictOnDelete();
            $t->string('nombre', 160); $t->string('alcance', 20)->default('tipo_maquina');
            $t->foreignId('maquina_id')->nullable()->constrained('mantenimiento_maquinas')->restrictOnDelete();
            $t->foreignId('tipo_maquina_id')->nullable()->constrained('mantenimiento_tipos_maquina')->restrictOnDelete();
            $t->boolean('activo')->default(true); $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['company_id', 'nombre']);
        });
        Schema::create('mantenimiento_checklist_revisiones', function (Blueprint $t) {
            $t->id(); $t->foreignId('checklist_id')->constrained('mantenimiento_checklists')->restrictOnDelete();
            $t->unsignedInteger('numero'); $t->string('estado', 15)->default('borrador')->index();
            $t->longText('contenido'); $t->text('motivo')->nullable();
            $t->unsignedBigInteger('preparado_por')->nullable(); $t->string('preparado_nombre')->nullable();
            $t->unsignedBigInteger('aprobado_por')->nullable(); $t->string('aprobado_nombre')->nullable();
            $t->dateTime('vigente_desde')->nullable(); $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['checklist_id', 'numero']);
        });
        Schema::table('mantenimiento_maquinas', function (Blueprint $t) {
            $t->foreignId('tipo_maquina_id')->nullable()->constrained('mantenimiento_tipos_maquina')->restrictOnDelete();
            $t->string('serie', 120)->nullable(); $t->string('modelo', 120)->nullable();
            $t->unsignedSmallInteger('anio')->nullable();
            $t->decimal('horometro', 12, 1)->nullable(); $t->date('horometro_fecha')->nullable();
            $t->string('foto_ruta')->nullable(); $t->string('qr_token', 64)->nullable()->unique();
            // Bloqueo de uso: null = habilitada; 'frenada' = espera decisión del supervisor; 'en_reparacion'.
            $t->string('bloqueo', 20)->nullable()->index(); $t->dateTime('bloqueo_desde')->nullable();
            $t->text('bloqueo_motivo')->nullable();
        });
        Schema::create('mantenimiento_maquina_documentos', function (Blueprint $t) {
            $t->id(); $t->foreignId('maquina_id')->constrained('mantenimiento_maquinas')->restrictOnDelete();
            $t->string('titulo'); $t->string('tipo', 30)->default('manual');
            $t->string('url', 1000)->nullable(); $t->string('archivo_ruta')->nullable(); $t->string('archivo_nombre')->nullable();
            $t->unsignedBigInteger('autor_id'); $t->string('autor_nombre');
            $t->dateTime('anulado_en')->nullable(); $t->string('anulado_nombre')->nullable(); $t->text('motivo_anulacion')->nullable();
            $t->timestamps();
        });
        Schema::create('mantenimiento_ejecuciones', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index();
            $t->foreignId('maquina_id')->constrained('mantenimiento_maquinas')->restrictOnDelete();
            $t->foreignId('checklist_id')->constrained('mantenimiento_checklists')->restrictOnDelete();
            $t->foreignId('revision_id')->constrained('mantenimiento_checklist_revisiones')->restrictOnDelete();
            $t->unsignedInteger('revision_numero'); $t->longText('tipo_registro');
            $t->date('fecha')->index(); $t->time('hora')->nullable(); $t->decimal('horometro', 12, 1)->nullable();
            $t->unsignedBigInteger('user_id'); $t->string('user_nombre');
            $t->string('estado', 15)->default('borrador')->index(); $t->string('resultado', 10)->nullable();
            $t->boolean('equipo_frenado')->default(false); $t->boolean('decision_pendiente')->default(false);
            $t->boolean('declaracion')->default(false); $t->dateTime('firmado_en')->nullable(); $t->string('firmado_nombre')->nullable();
            $t->text('observaciones')->nullable(); $t->string('adjunto_ruta')->nullable(); $t->string('adjunto_nombre')->nullable();
            $t->dateTime('anulado_en')->nullable(); $t->string('anulado_nombre')->nullable(); $t->text('motivo_anulacion')->nullable();
            $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->index(['maquina_id', 'checklist_id', 'fecha']);
        });
        Schema::create('mantenimiento_ejecucion_respuestas', function (Blueprint $t) {
            $t->id(); $t->foreignId('ejecucion_id')->constrained('mantenimiento_ejecuciones')->restrictOnDelete();
            $t->string('item_clave', 60); $t->text('item');
            $t->string('respuesta', 12)->nullable(); $t->string('valor')->nullable(); $t->text('observacion')->nullable();
            $t->string('foto_ruta')->nullable(); $t->unsignedBigInteger('orden_id')->nullable(); $t->timestamps();
            $t->unique(['ejecucion_id', 'item_clave'], 'mant_resp_ejecucion_item_unique');
        });
        Schema::table('mantenimiento_ordenes', function (Blueprint $t) {
            $t->unsignedBigInteger('ejecucion_id')->nullable()->index(); $t->unsignedBigInteger('respuesta_id')->nullable();
        });
        Schema::create('mantenimiento_decisiones', function (Blueprint $t) {
            $t->id(); $t->foreignId('maquina_id')->constrained('mantenimiento_maquinas')->restrictOnDelete();
            $t->unsignedBigInteger('ejecucion_id')->nullable();
            $t->string('decision', 20); $t->text('motivo');
            $t->unsignedBigInteger('user_id'); $t->string('user_nombre'); $t->dateTime('decidido_en'); $t->timestamps();
        });
        Schema::create('mantenimiento_operadores', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index(); $t->unsignedBigInteger('user_id');
            $t->string('user_nombre'); $t->boolean('habilitado_autoelevador')->default(false);
            $t->date('fecha_capacitacion')->nullable(); $t->date('vencimiento_revalidacion')->nullable();
            $t->date('vencimiento_apto_medico')->nullable(); $t->date('vencimiento_credencial')->nullable();
            $t->text('observaciones')->nullable(); $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['company_id', 'user_id']);
        });
        Schema::create('mantenimiento_historial', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('company_id')->index();
            $t->string('entidad', 40); $t->unsignedBigInteger('entidad_id'); $t->string('accion', 40);
            $t->text('detalle')->nullable(); $t->unsignedBigInteger('user_id'); $t->string('user_nombre');
            $t->dateTime('created_at'); $t->index(['entidad', 'entidad_id']);
        });
    }

    public function down(): void
    {
        foreach (['historial', 'operadores', 'decisiones', 'ejecucion_respuestas', 'ejecuciones', 'maquina_documentos', 'checklist_revisiones', 'checklists'] as $tabla) Schema::dropIfExists('mantenimiento_'.$tabla);
        Schema::table('mantenimiento_ordenes', fn (Blueprint $t) => $t->dropColumn(['ejecucion_id', 'respuesta_id']));
        Schema::table('mantenimiento_maquinas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tipo_maquina_id');
            $t->dropColumn(['serie', 'modelo', 'anio', 'horometro', 'horometro_fecha', 'foto_ruta', 'qr_token', 'bloqueo', 'bloqueo_desde', 'bloqueo_motivo']);
        });
        Schema::dropIfExists('mantenimiento_tipos_registro'); Schema::dropIfExists('mantenimiento_tipos_maquina');
    }
};
