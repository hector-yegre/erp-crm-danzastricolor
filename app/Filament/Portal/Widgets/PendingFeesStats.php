<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\FeeStatus;
use App\Models\StudentFee;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PendingFeesStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = auth()->user();
        $ids = $user->getAccessibleStudentIds();

        if ($ids === []) {
            return [
                Stat::make('Sin estudiantes vinculados', '—')
                    ->description('Tu cuenta aún no está asociada a ningún estudiante')
                    ->color('gray'),
            ];
        }

        $owing = StudentFee::query()
            ->whereIn('student_id', $ids)
            ->where('exonerated', false)
            ->whereIn('status', [FeeStatus::Pending->value, FeeStatus::PartiallyPaid->value, FeeStatus::Overdue->value])
            ->get();

        $owed = (float) $owing->sum(fn (StudentFee $fee) => $fee->totalDue());
        $nextDue = $owing->sortBy('due_date')->first()?->due_date;

        return [
            Stat::make('Total adeudado', '$ '.number_format($owed, 2))
                ->description($owing->count().' cuota(s) por pagar')
                ->color($owed > 0 ? 'danger' : 'success')
                ->icon('heroicon-m-banknotes'),

            Stat::make('Próximo vencimiento', $nextDue ? $nextDue->format('d/m/Y') : '—')
                ->description($nextDue && $nextDue->isPast() ? 'Vencida' : 'Al día o futuro')
                ->color($nextDue && $nextDue->isPast() ? 'danger' : 'success')
                ->icon('heroicon-m-calendar-days'),
        ];
    }
}
