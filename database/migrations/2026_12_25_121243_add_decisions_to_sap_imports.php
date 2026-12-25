<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sap_imports', function (Blueprint $table) {
            $table->unsignedInteger('rows_to_save')->default(0);
            $table->unsignedInteger('rows_done')->default(0);
            $table->unsignedInteger('rows_changed')->default(0);
        });

        Schema::table('sap_import_rows', function (Blueprint $table) {
            $table->string('cv_ref_clean')->nullable();
            $table->string('decision', 20)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decided_by_name')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->index(['sap_import_id', 'sto_number']);
            $table->index(['sap_import_id', 'cv_ref_clean']);
        });

        DB::table('sap_import_rows')->update([
            'cv_ref_clean' => DB::raw("nullif(upper(replace(replace(cv_ref, ' ', ''), '-', '')), '')"),
        ]);
    }

    public function down(): void
    {
        Schema::table('sap_import_rows', function (Blueprint $table) {
            $table->dropIndex(['sap_import_id', 'sto_number']);
            $table->dropIndex(['sap_import_id', 'cv_ref_clean']);
            $table->dropConstrainedForeignId('decided_by');
            $table->dropColumn(['cv_ref_clean', 'decision', 'decided_by_name', 'decided_at']);
        });

        Schema::table('sap_imports', function (Blueprint $table) {
            $table->dropColumn(['rows_to_save', 'rows_done', 'rows_changed']);
        });
    }
};
