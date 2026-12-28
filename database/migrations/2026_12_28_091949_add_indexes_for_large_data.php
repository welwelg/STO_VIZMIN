<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            // The unfinished trips of a month, and those that wait for a branch date.
            $table->index(['monitoring_period_id', 'delivered_date']);
            $table->index(['delivered_date', 'atd']);
            // The trips that did not leave yet, and the days that trips left.
            $table->index('date_dispatched');
        });

        Schema::table('shipment_allocations', function (Blueprint $table) {
            // How much of an item is loaded, without reading the rows.
            $table->index(['sto_item_id', 'quantity']);
        });

        Schema::table('activity_log', function (Blueprint $table) {
            // The latest change of each user.
            $table->index('causer_id');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['monitoring_period_id', 'delivered_date']);
            $table->dropIndex(['delivered_date', 'atd']);
            $table->dropIndex(['date_dispatched']);
        });

        Schema::table('shipment_allocations', function (Blueprint $table) {
            $table->dropIndex(['sto_item_id', 'quantity']);
        });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropIndex(['causer_id']);
        });
    }
};
