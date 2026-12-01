<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_contables', function (Blueprint $table): void {
            $table->id();
            $table->string('company_id', 3);
            $table->date('mes');
            $table->unsignedInteger('revision');
            $table->string('estado', 20)->default('pendiente');
            $table->text('motivo');
            $table->unsignedBigInteger('creado_por');
            $table->unsignedBigInteger('publicado_por')->nullable();
            $table->timestamp('confirmado_en');
            $table->timestamp('calculado_en')->nullable();
            $table->timestamp('publicado_en')->nullable();
            $table->decimal('r20', 18, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            $table->unsignedInteger('terminales')->default(0);
            $table->unsignedBigInteger('movimientos')->default(0);
            $table->json('clasificaciones')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'mes', 'revision'], 'cierres_empresa_mes_revision_unique');
            $table->index(['estado', 'mes', 'company_id']);
        });
        Schema::create('cierre_contable_detalles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cierre_contable_id')->constrained('cierres_contables')->cascadeOnDelete();
            $table->string('terminal', 100);
            $table->string('nombre');
            $table->json('centros');
            $table->decimal('gasto_fijo', 18, 2);
            $table->decimal('r20', 18, 2);
            $table->decimal('total', 18, 2);
            $table->unique(['cierre_contable_id', 'terminal'], 'cierre_terminal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierre_contable_detalles');
        Schema::dropIfExists('cierres_contables');
    }
};
