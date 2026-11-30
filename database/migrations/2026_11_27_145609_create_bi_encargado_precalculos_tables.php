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
        Schema::create('bi_encargado_configuraciones', function (Blueprint $table): void {
            $table->id();
            $table->decimal('tradicional', 14, 2)->nullable();
            $table->decimal('no_tradicional', 14, 2)->nullable();
            $table->decimal('recargas', 14, 2)->nullable();
            $table->unsignedBigInteger('actualizado_por')->nullable();
            $table->timestamps();
        });
        Schema::create('bi_encargado_dias', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha')->unique();
            $table->json('ventas');
            $table->json('horarios');
            $table->boolean('con_ventas')->default(false);
            $table->string('version_horarios', 64);
            $table->timestamp('calculado_en');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bi_encargado_dias');
        Schema::dropIfExists('bi_encargado_configuraciones');
    }
};
