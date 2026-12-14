<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Costo adicional parametrizable por clase eventual/temporal: al inscribir
     * un estudiante no exonerado se genera un pago automático con este monto.
     * payments.concept identifica para qué concepto se emitió el pago (clase,
     * taller, etc.) cuando no está vinculado a una mensualidad.
     */
    public function up(): void
    {
        Schema::table('course_classes', function (Blueprint $table) {
            $table->boolean('has_extra_cost')->default(false);
            $table->string('extra_cost_label', 255)->nullable();
            $table->decimal('extra_cost_amount', 10, 2)->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('concept', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('concept');
        });

        Schema::table('course_classes', function (Blueprint $table) {
            $table->dropColumn(['has_extra_cost', 'extra_cost_label', 'extra_cost_amount']);
        });
    }
};