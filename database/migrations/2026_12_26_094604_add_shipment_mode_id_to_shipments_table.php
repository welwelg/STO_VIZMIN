<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The mode was text, and only one of the modes that are now in the list.
     */
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->foreignId('shipment_mode_id')->nullable()->after('shipment_mode')->constrained()->restrictOnDelete();
        });

        foreach (DB::table('shipment_modes')->pluck('name', 'id') as $id => $name) {
            DB::table('shipments')->where('shipment_mode', $name)->update(['shipment_mode_id' => $id]);
        }

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('shipment_mode');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('shipment_mode', 50)->nullable()->after('shipment_mode_id');
        });

        foreach (DB::table('shipment_modes')->pluck('name', 'id') as $id => $name) {
            DB::table('shipments')->where('shipment_mode_id', $id)->update(['shipment_mode' => $name]);
        }

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipment_mode_id');
        });
    }
};
