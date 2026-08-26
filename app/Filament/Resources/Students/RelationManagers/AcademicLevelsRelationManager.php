<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Enums\LevelHistoryStatus;
use App\Models\AcademicLevel;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;

class AcademicLevelsRelationManager extends RelationManager
{
    protected static string $relationship = 'academicLevels';

    public function isReadOnly(): bool
    {
        return false;
    }

    protected function canAttach(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')
                ->label('Estatus')
                ->options(LevelHistoryStatus::class)
                ->default(LevelHistoryStatus::Active)
                ->required(),

            DatePicker::make('started_at')
                ->label('Fecha de Inicio')
                ->default(now())
                ->required(),

            DatePicker::make('finished_at')
                ->label('Fecha de Finalización')
                ->nullable(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nivel Académico')
                    ->searchable(),

                TextColumn::make('pivot.status')
                    ->label('Estatus')
                    ->badge()
                    ->color(fn (?string $state): string => LevelHistoryStatus::tryFrom((string) $state)?->getColor() ?? 'primary'),

                TextColumn::make('pivot.started_at')
                    ->label('Inicio')
                    ->date('d/m/Y'),

                TextColumn::make('pivot.finished_at')
                    ->label('Fin')
                    ->date('d/m/Y')
                    ->placeholder('En curso'),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Asignar Nivel Académico')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn ($query) => $query->where('is_active', true))
                    ->form(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),

                        Select::make('status')
                            ->label('Estatus')
                            ->options(LevelHistoryStatus::class)
                            ->default(LevelHistoryStatus::Active)
                            ->required(),

                        DatePicker::make('started_at')
                            ->label('Fecha de Inicio')
                            ->default(now())
                            ->required(),

                        // --- CONTROLES DE NOTIFICACIÓN ---
                        Toggle::make('notify_system')
                            ->label('Notificación interna en el sistema')
                            ->default(true),

                        Toggle::make('notify_email')
                            ->label('Enviar correo al estudiante/representante')
                            ->default(false),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $student = $this->getOwnerRecord();

                        // Si el nuevo nivel entra como 'active'
                        if (($data['status'] ?? 'active') === 'active') {
                            // Cierra el nivel activo anterior
                            $activeLevels = $student->academicLevels()
                                ->wherePivot('status', 'active')
                                ->get();

                            foreach ($activeLevels as $level) {
                                $student->academicLevels()->updateExistingPivot($level->id, [
                                    'status' => 'promoted',
                                    'finished_at' => $data['started_at'] ?? now(),
                                ]);
                            }
                        }

                        $data['user_id'] = auth()->id();

                        // Extraemos las banderas para no intentar guardarlas en la tabla pivote de la BD
                        $this->notifySystem = $data['notify_system'] ?? false;
                        $this->notifyEmail = $data['notify_email'] ?? false;

                        unset($data['notify_system'], $data['notify_email']);

                        return $data;
                    })
                    ->after(function (array $data, AcademicLevel $record) {
                        $student = $this->getOwnerRecord();

                        // 1. Notificación Interna (Filament System Notification)
                        if (! empty($this->notifySystem)) {
                            Notification::make()
                                ->title('Asignación de Nivel Académico')
                                ->body("Se ha asignado el nivel {$record->name} al estudiante {$student->first_name} {$student->last_name}.")
                                ->success()
                                ->sendToDatabase(auth()->user());
                        }

                        // 2. Notificación por Correo Electrónico
                        if (! empty($this->notifyEmail)) {
                            $email = $student->email ?? $student->representative?->email;

                            if ($email) {
                                // Aquí puedes despachar tu Mail class o Mailable de Laravel:
                                // Mail::to($email)->send(new LevelAssignedMail($student, $record));
                            }
                        }
                    }),
            ])
            ->actions([
                EditAction::make(),
                DetachAction::make()->label('Desvincular'),
            ]);
    }

    // Propiedades temporales para transferir las opciones del formulario al hook after()
    protected bool $notifySystem = false;
    protected bool $notifyEmail = false;
}