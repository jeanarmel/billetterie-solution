<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recherche de billets par porteur (S6, BIL-605).
     * Les noms sont stockés « Prénom Nom » : un index B-tree ne sert qu'aux préfixes du prénom ;
     * le FULLTEXT indexe chaque mot, donc aussi le nom de famille.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->fullText('holder_name');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropFullText(['holder_name']);
        });
    }
};
