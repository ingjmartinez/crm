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
            $table->decimal('porcentaje_tradicional', 5, 2)->default(90);
            $table->decimal('porcentaje_no_tradicional', 5, 2)->default(10);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bi_encargado_configuraciones', function (Blueprint $table) {
            $table->dropColumn(['porcentaje_tradicional', 'porcentaje_no_tradicional']);
        });
    }
};
