<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->restrictOnDelete();
            $table->foreignId('sto_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('load_type', 20);
            $table->timestamps();

            $table->unique(['shipment_id', 'sto_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_allocations');
    }
};
