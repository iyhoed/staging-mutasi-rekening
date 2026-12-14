<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('mutasi_batches', function (Blueprint $table) {
            $table->unsignedSmallInteger('mutation_year')->nullable()->after('period');
        });
    }

    public function down(): void
    {
        Schema::table('mutasi_batches', function (Blueprint $table) {
            $table->dropColumn('mutation_year');
        });
    }
};