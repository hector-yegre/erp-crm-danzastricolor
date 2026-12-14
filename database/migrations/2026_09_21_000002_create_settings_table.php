<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('school_name', 255)->default('Escuela integral danzas tricolor');
            $table->string('school_phone', 50)->nullable();
            $table->string('school_email', 255)->nullable();
            $table->string('school_address', 255)->nullable();
            $table->json('currencies')->nullable();
            $table->decimal('default_exchange_rate', 12, 4)->default(1.0000);
            $table->unsignedTinyInteger('default_fee_due_day')->default(10);
            $table->unsignedTinyInteger('grace_days')->default(0);
            $table->decimal('late_fee_percent', 5, 2)->default(0.00);
            $table->timestamps();
        });

        DB::table('settings')->insert([
            'id' => 1,
            'school_name' => 'Escuela integral danzas tricolor',
            'currencies' => json_encode(['VES', 'USD', 'EUR']),
            'default_exchange_rate' => 1.0000,
            'default_fee_due_day' => 10,
            'grace_days' => 0,
            'late_fee_percent' => 0.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};