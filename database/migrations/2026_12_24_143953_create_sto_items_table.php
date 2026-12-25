<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sto_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sto_dr_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('line_number');
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['sto_dr_id', 'line_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sto_items');
    }
};
