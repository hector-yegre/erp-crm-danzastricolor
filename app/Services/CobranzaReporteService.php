<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Cálculos compartidos del dashboard de cobranza (/admin) y de los reportes PDF.
 *
 * Cada método puede recibir un alcance de estudiantes (null = todos) para
 * filtrar por docente. Los períodos se manejan como "YYYY-MM".
 */
class CobranzaReporteService
{
    /** Colores de los datasets para los gráficos de Chart.js. */
    public const COLOR_ESTIMADO = '#6366f1';

    public const COLOR_PAGADO = '#10b981';

    public const COLOR_PENDIENTE = '#f59e0b';

    /** @var array<string, string> Nombres de los meses en español. */
    private const MESES_ES = [
        '01' => 'enero',
        '02' => 'febrero',
        '03' => 'marzo',
        '04' => 'abril',
        '05' => 'mayo',
        '06' => 'junio',
        '07' => 'julio',
        '08' => 'agosto',
        '09' => 'septiembre',
        '10' => 'octubre',
        '11' => 'noviembre',
        '12' => 'diciembre',
    ];

    /**
     * Meses (YYYY-MM) que tienen cuotas generadas, ordenados ascendentemente.
     * Si aún no hay datos, devuelve el mes actual para no dejar la página vacía.
     *
     * @return array<int, string>
     */
    public static function mesesConDatos(): array
    {
        $meses = StudentFee::query()
            ->select('period')
            ->distinct()
            ->orderBy('period')
            ->pluck('period')
            ->all();

        return $meses !== [] ? $meses : [now()->format('Y-m')];
    }

    /**
     * Valida/secamos los filtros de rango de meses.
     *
     * @return array{string, string} [desde, hasta]
     */
    public static function clampRango(?string $desde, ?string $hasta): array
    {
        $meses = self::mesesConDatos();
        $min = $meses[0];
        $max = max($meses[array_key_last($meses)], now()->format('Y-m'));

        $desde = self::validarMes($desde) ? $desde : $min;

        if (! self::validarMes($hasta)) {
            $hasta = $max;
        }

        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return [$desde, $hasta];
    }

    /**
     * @return array<int, string> Meses (YYYY-MM) entre $desde y $hasta inclusive.
     */
    public static function mesesEnRango(string $desde, string $hasta): array
    {
        $mesh = [];

        $actual = Carbon::createFromFormat('!Y-m', $desde);
        $limite = Carbon::createFromFormat('!Y-m', $hasta);

        while ($actual->lte($limite)) {
            $mesh[] = $actual->format('Y-m');
            $actual->addMonth();
        }

        return $mesh;
    }

    public static function validarMes(?string $mes): bool
    {
        if (! $mes || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) !== 1) {
            return false;
        }

