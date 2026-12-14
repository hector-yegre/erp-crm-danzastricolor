<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Asignación de docentes a clases con historial:
     * - Un docente puede impartir varias clases.
     * - Una clase puede tener hasta 2 docentes (titular + acompañante).
     * - El registro se conserva al retirar/cambiar (finished_at) para historial.
     */
    public function up(): void
    {
        Schema::create('course_class_teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_class_id')->constrained('course_classes')->onDelete('restrict');
            $table->foreignId('teacher_id')->constrained('teachers')->onDelete('restrict');
            $table->enum('role', ['main', 'support'])->default('main');
            $table->boolean('is_active')->default(true);
            $table->date('assigned_at');
            $table->date('finished_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'is_active']);
            $table->index(['course_class_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_class_teachers');
    }
};