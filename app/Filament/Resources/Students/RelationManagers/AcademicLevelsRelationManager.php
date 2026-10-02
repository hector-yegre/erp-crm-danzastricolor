<?php
namespace App\Filament\Resources\Students\RelationManagers;

use App\Models\AcademicLevel;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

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
                ->options([
                    'active' => 'Activo',
                    'promoted' => 'Promovido',
                    'completed' => 'Completado',
                    'dropped' => 'Retirado',
                ])
                ->default('active')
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
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'promoted' => 'info',
                        'completed' => 'gray',
                        'dropped' => 'danger',
                        default => 'primary',
                    }),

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
                            ->options([
                                'active' => 'Activo',
                                'promoted' => 'Promovido',
                                'completed' => 'Completado',
                                'dropped' => 'Retirado',
                            ])
                            ->default('active')
                            ->required(),

                        DatePicker::make('started_at')
                            ->label('Fecha de Inicio')
                            ->default(now())
                            ->required(),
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
                        return $data;
                    }),
            ])
            ->actions([
                EditAction::make(),
                DetachAction::make()->label('Desvincular'),
            ]);
    }
}