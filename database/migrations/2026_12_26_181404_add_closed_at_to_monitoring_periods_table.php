<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_periods', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('month');
        });
    }

    public function down(): void
    {
        Schema::table('monitoring_periods', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
