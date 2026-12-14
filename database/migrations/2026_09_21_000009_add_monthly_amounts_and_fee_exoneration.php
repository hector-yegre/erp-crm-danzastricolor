<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1. students.monthly_amount: acuerdo mensual propio del estudiante (USD).
     *    Si es NULL, se usa settings.default_monthly_fee.
     * 2. settings.default_monthly_fee: mensualidad base por defecto (USD).
     * 3. student_fees: bandera de exoneración (historial reversible), motivo,
     *    y la foto/instantánea de días de gracia y recargo vigentes al crear la cuota.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->decimal('monthly_amount', 8, 2)->nullable()->after('payment_due_day');
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('default_monthly_fee', 8, 2)->default(100)->after('late_fee_percent');
        });

        Schema::table('student_fees', function (Blueprint $table) {
            $table->boolean('exonerated')->default(false)->after('status');
            $table->text('exoneration_reason')->nullable()->after('exonerated');
            $table->unsignedTinyInteger('grace_days')->default(0)->after('exoneration_reason');
            $table->decimal('late_fee_percent', 5, 2)->default(0)->after('grace_days');
        });
    }

    public function down(): void
    {
        Schema::table('student_fees', function (Blueprint $table) {
            $table->dropColumn(['exonerated', 'exoneration_reason', 'grace_days', 'late_fee_percent']);
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('default_monthly_fee');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('monthly_amount');
        });
    }
};