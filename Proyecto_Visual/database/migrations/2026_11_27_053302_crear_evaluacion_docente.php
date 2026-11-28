<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluacion_docente', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('id_codigo');
            $table->unsignedInteger('id_actividad');
            $table->unsignedInteger('id_profesor')->nullable();
            $table->decimal('calificacion', 2, 1);
            $table->text('comentarios_generales')->nullable();
            $table->text('observaciones_codigo')->nullable();
            $table->char('huella_contenido', 64);
            $table->unsignedInteger('revision');
            $table->timestamps();
            $table->unique(['id_codigo', 'id_actividad']);
            $table->foreign('id_codigo')->references('id_codigo')->on('codigo')->cascadeOnDelete();
            $table->foreign('id_actividad')->references('id_actividad')->on('actividad')->cascadeOnDelete();
            $table->foreign('id_profesor')->references('id_usuario')->on('usuario')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluacion_docente');
    }
};
