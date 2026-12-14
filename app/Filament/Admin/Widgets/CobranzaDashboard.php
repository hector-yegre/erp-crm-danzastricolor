<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\FeeStatus;
use App\Services\CobranzaReporteService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Widget del dashboard /admin: resumen de cobranza, deudores y accesos a los
 * reportes PDF. Los gráficos viven en widgets ChartWidget nativos aparte; aquí
 * solo se leen los filtros compartidos de la página (pageFilters).
 */
class CobranzaDashboard extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.admin.cobranza-dashboard';

    protected int|string|array $columnSpan = 'full';

    /**
     * Todo los datos pre-calculados para la vista, de modo que cada fuente
     * (servicio) se consulte una sola vez por render.
     *
     * @return array<string, mixed>
     */
    public function getDatos(): array
    {
        [,$desde, $hasta] = $this->getRangoYAlcance();
        $meses = CobranzaReporteService::mesesEnRango($desde, $hasta);
        $alcance = $this->alcanceDocente();

        $resumenGlobal = CobranzaReporteService::resumenMensual($meses);
        $resumenDocente = CobranzaReporteService::resumenMensual($meses, $alcance);

        $sumar = static fn (array $r): array => [
            'estimado' => round(array_sum($r['estimado']), 2),
            'pagado' => round(array_sum($r['pagado']), 2),
            'pendiente' => round(array_sum($r['pendiente']), 2),
        ];

        $docentes = CobranzaReporteService::docentesActivos();
        $profesorId = $this->getProfesorId();
        $docenteNombre = $profesorId !== null
            ? ($docentes[$profesorId] ?? null)
            : null;

        return [
            'meses' => CobranzaReporteService::mesesConDatos(),
            'docentes' => $docentes,
            'desde' => $desde,
            'hasta' => $hasta,
            'profesorId' => $profesorId,
            'docenteNombre' => $docenteNombre,
            'totalesGlobal' => $sumar($resumenGlobal),
            'totalesDocente' => $sumar($resumenDocente),
            'deudoresGlobal' => CobranzaReporteService::deudores($meses),
            'deudoresDocente' => CobranzaReporteService::deudores($meses, $alcance),
            'urlMensualidades' => $this->reporteUrl('admin.reportes.mensualidades'),
            'urlDocente' => $this->reporteUrl('admin.reportes.docente'),
        ];
    }

    public function feeStatusLabel(string $status): string
    {
        return FeeStatus::tryFrom($status)?->getLabel() ?? $status;
    }

    public function feeStatusColor(string $status): string
    {
        return FeeStatus::tryFrom($status)?->getColor() ?? 'gray';
    }

    /**
     * @return array{int|null, string, string} [profesorId, desde, hasta].
     */
    protected function getRangoYAlcance(): array
    {
        $filtros = $this->pageFilters ?? [];

        [$desde, $hasta] = CobranzaReporteService::clampRango(
            $filtros['desde'] ?? null,
            $filtros['hasta'] ?? null,
        );

        return [$this->getProfesorId(), $desde, $hasta];
    }

    protected function getProfesorId(): ?int
    {
        $filtros = $this->pageFilters ?? [];

        if (! isset($filtros['profesor']) || $filtros['profesor'] === '' || $filtros['profesor'] === null) {
            return null;
        }

        return (int) $filtros['profesor'];
    }

    /**
     * Alcance de estudiantes del docente seleccionado (null = todos).
     *
     * @return array<int, int>|null
     */
    protected function alcanceDocente(): ?array
    {
        $profesorId = $this->getProfesorId();

        if ($profesorId === null) {
            return null;
        }

        return CobranzaReporteService::studentIdsOfTeacher($profesorId);
    }

    protected function reporteUrl(string $nombreRuta): string
    {
        $filtros = $this->pageFilters ?? [];

        $query = array_filter([
            'desde' => $filtros['desde'] ?? null,
            'hasta' => $filtros['hasta'] ?? null,
            'profesor' => $this->getProfesorId(),
        ], fn ($v): bool => $v !== null && $v !== '');

        return route($nombreRuta, $query);
    }
}
