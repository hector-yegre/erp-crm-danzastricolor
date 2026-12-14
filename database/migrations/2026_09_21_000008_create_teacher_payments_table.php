<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pagos / mensualidades pagadas al docente por la academia.
     */
    public function up(): void
    {
        Schema::create('teacher_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('restrict');
            $table->string('period', 7); // YYYY-MM (mensualidad del mes)
            $table->decimal('amount', 8, 2)->default(0);
            $table->string('status', 20)->default('pending'); // pending | paid
            $table->string('method', 50)->nullable();
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->date('paid_at')->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['teacher_id', 'period']);
            $table->unique(['teacher_id', 'period', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_payments');
    }
};