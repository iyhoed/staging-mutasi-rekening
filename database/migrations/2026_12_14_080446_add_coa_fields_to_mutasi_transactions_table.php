<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mutasi_transactions', function (Blueprint $table) {
            $table->string('contra_coa_code')->nullable()->after('balance')->index();
            $table->timestamp('exported_at')->nullable()->after('inputted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mutasi_transactions', function (Blueprint $table) {
            $table->dropColumn(['contra_coa_code', 'exported_at']);
        });
    }
};
