<?php

namespace App\Filament\Resources\Students\Tables;

use App\Models\Student;
use App\Notifications\StudentRegisteredNotification;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('representative.first_name')
                    ->label('Representante')
                    ->formatStateUsing(fn ($state, $record) => $record->representative ? $record->representative->first_name . ' ' . $record->representative->last_name : 'N/A')
                    ->badge()
                    // Los puntos hacen que Filament genere json_extract sobre
                    // una columna inexistente ("malformed JSON" en SQLite);
                    // buscamos con whereHas explicito.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'representative',
                        fn (Builder $rq) => $rq->where(fn (Builder $wq) => $wq
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")),
                    ))
                    ->sortable(['representative.first_name']),

                TextColumn::make('first_name')
                    ->label('Nombre')
                    ->searchable(),

                TextColumn::make('last_name')
                    ->label('Apellido')
                    ->searchable(),

                TextColumn::make('id_document')
                    ->label('Cédula / Pasaporte')
                    ->searchable()
                    ->placeholder('N/A'),

                TextColumn::make('email')
                    ->label('Correo Electrónico')
                    ->placeholder('N/A')
                    ->searchable(),

                TextColumn::make('phone')
                    ->label('Teléfono')
                    ->placeholder('N/A')
                    ->searchable(),

                TextColumn::make('birth_date')
                    ->label('F. Nacimiento')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('payment_due_day')
                    ->label('Día de Pago')
                    ->numeric()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'danger',
                        'suspended' => 'warning',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Activo',
                        'inactive' => 'Inactivo',
                        'suspended' => 'Suspendido',
                        default => $state,
                    })
                    ->searchable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make()
                    ->label('Estado en Sistema')
                    ->placeholder('Solo estudiantes activos')
                    ->trueLabel('Ver estudiantes desactivados')
                    ->falseLabel('Ver todos'),
            ])
            ->recordActions([
                EditAction::make()
                ->hidden(fn ( $record): bool => $record->trashed()),
                DeleteAction::make()
                    ->label('Desactivar'),
                RestoreAction::make()
                    ->label('Reactivar'),

                // Reenvía el correo de bienvenida con un nuevo enlace firmado (7 días)
                Action::make('resendWelcome')
                    ->label('Reenviar Bienvenida')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Reenviar correo de bienvenida')
                    ->modalDescription('Se enviará un nuevo enlace para establecer contraseña (válido 7 días) junto a los PDF de inscripción. El enlace anterior quedará sin efecto al completar el registro.')
                    ->visible(fn (Student $record): bool => ($record->user ?? $record->representative?->user)?->manifest_accepted_at === null)
                    ->action(function (Student $record): void {
                        $user = $record->user ?? $record->representative?->user;

                        if (! $user) {
                            FilamentNotification::make()
                                ->title('No se puede reenviar')
                                ->body('El estudiante no tiene un usuario asociado (ni propio ni de su representante).')
                                ->danger()
                                ->send();
                            return;
                        }

                        $payment = $record->payments()->where('status', 'approved')->latest('id')->first();

                        if (! $payment) {
                            FilamentNotification::make()
                                ->title('No se puede reenviar')
                                ->body('El estudiante no tiene un pago aprobado registrado; la constancia y el recibo lo requieren.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $user->notify(new StudentRegisteredNotification($record, $payment));

                        FilamentNotification::make()
                            ->title('Correo de bienvenida reenviado')
                            ->body("Se envió a {$user->email} un nuevo enlace válido por 7 días.")
                            ->success()
                            ->send();
                    }),

                /* ForceDeleteAction::make()
                    ->label('Eliminar Definitivamente'), */
                    
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Desactivar Seleccionados'),
                    RestoreBulkAction::make()->label('Reactivar Seleccionados'),
                    ForceDeleteBulkAction::make()->label('Eliminar Definitivamente'),
                ]),
            ]);
    }
}