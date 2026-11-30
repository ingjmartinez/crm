<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('zona_encargado', function (Blueprint $table): void {
            $table->id();
            $table->integer('empleado_id')->nullable()->unique();
            $table->string('nombre', 100);
            $table->string('apellido', 100);
            $table->string('correo', 150)->nullable();
            $table->string('cedula', 11)->nullable()->unique();
            $table->string('telefono', 10)->nullable();
            $table->string('puesto', 30)->default('encargado');
            $table->timestamps();
        });

        Schema::create('zona_encargado_agencia', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('zona_encargado_id')->constrained('zona_encargado')->cascadeOnDelete();
            $table->integer('agencia_id');
            $table->foreign('agencia_id')->references('id')->on('agencias')->cascadeOnDelete();
            $table->timestamps();
            $table->unique('agencia_id');
        });

        Schema::create('zona_encargado_auditorias', function (Blueprint $table): void {
            $table->id();
            $table->string('accion', 20);
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usuario_nombre');
            $table->string('usuario_email');
            $table->unsignedBigInteger('registro_id')->nullable()->index();
            $table->string('empleado_nombre');
            $table->string('cedula', 20)->nullable();
            $table->string('puesto', 30);
            $table->json('datos');
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->index(['accion', 'created_at']);
            $table->index(['usuario_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zona_encargado_auditorias');
        Schema::dropIfExists('zona_encargado_agencia');
        Schema::dropIfExists('zona_encargado');
    }
};
