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
        Schema::create('escuelas', function (Blueprint $table) {
            $table->id();
            $table->string('cct', 15)->unique()->index(); // Indexado para búsqueda veloz
            $table->string('nombre');
            $table->string('entidad')->nullable(); // Opcional: Estado (ej: COAHUILA)
            $table->string('subsistema')->nullable(); // Opcional: (ej: DGETI)
            $table->timestamps();
         });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('escuelas');
    }
};
