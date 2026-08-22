<?php

namespace App\Filament\Portal\Pages;

use App\Filament\Portal\Widgets\MyClassesTable;
use App\Filament\Portal\Widgets\MyFeesTable;
use App\Filament\Portal\Widgets\PaymentHistoryTable;
use App\Filament\Portal\Widgets\PendingFeesStats;
use Filament\Pages\Dashboard as BaseDashboard;

class PortalDashboard extends BaseDashboard
{
    protected static ?string $title = 'Portal Familias';

    public function getHeaderWidgets(): array
    {
        return [
            PendingFeesStats::class,
            MyFeesTable::class,
            MyClassesTable::class,
            PaymentHistoryTable::class,
        ];
    }
}
