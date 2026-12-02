<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnaEmpleado = collect(Schema::getColumns('empleados'))->firstWhere('name', 'id');
        if ($columnaEmpleado === null) {
            throw new RuntimeException('No se encontró el ID de la maestra de empleados. Revise que la maestra esté disponible en esta conexión.');
        }
        $tipoEmpleado = str_contains($columnaEmpleado['type_name'], 'bigint') ? 'bigInteger' : 'integer';
        $sinSigno = str_contains($columnaEmpleado['type'], 'unsigned');

        if (! Schema::hasTable('usuario_empleados')) {
            Schema::create('usuario_empleados', function (Blueprint $table) use ($tipoEmpleado, $sinSigno): void {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $table->{$tipoEmpleado}('empleado_id')->unsigned($sinSigno)->unique();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('usuario_empleado_auditorias')) {
            Schema::create('usuario_empleado_auditorias', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedBigInteger('empleado_id')->index();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_nombre');
                $table->string('usuario_nombre');
                $table->string('empleado_nombre');
                $table->string('empresa', 50);
                $table->string('codigo_empleado', 100);
                $table->string('accion', 30);
                $table->text('motivo');
                $table->timestamp('created_at');
            });
        }
        $this->conservarVinculosAnteriores();
    }

    private function conservarVinculosAnteriores(): void
    {
        if (! Schema::hasTable('bi_encargado_usuarios') || ! Schema::hasTable('zona_encargado')) {
            return;
        }
        $vinculos = DB::table('bi_encargado_usuarios as vinculo')
            ->join('zona_encargado as encargado', 'encargado.id', '=', 'vinculo.encargado_id')
            ->join('empleados as empleado', 'empleado.id', '=', 'encargado.empleado_id')
            ->join('users as usuario', 'usuario.id', '=', 'vinculo.user_id')
            ->get(['vinculo.user_id', 'empleado.id as empleado_id', 'usuario.name', 'empleado.nombres',
                'empleado.apellidos', 'empleado.companyid', 'empleado.empleadoid']);

        DB::transaction(function () use ($vinculos): void {
            foreach ($vinculos as $vinculo) {
                $actual = DB::table('usuario_empleados')->where('user_id', $vinculo->user_id)->first();
                if ($actual && (int) $actual->empleado_id !== (int) $vinculo->empleado_id) {
                    continue;
                }
                if (! $actual) {
                    if (DB::table('usuario_empleados')->where('empleado_id', $vinculo->empleado_id)->exists()) {
                        continue;
                    }
                    DB::table('usuario_empleados')->insert(['user_id' => $vinculo->user_id, 'empleado_id' => $vinculo->empleado_id, 'created_at' => now(), 'updated_at' => now()]);
                }
                if (! DB::table('usuario_empleado_auditorias')->where('user_id', $vinculo->user_id)->where('empleado_id', $vinculo->empleado_id)->exists()) {
                    DB::table('usuario_empleado_auditorias')->insert(['user_id' => $vinculo->user_id, 'empleado_id' => $vinculo->empleado_id,
                        'usuario_nombre' => $vinculo->name, 'empleado_nombre' => trim($vinculo->nombres.' '.$vinculo->apellidos),
                        'empresa' => (string) $vinculo->companyid, 'codigo_empleado' => (string) $vinculo->empleadoid, 'accion' => 'migracion',
                        'actor_nombre' => 'Migración', 'motivo' => 'Vinculación explícita de BI conservada en la relación general.', 'created_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuario_empleado_auditorias');
        Schema::dropIfExists('usuario_empleados');
    }
};
