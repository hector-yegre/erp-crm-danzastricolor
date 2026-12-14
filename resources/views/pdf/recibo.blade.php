<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo de Pago</title>
    <style>
        body { font-family: sans-serif; font-size: 12px; color: #333; }
        .header { text-align: center; margin-bottom: 20px; border-bottom: 2px solid #e5e7eb; padding-bottom: 10px; }
        .table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        .table th, .table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        .table th { background-color: #f3f4f6; }
        .total { text-align: right; margin-top: 15px; font-weight: bold; font-size: 14px; }
    </style>
</head>
<body>
    <div class="header">
        @if ($logoPath = \App\Models\Settings::logoFilePath())
            <img src="{{ $logoPath }}" alt="Logo" style="height: 50px; margin-bottom: 6px;">
        @endif
        <h2>{{ mb_strtoupper(\App\Models\Settings::schoolName('DANZAS TRICOLOR')) }}</h2>
        <p>Comprobante de Pago / Inscripción</p>
    </div>

    <p><strong>Estudiante:</strong> {{ $student->first_name }} {{ $student->last_name }}</p>
    <p><strong>Fecha:</strong> {{ \Carbon\Carbon::parse($payment->created_at)->format('d/m/Y') }}</p>

    <table class="table">
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Método</th>
                <th>Referencia</th>
                <th>Monto</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Inscripción Inicial + Cuota Mes 1</td>
                <td>{{ strtoupper($payment->payment_method) }}</td>
                <td>{{ $payment->reference_number ?? 'N/A' }}</td>
                <td>{{ number_format($payment->amount, 2) }} {{ $payment->currency }}</td>
            </tr>
        </tbody>
    </table>

    <div class="total">
        <p>Monto Equiparable: ${{ number_format($payment->amount_in_usd, 2) }} USD</p>
    </div>
</body>
</html>