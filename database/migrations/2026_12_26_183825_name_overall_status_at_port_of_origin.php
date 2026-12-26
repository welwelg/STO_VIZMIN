<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The same name as the status at pier, unless an admin already chose
     * another one. A trip that left the warehouse gets it until its ATD.
     */
    public function up(): void
    {
        $this->rename('AT ORIGIN PORT', 'AT PORT OF ORIGIN');
        $this->changeWaitingTrips('DISPATCHED', 'AT_ORIGIN_PORT');
    }

    public function down(): void
    {
        $this->changeWaitingTrips('AT_ORIGIN_PORT', 'DISPATCHED');
        $this->rename('AT PORT OF ORIGIN', 'AT ORIGIN PORT');
    }

    private function rename(string $old, string $new): void
    {
        if (DB::table('overall_statuses')->where('name', $new)->doesntExist()) {
            DB::table('overall_statuses')->where('code', 'AT_ORIGIN_PORT')->where('name', $old)->update(['name' => $new]);
        }
    }

    private function changeWaitingTrips(string $oldCode, string $newCode): void
    {
        $ids = DB::table('overall_statuses')->pluck('id', 'code');

        if (isset($ids[$oldCode], $ids[$newCode])) {
            DB::table('shipments')
                ->where('overall_status_id', $ids[$oldCode])
                ->whereNotNull('date_dispatched')
                ->whereNull('atd')
                ->update(['overall_status_id' => $ids[$newCode]]);
        }
    }
};
