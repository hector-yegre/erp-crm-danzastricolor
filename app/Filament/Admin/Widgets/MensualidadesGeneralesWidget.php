<?php

namespace App\Filament\Admin\Widgets;

use App\Services\CobranzaReporteService;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Gráfico bar de las mensualidades generales (estimado / pagado / pendiente)
 * del rango seleccionado en los filtros de la página.
 */
class MensualidadesGeneralesWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 1;

    protected function getType(): string
    {
        return 'bar';
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Mensualidades generales';
    }

    public function getDescription(): string|Htmlable|null
    {
        [$desde, $hasta] = $this->getRango();

        return CobranzaReporteService::etiquetaMes($desde).' – '.CobranzaReporteService::etiquetaMes($hasta);
    }

    protected function getData(): array
    {
        [$desde, $hasta] = $this->getRango();

        return CobranzaReporteService::resumenParaChart(
            CobranzaReporteService::resumenMensual(CobranzaReporteService::mesesEnRango($desde, $hasta)),
        );
    }

    protected function getOptions(): array
    {
        [, $max] = $this->getRangoLimites();

        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => [
                'x' => ['stacked' => false],
                'y' => [
                    'beginAtZero' => true,
                    'min' => 0,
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

    protected function getRango(): array
    {
        $filtros = $this->pageFilters ?? [];

        return CobranzaReporteService::clampRango(
            $filtros['desde'] ?? null,
            $filtros['hasta'] ?? null,
        );
    }
}
