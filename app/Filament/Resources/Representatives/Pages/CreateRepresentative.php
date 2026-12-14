<?php

namespace App\Filament\Resources\Representatives\Pages;

use App\Filament\Resources\Representatives\RepresentativeResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateRepresentative extends CreateRecord
{
    protected static string $resource = RepresentativeResource::class;

    // Redirección por defecto tras guardar
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    // Personalización del botón Cancelar
    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->label('Cancelar')
            ->color('gray')
            ->url($this->getResource()::getUrl('index'));
    }
}