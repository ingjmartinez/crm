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
        Schema::table('asistencias_bet', function (Blueprint $table): void {
            $table->index(['fecha', 'agencia_id'], 'bi_asistencias_fecha_agencia_index');
        });
        Schema::table('nomina_domingo_ventas', function (Blueprint $table): void {
            $table->index('fecha_transaccion', 'bi_nomina_ventas_fecha_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('asistencias_bet', function (Blueprint $table): void {
            $table->dropIndex('bi_asistencias_fecha_agencia_index');
        });
        Schema::table('nomina_domingo_ventas', function (Blueprint $table): void {
            $table->dropIndex('bi_nomina_ventas_fecha_index');
        });
    }
};
