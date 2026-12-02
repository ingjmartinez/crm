<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bi_encargado_usuarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('encargado_id')->unique()->constrained('zona_encargado')->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('incidencia_terminales', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('agencia_id')->index();
            $table->unsignedBigInteger('encargado_id')->index();
            $table->string('terminal', 40);
            $table->string('agencia_nombre');
            $table->string('encargado_nombre');
            $table->string('empresa')->nullable();
            $table->string('ruta')->nullable();
            $table->string('motivo', 40);
            $table->text('observacion');
            $table->string('evidencia_path')->nullable();
            $table->string('estado', 40)->default('reportada');
            $table->unsignedTinyInteger('abierta')->nullable()->default(1);
            $table->dateTime('inicio_en');
            $table->dateTime('cerrada_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['agencia_id', 'motivo', 'abierta'], 'incidencia_terminal_abierta_unica');
            $table->index(['estado', 'inicio_en']);
        });
        Schema::create('incidencia_terminal_eventos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('incidencia_id')->constrained('incidencia_terminales')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('usuario_nombre');
            $table->string('estado_anterior', 40)->nullable();
            $table->string('estado', 40);
            $table->text('nota');
            $table->timestamp('created_at');
        });
        Schema::create('bi_encargado_seguimiento_dias', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha');
            $table->unsignedTinyInteger('hora');
            $table->unsignedBigInteger('encargado_id');
            $table->string('encargado_nombre');
            $table->json('terminales');
            $table->decimal('ventas', 18, 2);
            $table->unsignedInteger('sin_ventas');
            $table->dateTime('capturado_en');
            $table->unique(['fecha', 'encargado_id', 'hora'], 'seguimiento_encargado_fecha_hora');
            $table->index(['encargado_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bi_encargado_seguimiento_dias');
        Schema::dropIfExists('incidencia_terminal_eventos');
        Schema::dropIfExists('incidencia_terminales');
        Schema::dropIfExists('bi_encargado_usuarios');
    }
};
