<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: sans-serif; color: #1f2937; font-size: 11px; line-height: 1.4; }
        .header { text-align: center; border-bottom: 3px solid #4f46e5; padding-bottom: 10px; margin-bottom: 16px; }
        .header img { height: 55px; margin-bottom: 4px; }
        .header h1 { font-size: 14px; color: #4f46e5; letter-spacing: 1px; text-transform: uppercase; }
        .header p { font-size: 10px; color: #6b7280; }
        .title-box { text-align: center; margin-bottom: 14px; }
        .title-box strong { font-size: 13px; color: #111827; letter-spacing: .5px; }
        .title-box span { display: block; font-size: 10px; color: #6b7280; margin-top: 2px; }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 14px; background: #f9fafb; border: 1px solid #e5e7eb; }
        .info-grid td { padding: 6px 8px; border: 1px solid #e5e7eb; font-size: 10.5px; }
        .info-label { color: #6b7280; font-weight: bold; width: 18%; }
        .stats-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .stats-table td { width: 25%; text-align: center; padding: 8px; background: #eef2ff; border: 1px solid #c7d2fe; }
        .stats-table .num { font-size: 15px; font-weight: bold; color: #3730a3; display: block; }
        .stats-table .lbl { font-size: 9px; color: #4b5563; text-transform: uppercase; }
        h2 { font-size: 12px; color: #111827; margin: 14px 0 6px; border-left: 3px solid #4f46e5; padding-left: 6px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.data th { background: #eef2ff; color: #3730a3; text-align: left; font-size: 9.5px; text-transform: uppercase; letter-spacing: .4px; padding: 6px 7px; }
        table.data td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; font-size: 10px; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 4px; font-weight: bold; font-size: 9px; }
        .active { background: #dcfce7; color: #166534; }
        .promoted, .completed, .finished { background: #dbeafe; color: #1e40af; }
        .transferred { background: #fef3c7; color: #92400e; }
        .dropped { background: #fee2e2; color: #991b1b; }
        .beca { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; margin-left: 4px; }
        .empty { color: #6b7280; font-style: italic; padding: 6px 0; }
        .footer { margin-top: 24px; text-align: center; font-size: 9px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="header">
        @if ($logoPath = \App\Models\Settings::logoFilePath())
            <img src="{{ $logoPath }}" alt="Logo">
        @endif
        <h1>{{ $settings->school_name ?: 'ESCUELA INTEGRAL DANZAS TRICOLOR' }}</h1>
        <p>Récord Académico Oficial del Estudiante</p>
    </div>

    <div class="title-box">
        <strong>EXPEDIENTE Y TRAYECTORIA ACADÉMICA</strong>
        <span>Emitido el {{ $generated_at->format('d/m/Y H:i') }}</span>
    </div>

    <table class="info-grid">
        <tr>
            <td class="info-label">Estudiante</td>
            <td><strong>{{ $student->full_name }}</strong></td>
            <td class="info-label">Cédula / Doc.</td>
            <td>{{ $student->id_document ?: 'S/I' }}</td>
        </tr>
        <tr>
            <td class="info-label">Fecha Nacimiento</td>
            <td>{{ $student->birth_date?->format('d/m/Y') ?? '—' }}</td>
            <td class="info-label">Fecha Inscripción</td>
            <td>{{ $student->registration_date?->format('d/m/Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="info-label">Nivel Actual</td>
            <td><strong>{{ $current_level ?? 'Sin nivel activo' }}</strong></td>
            <td class="info-label">Estado</td>
            <td>{{ match ($student->status) { 'active' => 'Activo', 'inactive' => 'Inactivo', 'suspended' => 'Suspendido', default => $student->status } }}</td>
        </tr>
        <tr>
            <td class="info-label">Representante(s)</td>
            <td colspan="3">
                @if ($student->representatives->isNotEmpty())
                    @foreach ($student->representatives as $rep)
                        <div>
                            <strong>{{ $rep->full_name }}</strong>
                            @if ($rep->pivot->relationship) ({{ $rep->pivot->relationship }}) @endif
                            @if ($rep->pivot->is_primary) · Principal @endif
                            — C.I: {{ $rep->id_document }} · Tel: {{ $rep->phone }}@if ($rep->secondary_phone) / {{ $rep->secondary_phone }}@endif
                        </div>
                    @endforeach
                @elseif ($student->representative)
                    {{ $student->representative->full_name }}
                    (C.I: {{ $student->representative->id_document }}) · Tel: {{ $student->representative->phone ?: '—' }}
                @else
                    Mayor de edad / Autogestionado ({{ $student->email ?: 'Sin correo' }})
                @endif
            </td>
        </tr>
        @if ($student->is_adult && ($student->occupation || $student->is_studying))
            <tr>
                <td class="info-label">Ocupación</td>
                <td>{{ $student->occupation ?: '—' }}@if ($student->work_address) · {{ $student->work_address }}@endif</td>
                <td class="info-label">Estudios</td>
                <td>
                    @if ($student->is_studying)
                        {{ $student->career ?: 'Estudia' }}@if ($student->institution_name) · {{ $student->institution_name }}@endif
                    @else
                        No estudia actualmente
                    @endif
                </td>
            </tr>
        @elseif (! $student->is_adult && $student->is_studying)
            <tr>
                <td class="info-label">Escolaridad</td>
                <td>{{ $student->school_level ?: '—' }} · {{ $student->institution_name ?: '—' }}</td>
                <td class="info-label">Dir. Institución</td>
                <td>{{ $student->institution_address ?: '—' }}</td>
            </tr>
        @endif
    </table>

    <table class="stats-table">
        <tr>
            <td><span class="num">{{ $stats['levels_count'] }}</span><span class="lbl">Niveles Registrados</span></td>
            <td><span class="num">{{ $stats['active_classes_count'] }}</span><span class="lbl">Clases Activas</span></td>
            <td><span class="num">{{ $stats['transferred_classes_count'] }}</span><span class="lbl">Cambios de Clase</span></td>
            <td><span class="num">{{ $stats['finished_classes_count'] }}</span><span class="lbl">Clases Finalizadas</span></td>
        </tr>
    </table>

    <h2>1. Trayectoria de Niveles Académicos</h2>
    @if ($levels->isEmpty())
        <p class="empty">El estudiante aún no registra niveles académicos asignados.</p>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Nivel Académico</th>
                    <th>Estado</th>
                    <th>Fecha Inicio</th>
                    <th>Fecha Cierre</th>
                    <th>Registrado por</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($levels as $level)
                    <tr>
                        <td><strong>{{ $level['name'] }}</strong></td>
                        <td><span class="badge {{ $level['status'] }}">{{ $level['status_label'] }}</span></td>
                        <td>{{ $level['started_at'] }}</td>
                        <td>{{ $level['finished_at'] }}</td>
                        <td>{{ $level['assigned_by'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>2. Historial de Clases y Formaciones</h2>
    @if ($enrollments->isEmpty())
        <p class="empty">El estudiante aún no registra inscripciones en clases.</p>
    @else
        <table class="data">
            <thead>
                <tr>
                    <th>Clase / Formación</th>
                    <th>Tipo</th>
                    <th>Nivel</th>
                    <th>Docente(s)</th>
                    <th>Ingreso</th>
                    <th>Salida</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($enrollments as $row)
                    <tr>
                        <td>
                            <strong>{{ $row['class_name'] }}</strong>
                            @if ($row['exonerated'])
                                <span class="badge beca">Beca</span>
                            @endif
                        </td>
                        <td>{{ $row['class_type'] }}</td>
                        <td>{{ $row['level_name'] }}</td>
                        <td>{{ $row['teachers'] }}</td>
                        <td>{{ $row['enrolled_at'] }}</td>
                        <td>{{ $row['finished_at'] }}</td>
                        <td><span class="badge {{ $row['status'] }}">{{ $row['status_label'] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        Documento oficial de historial académico · {{ $settings->school_name ?: 'Escuela Integral Danzas Tricolor' }}
        @if ($settings->school_phone) · Tel: {{ $settings->school_phone }} @endif
        @if ($settings->school_email) · {{ $settings->school_email }} @endif
    </div>
</body>
</html>
