<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sto_drs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sto_id')->constrained()->restrictOnDelete();
            $table->string('dr_number', 50)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sto_drs');
    }
};
