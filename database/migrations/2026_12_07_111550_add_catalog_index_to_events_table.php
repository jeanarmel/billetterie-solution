<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catalogue public (S6, BIL-606) : égalités d'abord (status, category), plage et tri ensuite (starts_at).
     * Sans filtre de catégorie, MySQL l'utilise encore par « skip scan » (peu de catégories distinctes).
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->index(['status', 'category', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['status', 'category', 'starts_at']);
        });
    }
};
