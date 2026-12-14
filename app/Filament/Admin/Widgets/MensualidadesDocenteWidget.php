<?php

namespace App\Filament\Admin\Widgets;

use App\Services\CobranzaReporteService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Gráfico bar de las mensualidades por docente (estimado / pagado / pendiente)
 * del rango seleccionado; se filtra por el docente elegido en la página.
 */
class MensualidadesDocenteWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 1;

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Mensualidades por docente';
    }

    public function getDescription(): string|Htmlable|null
    {
        [$desde, $hasta] = $this->getRango();

        $periodo = CobranzaReporteService::etiquetaMes($desde).' – '.CobranzaReporteService::etiquetaMes($hasta);

        return $periodo.' · '.$this->getDocenteNombre();
    }

    protected function getData(): array
    {
        [$desde, $hasta] = $this->getRango();

        $profesorId = $this->getProfesorId();
        $studentIds = $profesorId['ids'];

        return CobranzaReporteService::resumenParaChart(
            CobranzaReporteService::resumenMensual(
                CobranzaReporteService::mesesEnRango($desde, $hasta),
                $studentIds,
            ),
        );
    }

    protected function getOptions(): array
    {
        [$min, $max] = $this->getRangoLimites();

        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => [
                'x' => ['stacked' => false],
                'y' => [
                    'beginAtZero' => true,
                    'min' => $min,
                    'max' => $max,
                ],
            ],
        ];
    }

    /**
     * @return array{int, int} [mín, máx] del eje Y según los datos.
     */
    protected function getRangoLimites(): array
    {
        $valores = [];

        foreach ($this->getData()['datasets'] ?? [] as $dataset) {
            foreach ($dataset['data'] ?? [] as $valor) {
                $valores[] = (float) $valor;
            }
        }

        $maximo = max(array_merge($valores, [0]));

        return [0, max(1, (int) ceil($maximo * 1.15))];
    }

    /**
     * @return array{id: int|null, ids: array<int, int>|null}
     */
    protected function getProfesorId(): array
    {
        $filtros = $this->pageFilters ?? [];

        $id = isset($filtros['profesor']) && $filtros['profesor'] !== '' && $filtros['profesor'] !== null
            ? (int) $filtros['profesor']
            : null;

        return [
            'id' => $id,
            'ids' => $id !== null ? CobranzaReporteService::studentIdsOfTeacher($id) : null,
        ];
    }

    protected function getDocenteNombre(): string
    {
        $profesorId = $this->getProfesorId();

        if ($profesorId['id'] === null) {
            return 'todos los docentes';
        }

        $docentes = CobranzaReporteService::docentesActivos();

        return $docentes[$profesorId['id']] ?? 'docente seleccionado';
    }

    protected function getRango(): array
    {
        $filtros = $this->pageFilters ?? [];

        return CobranzaReporteService::clampRango(
            $filtros['desde'] ?? null,
            $filtros['hasta'] ?? null,
        );
    }
}
