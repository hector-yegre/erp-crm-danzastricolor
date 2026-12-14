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
        Schema::create('payment_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->enum('category', ['bank', 'mobile_payment', 'usd_wallet', 'cash', 'other'])->default('bank');
            $table->string('institution', 100)->nullable();
            $table->string('account_holder', 100)->nullable();
            $table->string('holder_document', 30)->nullable();
            $table->enum('account_type', ['ahorro', 'corriente'])->nullable();
            $table->string('account_number', 50)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_channels');
    }
};