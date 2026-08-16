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
        Schema::create('payments', function (Blueprint $table) {
           $table->id();
        $table->foreignId('student_id')->constrained();
        $table->foreignId('student_fee_id')->nullable()->constrained()->nullOnDelete();
        
        // Métodos de pago venezolanos
        $table->enum('payment_method', [
            'pago_movil', 
            'transferencia_bs', 
            'efectivo_bs', 
            'efectivo_usd', 
            'zelle', 
            'binance', // USDT
            'punto_de_venta'
        ]);
        
        // Manejo multimoneda
        $table->decimal('amount', 12, 2); // Monto exacto que pagó (ej: 1500 Bs, o 40 USD)
        $table->string('currency', 3)->default('USD'); // USD, VES, EUR
        $table->decimal('exchange_rate', 10, 4)->default(1.0000); // Tasa BCV del día
        $table->decimal('amount_in_usd', 10, 2); // Equivalente en USD para tus reportes
        
        $table->string('reference_number')->nullable(); // Ref. de Pago Móvil o Hash Binance
        $table->string('receipt_path')->nullable(); // Foto del capture
        
        $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
        $table->foreignId('approved_by')->nullable()->constrained('users');
        $table->timestamp('approved_at')->nullable();
        $table->text('rejection_reason')->nullable();
        $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
