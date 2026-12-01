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
        if (Schema::hasTable('presupuesto_persona')) {
        return;
    }
        Schema::create('presupuesto_persona', function (Blueprint $table) {
            $table->id();

            $table->foreignId('presupuesto_id')
                ->constrained('presupuesto')
                ->cascadeOnDelete();

            $table->foreignId('persona_id')
                ->constrained('persona')
                ->cascadeOnDelete();

            // Evita asignar la misma persona dos veces al mismo presupuesto
            $table->unique(['presupuesto_id', 'persona_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presupuesto_persona');
    }
};