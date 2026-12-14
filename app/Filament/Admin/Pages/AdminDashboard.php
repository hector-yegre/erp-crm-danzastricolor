<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\CobranzaDashboard;
use App\Filament\Admin\Widgets\EstadisticasGeneralesWidget;
use App\Filament\Admin\Widgets\MensualidadesDocenteWidget;
use App\Filament\Admin\Widgets\MensualidadesGeneralesWidget;
use App\Services\CobranzaReporteService;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;

/**
 * Dashboard de /admin: filtros de rango/docente + widgets nativos.
 *
 * La página expone el arreglo público `$filters` (punto de entrada para que
 * Filament pase `pageFilters` a los widgets) y el formulario embedded
 * `filtersForm` para editar el rango de meses y el docente.
 */
class AdminDashboard extends Dashboard
{
    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = -2;

    /**
     * @var array{desde: string|null, hasta: string|null, profesor: int|string|null}
     */
    public array $filters = [
        'desde' => null,
        'hasta' => null,
        'profesor' => null,
    ];

    public function boot(): void
    {
        [$desde, $hasta] = CobranzaReporteService::clampRango(
            $this->filters['desde'] ?? null,
            $this->filters['hasta'] ?? null,
        );

        $this->filters['desde'] = $desde;
        $this->filters['hasta'] = $hasta;
    }

    public function getFiltersForm(): Schema
    {
        return $this->getSchema('filtersForm');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->columns(['lg' => 3])->schema([
            Select::make('desde')
                ->statePath('filters.desde')
                ->label('Mes desde')
                ->placeholder('Mes inicial')
                ->options(fn (): array => CobranzaReporteService::mesesConDatos())
                ->searchable()
                ->selectablePlaceholder(false)
                ->live(),

            Select::make('hasta')
                ->statePath('filters.hasta')
                ->label('Mes hasta')
                ->placeholder('Mes final')
                ->options(fn (): array => CobranzaReporteService::mesesConDatos())
                ->searchable()
                ->selectablePlaceholder(false)
                ->live(),

            Select::make('profesor')
                ->statePath('filters.profesor')
                ->label('Docente')
                ->placeholder('Todos los docentes')
                ->options(fn (): array => CobranzaReporteService::docentesActivos())
                ->searchable()
                ->preload()
                ->live(),
        ]);
    }

    /**
     * Reemplaza el listado por defecto de widgets del panel.
     *
     * @return array<class-string<Widget>>
     */
    public function getWidgets(): array
    {
        return [
            EstadisticasGeneralesWidget::class,
            MensualidadesGeneralesWidget::class,
            MensualidadesDocenteWidget::class,
            CobranzaDashboard::class,
        ];
    }
}
