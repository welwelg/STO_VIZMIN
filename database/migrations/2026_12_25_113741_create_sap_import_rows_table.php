<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sap_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sap_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line');
            $table->string('sto_number')->nullable();
            $table->string('dr_number')->nullable();
            $table->string('cv_ref')->nullable();
            $table->string('sd_ref')->nullable();
            $table->string('item_code')->nullable();
            $table->string('quantity')->nullable();
            $table->string('result', 30);
            $table->string('reason', 500)->nullable();
            $table->json('old_values');
            $table->json('new_values');
            $table->boolean('asks_trip')->default(false);
            $table->foreignId('sto_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sto_dr_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('other_shipment_id')->nullable()->constrained('shipments')->nullOnDelete();
            $table->unique(['sap_import_id', 'line']);
            $table->index(['sap_import_id', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sap_import_rows');
    }
};
