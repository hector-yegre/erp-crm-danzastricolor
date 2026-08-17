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
        //representa los niveles academicos 
        Schema::create('academic_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        // relaciona el nivel academico con el estudiante sirve para metricas de historiales que nivel y su desarrollo porfecional
        Schema::create('academic_student', function (Blueprint $table) {
            $table->id();
            // Relaciones
            $table->foreignId('student_id')->constrained('students')->onDelete('restrict');
            $table->foreignId('academic_level_id')->constrained('academic_levels')->onDelete('restrict');
            $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
            
            // Control temporal e historial
            $table->enum('status', ['active', 'promoted', 'completed', 'dropped'])->default('active');
            $table->date('started_at'); 
            $table->date('finished_at')->nullable(); // Cuándo ascendió o terminó
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {           
        Schema::dropIfExists('academic_student');
        Schema::dropIfExists('academic_levels');
    }
};
