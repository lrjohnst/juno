<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. true = de kernel zet het document klaar als bestand in workspace/context/;
     * false = het is wel beschikbaar via de API, maar de kernel verwerkt het zelf op een andere manier
     * (bijvoorbeeld in de prompt). Bestaande documenten blijven bestanden.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('file')->default(true)->after('follows_rollback');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('file');
        });
    }
};
