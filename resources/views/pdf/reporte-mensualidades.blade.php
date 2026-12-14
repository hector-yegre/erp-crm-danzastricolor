<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: sans-serif; color: #1f2937; font-size: 11px; }
        .header { text-align: center; border-bottom: 3px solid #4f46e5; padding-bottom: 10px; margin-bottom: 16px; }
        .header img { height: 55px; margin-bottom: 4px; }
        .header h1 { font-size: 14px; color: #4f46e5; letter-spacing: 1px; }
        .header p { font-size: 10px; color: #6b7280; }
        .subtitle { text-align: center; margin-bottom: 16px; }
        .subtitle strong { font-size: 13px; color: #111827; }
        .subtitle span { display: block; font-size: 10px; color: #6b7280; margin-top: 2px; }
        h2 { font-size: 12px; color: #111827; margin: 18px 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        th { background: #eef2ff; color: #3730a3; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; padding: 6px 8px; }
        td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; }
        td.r, th.r { text-align: right; }
        tr.total td { font-weight: bold; background: #f8fafc; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-weight: bold; font-size: 10px; }
        .pending { background: #fef3c7; color: #92400e; }
        .partially_paid { background: #e0f2fe; color: #075985; }
        .overdue { background: #fee2e2; color: #991b1b; }
        .footer { margin-top: 22px; text-align: center; font-size: 9px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        @if ($logoPath = \App\Models\Settings::logoFilePath())
            <img src="{{ $logoPath }}" alt="Logo">
        @endif
        <h1>{{ mb_strtoupper(\App\Models\Settings::schoolName()) }}</h1>
        <p>Reporte de mensualidades</p>
    </div>

    <div class="subtitle">
        <strong>{{ \App\Services\CobranzaReporteService::etiquetaMes($desde) }} – {{ \App\Services\CobranzaReporteService::etiquetaMes($hasta) }}</strong>
        <span>Estimado (cuotas generadas no exoneradas) · Pagado (pagos aprobados) · Pendiente</span>
    </div>

    <h2>Resumen mensual</h2>
    <table>
        <thead>
            <tr>
                <th>Mes</th>
                <th class="r">Estimado ($)</th>
                <th class="r">Pagado ($)</th>
                <th class="r">Pendiente ($)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($meses as $mes)
                <tr>
                    <td>{{ \App\Services\CobranzaReporteService::etiquetaMes($mes) }}</td>
                    <td class="r">{{ number_format($resumen['estimado'][$mes] ?? 0, 2) }}</td>
                    <td class="r">{{ number_format($resumen['pagado'][$mes] ?? 0, 2) }}</td>
                    <td class="r">{{ number_format($resumen['pendiente'][$mes] ?? 0, 2) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total</td>
                <td class="r">{{ number_format(array_sum($resumen['estimado']), 2) }}</td>
                <td class="r">{{ number_format(array_sum($resumen['pagado']), 2) }}</td>
                <td class="r">{{ number_format(array_sum($resumen['pendiente']), 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if ($deudores->isEmpty())
        <h2>Quiénes deben</h2>
        <p>No hay deudas pendientes en el período.</p>
    @else
        <h2>Quiénes deben ({{ $deudores->count() }})</h2>
        <table>
            <thead>
                <tr>
                    <th>Estudiante</th>
                    <th>Cédula</th>
                    <th>Período</th>
                    <th class="r">Mensualidad ($)</th>
                    <th class="r">Recargo ($)</th>
                    <th class="r">Total ($)</th>
                    <th class="r">Abonado ($)</th>
                    <th class="r">Por pagar ($)</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($deudores as $deuda)
                    <tr>
                        <td>{{ $deuda['estudiante'] }}</td>
                        <td>{{ $deuda['cedula'] }}</td>
                        <td>{{ $deuda['peri_etiqueta'] }}</td>
                        <td class="r">{{ number_format($deuda['mensualidad'], 2) }}</td>
                        <td class="r">{{ number_format($deuda['recargo'], 2) }}</td>
                        <td class="r">{{ number_format($deuda['total'], 2) }}</td>
                        <td class="r">{{ number_format($deuda['abonado'], 2) }}</td>
                        <td class="r">{{ number_format($deuda['por_pagar'], 2) }}</td>
                        <td><span class="badge {{ $deuda['estado'] }}">{{ \App\Enums\FeeStatus::tryFrom($deuda['estado'])?->getLabel() ?? $deuda['estado'] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Documento generado el {{ now()->format('d/m/Y H:i') }} · Escuela Integral Danzas Tricolor
    </div>
</body>
</html>