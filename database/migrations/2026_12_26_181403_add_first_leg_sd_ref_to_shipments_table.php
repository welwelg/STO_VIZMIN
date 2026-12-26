<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SAP has the SD of the first leg, as "Shipment Doc". Before it had a place
     * here, the title was remembered as not used, so it is known again now.
     */
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('first_leg_sd_ref', 50)->nullable()->after('cv_ref_clean');
        });

        DB::table('sap_column_titles')->where('title', 'shipment doc')->whereNull('field')->delete();
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn('first_leg_sd_ref');
        });
    }
};
