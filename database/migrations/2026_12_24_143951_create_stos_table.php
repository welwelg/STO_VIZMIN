<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stos', function (Blueprint $table) {
            $table->id();
            $table->string('sto_number', 50)->unique();
            $table->foreignId('source_plant_id')->constrained()->restrictOnDelete();
            $table->foreignId('destination_id')->constrained()->restrictOnDelete();
            $table->string('source_area', 100)->nullable();
            $table->date('sto_date')->nullable();
            $table->date('transmittal_date')->nullable();
            $table->string('plan_to_dispatch_transmittal', 100)->nullable();
            $table->string('weeks_cover', 100)->nullable();
            $table->string('str_ref', 100)->nullable();
            $table->text('critical_rdd')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stos');
    }
};
