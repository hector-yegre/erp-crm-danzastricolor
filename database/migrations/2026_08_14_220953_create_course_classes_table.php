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
        //representa las clases o cursor recurrentes o temporales que se dictan en la academia
        Schema::create('course_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['recurrent', 'temporary'])->default('recurrent');
            $table->date('start_date')->nullable(); // Útil para clases temporales o rango de vigencia
            $table->date('end_date')->nullable();
            
            // Aquí guardamos tanto los días como sus horas si varían, o simplemente un array de días
            $table->json('schedule')->nullable(); 
            
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        // represwenta el registro de los estudiantes que pertenecen a una clase en particular, con su estado y fechas de ingreso/salida
        Schema::create('course_class_students', function (Blueprint $table) {
            $table->id();
            
            // Llaves foráneas con integridad y protección contra borrados accidentales
            $table->foreignId('course_class_id')->constrained('course_classes')->onDelete('restrict');
            $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
            
            // Atributos de control temporal e historial
            $table->enum('status', ['active', 'transferred', 'finished', 'dropped'])->default('active');
            $table->date('enrolled_at'); // Cuándo entró a esta clase
            $table->date('finished_at')->nullable(); // Cuándo salió o cambió de clase (null si sigue activo)
            
            $table->timestamps();
        });


        Schema::create('course_student', function (Blueprint $table) {
            $table->id();
            
            // Relaciones
            $table->foreignId('course_id')->constrained('courses')->onDelete('restrict');
            $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
            
            // Control temporal e historial
            $table->enum('status', ['active', 'promoted', 'completed', 'dropped'])->default('active');
            $table->date('started_at'); // Cuándo entró a este nivel
            $table->date('finished_at')->nullable(); // Cuándo ascendió o terminó
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_student');
        Schema::dropIfExists('course_class_students');
        Schema::dropIfExists('course_classes');
    }
};
