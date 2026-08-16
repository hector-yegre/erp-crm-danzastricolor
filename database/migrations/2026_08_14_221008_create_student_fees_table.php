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
        Schema::create('student_fees', function (Blueprint $table) {
           $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_level_id')->constrained();
            
            $table->string('period'); // Ej: "2026-08"
            $table->decimal('amount', 8, 2); // Monto a cobrar en USD
            $table->date('due_date'); // Fecha límite de pago
            $table->enum('status', ['pending', 'partially_paid', 'paid', 'overdue'])->default('pending');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_fees');
    }
};
