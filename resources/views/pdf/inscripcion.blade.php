<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Constancia de Inscripción</title>
    <style>
        @page {
            margin: 40px 50px;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            color: #1f2937;
            font-size: 13px;
            line-height: 1.6;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #4f46e5;
            padding-bottom: 15px;
            margin-bottom: 30px;
        }
        .header h1 {
            color: #312e81;
            font-size: 24px;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .header p {
            margin: 5px 0 0 0;
            color: #6b7280;
            font-size: 11px;
            text-transform: uppercase;
        }
        .doc-title {
            text-align: center;
            margin: 20px 0 30px 0;
        }
        .doc-title h2 {
            font-size: 18px;
            text-transform: uppercase;
            color: #1e1b4b;
            letter-spacing: 2px;
            text-decoration: underline;
        }
        .content {
            text-align: justify;
            margin-bottom: 30px;
            font-size: 14px;
            line-height: 1.8;
        }
        .details-box {
            background-color: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 15px;
            margin: 20px 0 30px 0;
        }
        .details-table {
            width: 100%;
            border-collapse: collapse;
        }
        .details-table td {
            padding: 6px 0;
            font-size: 13px;
        }
        .label {
            font-weight: bold;
            color: #4b5563;
            width: 35%;
        }
        .signatures-container {
            margin-top: 80px;
            width: 100%;
        }
        .signature-box {
            width: 100%;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #374151;
            width: 220px;
            margin: 0 auto 8px auto;
        }
        .signature-title {
            font-weight: bold;
            font-size: 12px;
            color: #111827;
        }
        .signature-sub {
            font-size: 10px;
            color: #6b7280;
        }
        .footer {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 9px;
            color: #9ca3af;
            border-top: 1px solid #f3f4f6;
            padding-top: 10px;
        }
    </style>
</head>
<body>

    <div class="header">
        @if ($logoPath = \App\Models\Settings::logoFilePath())
            <img src="{{ $logoPath }}" alt="Logo" style="height: 55px; margin-bottom: 6px;">
        @endif
        <h1>{{ mb_strtoupper(\App\Models\Settings::schoolName('ACADEMIA DANZAS TRICOLOR')) }}</h1>
        <p>Formación Artística Integral • Sistema de Gestión Académica</p>
    </div>

    <div class="doc-title">
        <h2>Constancia de Inscripción</h2>
    </div>

    <div class="content">
        Quien suscribe, la Dirección Académica de <strong>ACADEMIA DANZAS TRICOLOR</strong>, hace constar por medio de la presente que el/la alumno(a):
    </div>

    <div class="details-box">
        <table class="details-table">
            <tr>
                <td class="label">Nombres y Apellidos:</td>
                <td><strong>{{ $student->first_name }} {{ $student->last_name }}</strong></td>
            </tr>
            <tr>
                <td class="label">Documento de Identidad:</td>
                <td>{{ $student->id_document ?? 'Menor de Edad' }}</td>
            </tr>
            <tr>
                <td class="label">Fecha de Nacimiento:</td>
                <td>{{ \Carbon\Carbon::parse($student->birth_date)->format('d/m/Y') }}</td>
            </tr>
            <tr>
                <td class="label">Fecha de Inscripción:</td>
                <td>{{ \Carbon\Carbon::parse($student->registration_date)->format('d/m/Y') }}</td>
            </tr>
            <tr>
                <td class="label">Estatus Académico:</td>
                <td><span style="color: #059669; font-weight: bold;">ACTIVO</span></td>
            </tr>
            @if (! $student->is_adult && $student->is_studying)
                <tr>
                    <td class="label">Información Escolar:</td>
                    <td>{{ $student->school_level ?: '—' }} · {{ $student->institution_name ?: '—' }}@if ($student->institution_address) ({{ $student->institution_address }})@endif</td>
                </tr>
            @elseif ($student->is_adult)
                @if ($student->occupation)
                    <tr>
                        <td class="label">Ocupación:</td>
                        <td>{{ $student->occupation }}@if ($student->work_address) · {{ $student->work_address }}@endif</td>
                    </tr>
                @endif
                @if ($student->is_studying)
                    <tr>
                        <td class="label">Estudios Actuales:</td>
                        <td>{{ $student->career ?: '—' }}@if ($student->institution_name) · {{ $student->institution_name }}@endif</td>
                    </tr>
                @endif
            @endif
        </table>
    </div>

    <div class="content">
        Ha completado satisfactoriamente su proceso de inscripción y se encuentra formalmente registrado(a) para participar en las actividades y programas de formación de nuestra academia correspondientes al período lectivo actual.
    </div>

    <div class="content">
        Constancia que se expide a petición de la parte interesada, a los {{ now()->format('d') }} días del mes de {{ now()->locale('es')->monthName }} del año {{ now()->format('Y') }}.
    </div>

    <div class="signatures-container">
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-title">Dirección Académica</div>
            <div class="signature-sub">Danzas Tricolor</div>
        </div>
    </div>

    <div class="footer">
        Este documento es generado automáticamente por el sistema de gestión de Danzas Tricolor y posee validez institucional.
    </div>

</body>
</html>