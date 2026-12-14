<?php

namespace App\Filament\Portal\Pages;

use App\Filament\Portal\Widgets\MyClassPaymentsTable;
use App\Filament\Portal\Widgets\MyClassesTable;
use App\Filament\Portal\Widgets\MyFeesTable;
use App\Filament\Portal\Widgets\PaymentHistoryTable;
use App\Filament\Portal\Widgets\PendingFeesStats;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

class PortalDashboard extends BaseDashboard
{
    protected static ?string $title = 'Informacion general';

    protected function getHeaderActions(): array
    {
        $user = auth()->user();

        if (! $user) {
            return [];
        }

        $students = Student::query()
            ->whereIn('id', $user->getAccessibleStudentIds())
            ->orderBy('first_name')
            ->get();

        return $students->map(fn (Student $student): Action => Action::make("record_pdf_{$student->id}")
            ->label($students->count() > 1
                ? "Récord PDF · {$student->first_name}"
                : 'Descargar Récord Académico (PDF)')
            ->icon('heroicon-o-document-arrow-down')
            ->color('info')
            ->url(route('portal.students.academic-record', ['student' => $student->id]))
            ->openUrlInNewTab())
            ->all();
    }

    public function getHeaderWidgets(): array
    {
        return [
            PendingFeesStats::class,
            MyFeesTable::class,
            MyClassesTable::class,
            MyClassPaymentsTable::class,
            PaymentHistoryTable::class,
        ];
    }
}
