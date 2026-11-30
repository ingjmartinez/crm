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
        Schema::table('bi_encargado_configuraciones', function (Blueprint $table) {
            $table->unsignedTinyInteger('porcentaje_pago')->nullable()->default(60);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bi_encargado_configuraciones', function (Blueprint $table) {
            $table->dropColumn('porcentaje_pago');
        });
    }
};
