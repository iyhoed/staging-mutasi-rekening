<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mutasi_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mutasi_batch_id')->constrained()->cascadeOnDelete();
            $table->string('dedup_key')->unique();
            $table->string('trx_date', 20);
            $table->string('trx_no', 100)->nullable();
            $table->string('dc', 5)->nullable(); // DB atau CR
            $table->string('branch', 50)->nullable();
            $table->string('nominal_display', 40);
            $table->string('nominal_dot', 40);
            $table->string('nominal_comma', 40);
            $table->text('description');
            $table->string('balance', 40)->nullable();
            $table->boolean('is_inputted')->default(false);
            $table->timestamp('inputted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutasi_transactions');
    }
};