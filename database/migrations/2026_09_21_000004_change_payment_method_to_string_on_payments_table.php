<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los canales de pago son parametrizables: en vez de un enum fijo,
     * payment_method guarda el nombre del canal de pago configurado.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_method', 100)->default('transferencia_bs')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('payment_method', [
                'pago_movil',
                'transferencia_bs',
                'efectivo_bs',
                'efectivo_usd',
                'zelle',
                'binance',
                'punto_de_venta',
            ])->change();
        });
    }
};