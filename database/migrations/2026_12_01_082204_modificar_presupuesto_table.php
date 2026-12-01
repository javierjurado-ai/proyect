<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('presupuesto', function (Blueprint $table) {
            $table->dropColumn(['nombre_formacion', 'ubicacion_formacion']);

            $table->integer('formacion_id')->nullable()->after('numero_alumnos');
            $table->foreign('formacion_id')
                ->references('id')->on('formacion')
                ->nullOnDelete();

            $table->string('estado_presupuesto', 30)->nullable()->after('fecha_bonificado');
        });
    }

    public function down(): void
    {
        Schema::table('presupuesto', function (Blueprint $table) {
            $table->dropForeign(['formacion_id']);
            $table->dropColumn(['formacion_id', 'estado_presupuesto']);

            $table->string('nombre_formacion', 45);
            $table->string('ubicacion_formacion', 90);
        });
    }
};