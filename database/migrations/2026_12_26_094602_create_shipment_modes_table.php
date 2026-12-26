<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The first modes are added here and not by MasterDataSeeder, so a system
     * in use gets them too. The admin can change them in Master data.
     */
    public function up(): void
    {
        Schema::create('shipment_modes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('shipment_modes')->insert(array_map(
            fn (string $name): array => ['name' => $name, 'created_at' => now(), 'updated_at' => now()],
            ['Door to Door', 'Door to Pier', 'Pier to Door', 'Pier to Pier'],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_modes');
    }
};
