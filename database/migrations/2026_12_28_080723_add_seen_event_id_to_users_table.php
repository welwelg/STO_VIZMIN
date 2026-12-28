<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Not a foreign key, because the events of a deleted trip are deleted too.
            $table->unsignedBigInteger('seen_event_id')->default(0)->after('is_active');
        });

        // What happened before there was a bell is not new to anyone.
        DB::table('users')->update(['seen_event_id' => (int) DB::table('shipment_events')->max('id')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('seen_event_id');
        });
    }
};
