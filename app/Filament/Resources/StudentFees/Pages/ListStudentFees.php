<?php

namespace App\Filament\Resources\StudentFees\Pages;

use App\Filament\Resources\StudentFees\StudentFeeResource;
use App\Services\PaymentReminderService;
use App\Services\StudentFeesService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListStudentFees extends ListRecords
{
    protected static string $resource = StudentFeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateMonthlyFees')
                ->label('Generar Cuotas del Mes')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->visible(fn (): bool => (bool) auth()->user()?->isStaff())
                ->modalHeading('Generar cuotas mensuales')
                ->modalDescription('Genera las mensualidades de todos los estudiantes activos para el período indicado. Es idempotente: no duplica cuotas ya existentes.')
                ->form([
                    TextInput::make('period')
                        ->label('Período (Año-Mes)')
                        ->placeholder('2026-09')
                        ->default(fn (): string => now()->format('Y-m'))
                        ->regex('/^\d{4}-(0[1-9]|1[0-2])$/')
                        ->validationMessages([
                            'regex' => 'Usa el formato YYYY-MM (ej: 2026-09).',
                        ])
                        ->required(),

                    Toggle::make('dry_run')
                        ->label('Solo simular (vista previa sin guardar)')
                        ->default(false),
                ])
                ->action(function (array $data): void {
                    $period = trim((string) $data['period']);
                    $dryRun = (bool) ($data['dry_run'] ?? false);

                    if (! StudentFeesService::isValidPeriod($period)) {
                        Notification::make()
                            ->danger()
                            ->title('Período inválido')
                            ->body('Indica un período válido en formato YYYY-MM.')
                            ->send();

                        return;
                    }

                    $result = StudentFeesService::generateForPeriod($period, $dryRun);

                    $summary = ($dryRun ? '[Simulación] ' : '')
                        ."Período {$result['period']}: {$result['created']} nueva(s), "
                        ."{$result['existing']} ya existente(s), {$result['exonerated']} exonerada(s)";

                    if ($result['skipped'] !== []) {
                        $summary .= ', '.count($result['skipped']).' omitida(s) sin monto mensual definido.';
                    } else {
                        $summary .= '.';
                    }

                    Notification::make()
                        ->title($dryRun ? 'Simulación de generación completada' : 'Cuotas mensuales generadas')
                        ->body($summary)
                        ->color($result['skipped'] !== [] ? 'warning' : 'success')
                        ->send();
                }),

            Action::make('checkReminders')
                ->label('Verificar Vencimientos y Recordatorios')
                ->icon('heroicon-o-bell-alert')
                ->color('warning')
                ->visible(fn (): bool => (bool) auth()->user()?->isStaff())
                ->requiresConfirmation()
                ->modalHeading('Ejecutar verificación de vencimientos y recordatorios')
                ->modalDescription('Marcará como vencidas las cuotas que superaron sus días de gracia y enviará los recordatorios preventivos y de mora correspondientes (respetando la protección anti-spam del día).')
                ->action(function (): void {
                    $stats = PaymentReminderService::checkAndNotifyOverdueAndUpcoming();

                    $body = "Marcadas vencidas: {$stats['marked_overdue']} · "
                        ."Avisos iniciales de mora: {$stats['overdue_notified']} · "
                        ."Recordatorios recurrentes de mora: {$stats['recurring_overdue_notified']} · "
                        ."Recordatorios preventivos: {$stats['upcoming_notified']}";

                    if ($stats['errors'] > 0) {
                        $body .= " · Errores de envío: {$stats['errors']}.";
                    }

                    Notification::make()
                        ->title('Verificación completada')
                        ->body($body)
                        ->color($stats['errors'] > 0 ? 'warning' : 'success')
                        ->send();
                }),

            CreateAction::make()
                ->visible(fn (): bool => (bool) auth()->user()?->isStaff()),
        ];
    }
}
