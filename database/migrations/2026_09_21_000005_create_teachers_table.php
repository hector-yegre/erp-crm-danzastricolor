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
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();

            // Información personal
            $table->string('first_name', 50);
            $table->string('last_name', 50);
            $table->string('id_document', 20)->unique()->nullable();
            $table->date('birth_date')->nullable();
            $table->enum('gender', ['female', 'male'])->nullable();

            // Información de contacto
            $table->string('email', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 255)->nullable();

            // Datos bancarios
            $table->string('bank_name', 100)->nullable();
            $table->enum('bank_account_type', ['ahorro', 'corriente'])->nullable();
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_account_holder', 100)->nullable();
            $table->string('bank_holder_document', 30)->nullable();

            // Mensualidad individual del docente
            $table->decimal('monthly_amount', 8, 2)->default(0);

            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teachers');
    }
};