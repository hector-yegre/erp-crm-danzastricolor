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
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            
            // Si es NULL = Es Mayor de edad (se representa a sí mismo)
            // Si tiene un ID = Es Menor de edad y este es su Representante
            $table->foreignId('representative_id')->nullable()->constrained('representatives')->nullOnDelete();
            
            $table->string('first_name');
            $table->string('last_name');
            
            // Cédula y contacto (Opcionales si es un niño sin Cédula o teléfono propio)
            $table->string('id_document')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('phone')->nullable();
            
            $table->enum('gender', ['male', 'female'])->nullable(); // Selección: masculino o femenino

            $table->date('birth_date'); // Indispensable para saber si es mayor/menor
            $table->integer('payment_due_day')->default(5); // Día de cobro (ej: 5 de cada mes)
            $table->enum('status', ['active', 'inactive', 'suspended'])->default('active');
            
            $table->timestamps();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
