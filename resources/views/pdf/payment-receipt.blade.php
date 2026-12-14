<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: sans-serif; color: #1f2937; font-size: 12px; }
        .header { text-align: center; border-bottom: 3px solid #4f46e5; padding-bottom: 12px; margin-bottom: 18px; }
        .header img { height: 70px; margin-bottom: 6px; }
        .header h1 { font-size: 16px; color: #4f46e5; letter-spacing: 1px; }
        .header p { font-size: 10px; color: #6b7280; }
        .recibo-num { float: right; text-align: right; font-size: 11px; }
        .recibo-num strong { display: block; font-size: 15px; color: #111827; }
        .section { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .section td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; }
        .section td.label { color: #6b7280; width: 32%; font-weight: bold; }
        table.totals { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.totals td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; }
        table.totals td.r { text-align: right; }
        tr.usd td { background: #eef2ff; font-weight: bold; font-size: 13px; }
        .badge { display: inline-block; background: #dcfce7; color: #166534; padding: 3px 10px; border-radius: 4px; font-weight: bold; font-size: 11px; }
        .footer { margin-top: 26px; text-align: center; font-size: 9px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        @if ($logoPath = \App\Models\Settings::logoFilePath())
            <img src="{{ $logoPath }}" alt="Logo">
        @endif
        <h1>ESCUELA INTEGRAL DANZAS TRICOLOR</h1>
        <p>Recibo oficial de pago</p>
        <div class="recibo-num">
            RECIBO N°<strong>{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</strong>
            {{ optional($payment->approved_at)->format('d/m/Y H:i') }}
        </div>
    </div>

    <table class="section">
        <tr><td class="label">Estudiante</td><td>{{ $payment->student?->first_name }} {{ $payment->student?->last_name }}</td></tr>
        <tr><td class="label">Cédula</td><td>{{ $payment->student?->id_document ?? '—' }}</td></tr>
        <tr><td class="label">Concepto / Razón</td><td>{{ $payment->concept ?? ($payment->studentFee ? 'Mensualidad · '.$payment->studentFee->period : 'Pago no vinculado a cuota') }}</td></tr>
        <tr><td class="label">Método de pago</td><td>{{ \App\Enums\PaymentMethod::tryFrom($payment->payment_method)?->getLabel() ?? $payment->payment_method }}</td></tr>
        <tr><td class="label">Referencia</td><td>{{ $payment->reference_number ?? '—' }}</td></tr>
        <tr><td class="label">Cobrado por</td><td>{{ $payment->approver?->name ?? 'Caja' }}</td></tr>
    </table>

    <table class="totals">
        <tr><td>Monto pagado ({{ $payment->currency }})</td><td class="r">{{ number_format((float) $payment->amount, 2) }}</td></tr>
        @if ($payment->currency !== 'USD')
            <tr><td>Tasa BCV aplicada</td><td class="r">{{ number_format((float) $payment->exchange_rate, 4) }}</td></tr>
        @endif
        <tr class="usd"><td>Equivalente en USD</td><td class="r">$ {{ number_format((float) $payment->amount_in_usd, 2) }}</td></tr>
        <tr><td>Estado</td><td class="r"><span class="badge">APROBADO</span></td></tr>
    </table>

    <div class="footer">
        Documento generado el {{ now()->format('d/m/Y H:i') }} · Escuela Integral Danzas Tricolor<br>
        Conserve este recibo como comprobante de su pago.
    </div>
</body>
</html>