        return $mes >= '2000-01';
    }

    /**
     * Etiqueta legible de un mes, ej. "septiembre 2026".
     */
    public static function etiquetaMes(string $mes): string
    {
        [$anio, $num] = explode('-', $mes);

        return ucfirst(self::MESES_ES[$num] ?? $num).' '.$anio;
    }

    /**
     * Lista de docentes activos para el selector [id => nombre].
     *
     * @return array<int, string>
     */
    public static function docentesActivos(): array
    {
        return Teacher::query()
            ->where('is_active', true)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get()
            ->mapWithKeys(fn (Teacher $t): array => [$t->getKey() => $t->full_name])
            ->all();
    }

    /**
     * IDs de estudiantes que tienen alguna clase activa en las clases vigentes
     * del docente. Null = sin filtro (todas las mensualidades).
     *
     * @return array<int, int>|null
     */
    public static function studentIdsOfTeacher(?int $teacherId): ?array
    {
        if ($teacherId === null) {
            return null;
        }

        $classIds = Teacher::query()
            ->findOrFail($teacherId)
            ->activeClasses()
            ->pluck('course_classes.id')
            ->all();

        if ($classIds === []) {
            return [];
        }

        return Student::query()
            ->join('course_class_students', 'course_class_students.student_id', '=', 'students.id')
            ->whereIn('course_class_students.course_class_id', $classIds)
            ->where('course_class_students.is_active', true)
            ->where('students.status', 'active')
            ->distinct()
            ->pluck('students.id')
            ->all();
    }

    /**
     * Resumen mensual del rango: estimado (cuotas generadas), pagado
     * (pagos aprobados vinculados a cuotas) y pendiente (estimado - pagado).
     *
     * @param  array<int, string>  $meses
     * @param  array<int, int>|null  $studentIds
     * @return array{meses: array<int, string>, estimado: array<string, float>, pagado: array<string, float>, pendiente: array<string, float>}
     */
    public static function resumenMensual(array $meses, ?array $studentIds = null): array
    {
        $cuotas = StudentFee::query()
            ->whereIn('period', $meses)
            ->where('exonerated', false)
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->get(['id', 'period', 'amount', 'due_date', 'status', 'exonerated', 'grace_days', 'late_fee_percent']);

        $pagosPorCuota = $cuotas->isEmpty()
            ? collect()
            : Payment::query()
                ->where('status', PaymentStatus::Approved->value)
                ->whereIn('student_fee_id', $cuotas->pluck('id'))
                ->selectRaw('student_fee_id, SUM(amount_in_usd) as total')
                ->groupBy('student_fee_id')
                ->pluck('total', 'student_fee_id');

        $resumen = array_fill_keys($meses, 0.0);
        $pagadoPorMes = array_fill_keys($meses, 0.0);
        $pendiente = array_fill_keys($meses, 0.0);

        foreach ($cuotas as $cuota) {
            $mes = $cuota->period;
            $abonado = round((float) ($pagosPorCuota[$cuota->id] ?? 0.0), 2);
            $totalExigible = round($cuota->totalDue(), 2);

            $resumen[$mes] = round($resumen[$mes] + (float) $cuota->amount, 2);
            $pagadoPorMes[$mes] = round($pagadoPorMes[$mes] + $abonado, 2);

            if ($cuota->status !== 'paid') {
                $pendiente[$mes] = round($pendiente[$mes] + max($totalExigible - $abonado, 0.0), 2);
            }
        }

        return [
            'meses' => $meses,
            'estimado' => $resumen,
            'pagado' => $pagadoPorMes,
            'pendiente' => $pendiente,
        ];
    }

    /**
     * Datos listos para el gráfico de Chart.js a partir de un resumen.
     *
     * @param  array{meses: array<int, string>, estimado: array<string, float>, pagado: array<string, float>, pendiente: array<string, float>}  $resumen
     * @return array{labels: array<int, string>, datasets: array<int, array<string, mixed>>}
     */
    public static function resumenParaChart(array $resumen): array
    {
        $labels = array_map(
            fn (string $mes): string => self::etiquetaMes($mes),
            $resumen['meses'],
        );

        $dataset = fn (string $clave, string $label, string $color): array => [
            'label' => $label,
            'data' => array_values(array_map(
                fn (string $mes): float => $resumen[$clave][$mes] ?? 0.0,
                $resumen['meses'],
            )),
            'backgroundColor' => $color,
        ];

        return [
            'labels' => $labels,
            'datasets' => [
                $dataset('estimado', 'Estimado', self::COLOR_ESTIMADO),
                $dataset('pagado', 'Pagado', self::COLOR_PAGADO),
                $dataset('pendiente', 'Pendiente', self::COLOR_PENDIENTE),
            ],
        ];
    }

    /**
     * Cuotas aún adeudadas (pendiente/abonada/vencida) del rango, con su
     * estudiante y lo abonado. Ordenadas por período y apellido.
     *
     * @param  array<int, string>  $meses
     * @param  array<int, int>|null  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    public static function deudores(array $meses, ?array $studentIds = null): Collection
    {
        $cuotas = StudentFee::query()
            ->with('student')
            ->whereIn('period', $meses)
            ->whereIn('status', ['pending', 'partially_paid', 'overdue'])
            ->where('exonerated', false)
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->orderBy('period')
            ->orderByDesc('due_date')
            ->get();

        return self::deudoresDesdeCuotas($cuotas);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, StudentFee>  $cuotas
     * @return Collection<int, array<string, mixed>>
     */
    private static function deudoresDesdeCuotas($cuotas): Collection
    {
        $abonado = Payment::query()
            ->whereIn('student_fee_id', $cuotas->pluck('id'))
            ->where('status', PaymentStatus::Approved->value)
            ->selectRaw('student_fee_id, SUM(amount_in_usd) as total')
            ->groupBy('student_fee_id')
            ->pluck('total', 'student_fee_id');

        return $cuotas->map(function (StudentFee $cuota) use ($abonado): array {
            $estudiante = $cuota->student;
            $pagado = round((float) ($abonado[$cuota->getKey()] ?? 0.0), 2);
            $total = round($cuota->totalDue(), 2);

            return [
                'cuota' => $cuota,
                'student_id' => $estudiante?->getKey(),
                'estudiante' => $estudiante?->full_name ?? 'Estudiante eliminado',
                'cedula' => $estudiante?->id_document ?? '—',
                'telefono' => $estudiante?->phone ?? '—',
                'periodo' => $cuota->period,
                'peri_etiqueta' => self::etiquetaMes($cuota->period),
                'vence' => $cuota->due_date?->format('d/m/Y') ?? '—',
                'mensualidad' => round((float) $cuota->amount, 2),
                'recargo' => round($cuota->surchargeAmount(), 2),
                'total' => $total,
                'abonado' => $pagado,
                'por_pagar' => round(max($total - $pagado, 0.0), 2),
                'estado' => $cuota->status,
            ];
        })->values();
    }
}
