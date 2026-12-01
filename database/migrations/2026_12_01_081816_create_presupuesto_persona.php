<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuesto_persona', function (Blueprint $table) {
            // INT, igual que el resto de tablas del proyecto
            $table->integer('id', true);

            // Mismo tipo que presupuesto.id y persona.id (INT): con foreignId() serían BIGINT y la FK falla
            $table->integer('presupuesto_id');
            $table->integer('persona_id');

            // Evita asignar la misma persona dos veces al mismo presupuesto
            $table->unique(['presupuesto_id', 'persona_id']);

            $table->foreign('presupuesto_id')->references('id')->on('presupuesto')->cascadeOnDelete();
            $table->foreign('persona_id')->references('id')->on('persona')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presupuesto_persona');
    }
};