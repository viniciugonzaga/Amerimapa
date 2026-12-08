<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Respostas dadas no Mapa Digital (web) ficam registradas como DIGITAL, separadas do mapa físico (MAP) e da lista (SCREEN). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_answers', function (Blueprint $table) {
            $table->enum('source', ['MAP', 'SCREEN', 'DIGITAL'])->default('SCREEN')->change();
        });
    }

    public function down(): void
    {
        Schema::table('match_answers', function (Blueprint $table) {
            $table->enum('source', ['MAP', 'SCREEN'])->default('SCREEN')->change();
        });
    }
};
