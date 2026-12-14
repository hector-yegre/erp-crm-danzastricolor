<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enlace Docente <-> Usuario y Docente <-> Estudiante (docente que participa
     * como alumno), más las banderas de beca/exoneración en el registro de
     * participación de una clase (course_class_students).
     */
    public function up(): void
    {
        // Un docente puede tener una cuenta de acceso (users.teacher_id)
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('teacher_id')->nullable()->after('role')->constrained('teachers')->onDelete('restrict');
            $table->unique('teacher_id');
        });

        // Un docente que participa como estudiante tiene su ficha de Student enlazada
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('teacher_id')->nullable()->after('user_id')->constrained('teachers')->onDelete('restrict');
            $table->unique('teacher_id');
        });

        // Beca / exoneración al registrar la participación en una clase
        Schema::table('course_class_students', function (Blueprint $table) {
            $table->boolean('exonerated')->default(false)->after('is_active');
            $table->text('exoneration_reason')->nullable()->after('exonerated');
        });
    }

    public function down(): void
    {
        Schema::table('course_class_students', function (Blueprint $table) {
            $table->dropColumn(['exonerated', 'exoneration_reason']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['teacher_id']);
            $table->dropColumn('teacher_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['teacher_id']);
            $table->dropColumn('teacher_id');
        });
    }
};