<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Parámetros configurables de recordatorios de pago en settings y
     * trazabilidad del último recordatorio enviado en cuotas y pagos de clases.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('reminder_days_before')->default(3)->after('default_monthly_fee');
            $table->unsignedTinyInteger('overdue_reminder_interval_days')->default(7)->after('reminder_days_before');
        });

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->timestamp('last_reminder_sent_at')->nullable()->after('late_fee_percent');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('last_reminder_sent_at')->nullable()->after('concept');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('last_reminder_sent_at');
        });

        Schema::table('student_fees', function (Blueprint $table): void {
            $table->dropColumn('last_reminder_sent_at');
        });

        Schema::table('settings', function (Blueprint $table): void {
            $table->dropColumn(['reminder_days_before', 'overdue_reminder_interval_days']);
        });
    }
};
