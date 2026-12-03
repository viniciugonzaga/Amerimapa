<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * regioes_mapa: toda área tocável (ou agrupadora) do mapa físico. RN05, RN19, RN22
 * hardware_pin = "<endereço I2C do MPR121>:<eletrodo>", ex.: "5A:03" (único).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_regions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('hardware_pin', 20)->nullable()->unique();
            $table->enum('type', ['REGION', 'COUNTRY', 'STATE']);
            $table->foreignId('parent_id')->nullable()->constrained('map_regions')->restrictOnDelete();
            $table->string('iso_code', 8)->nullable()->unique();   // código do desenho SVG: BRA, CAN, BR-SP...
            $table->string('abbreviation', 8)->nullable();        // sigla (UF dos estados)
            $table->string('capital', 120)->nullable();
            $table->string('language', 120)->nullable();
            $table->string('short_description', 255)->nullable();
            $table->text('info')->nullable();
            $table->timestamps();

            $table->unique(['name', 'parent_id']);
            $table->index('type');
        });

        // Curiosidades de cada região (modo Curiosidades e feedback do Treino). RN18, RN22
        Schema::create('region_curiosities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained('map_regions')->cascadeOnDelete();
            $table->string('text', 500);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('region_curiosities');
        Schema::dropIfExists('map_regions');
    }
};
