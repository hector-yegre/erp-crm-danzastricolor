<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_fees', function (Blueprint $table) {
            // Acelera las consultas del cron: WHERE status IN (...) AND due_date ...
            $table->index(['status', 'due_date'], 'student_fees_status_due_date_index');

            // Garantiza una sola cuota por estudiante y período (ej: 2026-08)
            $table->unique(['student_id', 'period'], 'student_fees_student_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_fees', function (Blueprint $table) {
            $table->dropUnique('student_fees_student_period_unique');
            $table->dropIndex('student_fees_status_due_date_index');
        });
    }
};
