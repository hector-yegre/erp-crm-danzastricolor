<?php

namespace App\Filament\Resources\StudentFees\Pages;

use App\Filament\Resources\StudentFees\StudentFeeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStudentFees extends ListRecords
{
    protected static string $resource = StudentFeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // El botón de crear cuota solo estará visible para Administradores y Staff
            CreateAction::make()
                ->visible(fn () => auth()->user()->hasRole(['root', 'admin', 'staff'])),
        ];
    }
}