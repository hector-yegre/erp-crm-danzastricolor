<?php

namespace App\Filament\Resources\Teachers\Tables;

use App\Filament\Resources\Teachers\TeacherResource;
use App\Models\Teacher;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TeachersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Teacher $record): string => TeacherResource::getUrl('view', ['record' => $record]))
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Docente')
                            ->formatStateUsing(fn (Teacher $record): string => $record->first_name.' '.$record->last_name)
                            ->searchable(['first_name', 'last_name'])
                            ->sortable()
                            ->weight('bold')
                            ->icon('heroicon-m-academic-cap')
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(),

                        TextColumn::make('id_document')
                            ->label('Cédula')
                            ->icon('heroicon-m-identification')
                            ->prefix('CI: ')
                            ->searchable()
                            ->sortable()
                            ->placeholder('S/I')
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(),

                        Stack::make([
                            TextColumn::make('phone')
                                ->label('Teléfono')
                                ->icon('heroicon-m-phone')
                                ->searchable()
                                ->placeholder('Sin teléfono'),
                            TextColumn::make('email')
                                ->label('Correo')
                                ->icon('heroicon-m-envelope')
                                ->searchable()
                                ->placeholder('Sin correo'),
                        ])
                        ->space(1)
                        ->grow(),

                        TextColumn::make('bank_name')
                            ->label('Banco')
                            ->icon('heroicon-m-scale')
                            ->formatStateUsing(fn (Teacher $record): ?string => $record->bank_name
                                ? trim($record->bank_name.' '.($record->bank_account_number ?? ''))
                                : null)
                            ->badge()
                            ->color('gray')
                            ->placeholder('Sin cuenta'),
                        TextColumn::make('activeClasses')
                            ->label('Clases')
                            ->badge()
                            ->color('primary')
                            ->state(fn (Teacher $record): int => $record->activeClasses()->count()),
                        TextColumn::make('monthly_amount')
                            ->label('Mensualidad')
                            ->money('USD')
                            ->sortable()
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(false),
                        TextColumn::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo')
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(false),

                        TextColumn::make('user.email')
                            ->label('Cuenta')
                            ->badge()
                            ->color(fn (?string $state): string => $state ? 'info' : 'gray')
                            ->formatStateUsing(fn (?string $state): string => $state ? 'Con usuario' : 'Sin cuenta')
                            ->tooltip(fn (Teacher $record): string => $record->user?->email ?? 'Activa la cuenta de acceso desde Editar')
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(false),
                    ])
                    ->from('md')
                    ->extraAttributes(['class' => 'items-center w-full pb-3']),
                ])->space(2),
            ])
            ->actionsPosition(RecordActionsPosition::BeforeCells)
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Solo activos')
                    ->falseLabel('Solo inactivos'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver'),
                EditAction::make()
                    ->label('Editar'),
                Action::make('toggleActive')
                    ->label(fn (Teacher $record): string => $record->is_active ? 'Inactivar' : 'Activar')
                    ->icon(fn (Teacher $record): string => $record->is_active ? 'heroicon-o-user-minus' : 'heroicon-o-user-plus')
                    ->color(fn (Teacher $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Teacher $record): string => $record->is_active
                        ? 'Inactivar docente'
                        : 'Activar docente')
                    ->modalDescription(fn (Teacher $record): string => $record->is_active
                        ? "Se inactivará a {$record->first_name} {$record->last_name}. Las clases vigentes se mantienen pero no podrá asignarse a nuevas clases."
                        : "Se reactivará a {$record->first_name} {$record->last_name}.")
                    ->action(function (Teacher $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Docente activado' : 'Docente inactivado')
                            ->body("{$record->first_name} {$record->last_name} " . ($record->is_active ? 'ya está disponible.' : 'ya no está disponible para nuevas asignaciones.'))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}