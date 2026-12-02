<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('usuario_empleados')) {
            return;
        }
        foreach (Schema::getForeignKeys('usuario_empleados') as $llave) {
            if ($llave['columns'] === ['empleado_id']) {
                Schema::table('usuario_empleados', function (Blueprint $table) use ($llave): void {
                    $table->dropForeign($llave['name'] ?? ['empleado_id']);
                });
            }
        }
    }

    /** La reversión conserva la compatibilidad con maestras que no admiten llaves foráneas. */
    public function down(): void {}
};
