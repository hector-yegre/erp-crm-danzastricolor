<?php

namespace App\Filament\Resources\Students\Tables;

use App\Filament\Resources\Students\StudentResource;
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
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (Student $record): string => StudentResource::getUrl('view', ['record' => $record]))
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Estudiante')
                            ->formatStateUsing(fn ($record) => $record->first_name . ' ' . $record->last_name)
                            ->searchable(['first_name', 'last_name'])
                            ->sortable()
                            ->weight('bold')
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(),

                        TextColumn::make('id_document')
                            ->label('Cédula / Pasaporte')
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
                                ->placeholder('Sin teléfono')
                                ->searchable(),

                            TextColumn::make('email')
                                ->label('Correo Electrónico')
                                ->icon('heroicon-m-envelope')
                                ->searchable()
                                ->placeholder('Sin correo'),
                        ])
                        ->space(1)
                        ->grow(),

                        TextColumn::make('representative.first_name')
                            ->label('Representante')
                            ->formatStateUsing(fn ($record) => $record->representative 
                                ? "Rep: {$record->representative->first_name} {$record->representative->last_name}" 
                                : 'Sin Representante'
                            )
                            ->icon('heroicon-m-user')
                            ->color('gray')
                            ->badge()
                            ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                                'representative',
                                fn (Builder $rq) => $rq->where(fn (Builder $wq) => $wq
                                    ->where('first_name', 'like', "%{$search}%")
                                    ->orWhere('last_name', 'like', "%{$search}%")),
                            ))
                            ->sortable(['representative.first_name'])
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(),

                        TextColumn::make('status')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (string $state): string => match ($state) {
                                'active', 'Activo' => 'success',
                                'inactive', 'Inactivo' => 'danger',
                                'suspended', 'Suspendido' => 'warning',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'active' => 'Activo',
                                'inactive' => 'Inactivo',
                                'suspended' => 'Suspendido',
                                default => $state,
                            })
                            ->searchable()
                            ->verticalAlignment(VerticalAlignment::Center)
                            ->grow(false),
                    ])
                    ->from('md')
                    ->extraAttributes(['class' => 'items-center w-full pb-3']),
                ])->space(2),
            ])
            ->actionsPosition(RecordActionsPosition::BeforeCells)
            ->filters([
                TrashedFilter::make()
                    ->label('Estado en Sistema')
                    ->placeholder('Solo estudiantes activos')
                    ->trueLabel('Ver estudiantes desactivados')
                    ->falseLabel('Ver todos'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver'),
                Action::make('academicRecordPdf')
                    ->label('Récord PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->hidden(fn ($record): bool => $record->trashed())
                    ->url(fn (Student $record): string => route('admin.students.academic-record', ['student' => $record->getKey()]))
                    ->openUrlInNewTab(),
                EditAction::make()
                    ->hidden(fn ($record): bool => $record->trashed()),
                DeleteAction::make()
                    ->label('Desactivar'),
                RestoreAction::make()
                    ->label('Reactivar'),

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

                        try {
                            $user->notify(new StudentRegisteredNotification($record, $payment));

                            FilamentNotification::make()
                                ->title('Correo de bienvenida reenviado')
                                ->body("Se envió a {$user->email} un nuevo enlace válido por 7 días.")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            report($e);

                            FilamentNotification::make()
                                ->title('Error al enviar correo')
                                ->body('No se pudo conectar con el servidor SMTP. Revisa las credenciales de correo en .env.')
                                ->danger()
                                ->send();
                        }
                    }),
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