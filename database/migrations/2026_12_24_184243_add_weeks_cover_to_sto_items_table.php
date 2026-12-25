<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sto_items', function (Blueprint $table) {
            $table->decimal('weeks_cover', 8, 2)->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('sto_items', function (Blueprint $table) {
            $table->dropColumn('weeks_cover');
        });
    }
};
