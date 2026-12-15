<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1. Tabla pivote representative_student (N:M) con parentesco, bandera de
     *    representante principal y autorización granular de acceso al portal.
     * 2. Backfill automático desde students.representative_id.
     * 3. Contacto adicional / emergencia en representatives.
     * 4. Perfil escolar (menores que estudian) y laboral/carrera (adultos) en students.
     */
    public function up(): void
    {
        Schema::create('representative_student', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('representative_id')->constrained('representatives')->restrictOnDelete();
            $table->string('relationship', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('portal_authorized')->default(false);
            $table->timestamps();

            $table->unique(['student_id', 'representative_id']);
            $table->index(['representative_id', 'portal_authorized']);
        });

        // Backfill de vínculos 1:N existentes sin perder ningún representante previo.
        $now = now();
        $existingLinks = DB::table('students')
            ->whereNotNull('representative_id')
            ->select(['id as student_id', 'representative_id'])
            ->get();

        foreach ($existingLinks as $link) {
            DB::table('representative_student')->insertOrIgnore([
                'student_id' => $link->student_id,
                'representative_id' => $link->representative_id,
                'relationship' => null,
                'is_primary' => true,
                'portal_authorized' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('representatives', function (Blueprint $table): void {
            $table->string('secondary_phone', 30)->nullable()->after('phone');
            $table->string('emergency_contact_name', 100)->nullable()->after('address');
            $table->string('emergency_contact_phone', 30)->nullable()->after('emergency_contact_name');
            $table->string('occupation', 120)->nullable()->after('emergency_contact_phone');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->boolean('is_studying')->default(false)->after('is_adult');
            $table->string('school_level', 100)->nullable()->after('is_studying');
            $table->string('institution_name', 150)->nullable()->after('school_level');
            $table->string('institution_address', 255)->nullable()->after('institution_name');
            $table->string('occupation', 120)->nullable()->after('institution_address');
            $table->string('work_address', 255)->nullable()->after('occupation');
            $table->string('career', 150)->nullable()->after('work_address');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn([
                'is_studying',
                'school_level',
                'institution_name',
                'institution_address',
                'occupation',
                'work_address',
                'career',
            ]);
        });

        Schema::table('representatives', function (Blueprint $table): void {
            $table->dropColumn([
                'secondary_phone',
                'emergency_contact_name',
                'emergency_contact_phone',
                'occupation',
            ]);
        });

        Schema::dropIfExists('representative_student');
    }
};
