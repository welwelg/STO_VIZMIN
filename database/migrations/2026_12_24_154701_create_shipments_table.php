<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitoring_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipping_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('trucker_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_status_id')->constrained()->restrictOnDelete();
            $table->foreignId('pier_status_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('overall_status_id')->constrained()->restrictOnDelete();
            $table->string('cv_ref', 50)->nullable();
            $table->string('cv_ref_clean', 50)->nullable()->index();
            $table->string('sd_ref', 50)->nullable();
            $table->string('booking_no', 50)->nullable();
            $table->string('vessel', 100)->nullable();
            $table->string('shipment_mode', 50)->nullable();
            $table->string('plate_number', 50)->nullable();
            $table->date('booking_date')->nullable();
            $table->date('dispatch_schedule')->nullable();
            $table->time('call_time_from')->nullable();
            $table->time('call_time_to')->nullable();
            $table->date('date_dispatched')->nullable();
            $table->date('etd')->nullable();
            $table->date('eta_port')->nullable();
            $table->date('latest_etd')->nullable();
            $table->date('latest_eta_port')->nullable();
            $table->date('atd')->nullable();
            $table->date('ata_port')->nullable();
            $table->date('discharged_date')->nullable();
            $table->date('delivered_date')->nullable();
            $table->text('remarks')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
