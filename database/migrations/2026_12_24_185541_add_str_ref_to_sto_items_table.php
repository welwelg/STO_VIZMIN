<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sto_items', function (Blueprint $table) {
            $table->string('str_ref', 100)->nullable()->after('weeks_cover');
        });
    }

    public function down(): void
    {
        Schema::table('sto_items', function (Blueprint $table) {
            $table->dropColumn('str_ref');
        });
    }
};
