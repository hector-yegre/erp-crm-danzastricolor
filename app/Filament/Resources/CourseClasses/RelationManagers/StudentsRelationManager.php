<?php

namespace App\Filament\Resources\CourseClasses\RelationManagers;

use App\Models\AcademicLevel;
use App\Models\Student;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Set;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema; // Importación correcta para Filament v4
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'students';

    // Formulario adaptado a Filament v4 (usa Schema y ->components)
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('academic_level')
                    ->label('Nivel Académico')
                    ->options(AcademicLevel::query()->pluck('name', 'id'))
                    ->searchable()
                    ->nullable(),

                Select::make('status')
                    ->label('Estatus')
                    ->options([
                        'active' => 'Activo',
                        'transferred' => 'Transferido',
                        'finished' => 'Finalizado',
                        'dropped' => 'Retirado',
                    ])
                    ->default('active')
                    ->required(),

                DatePicker::make('enrolled_at')
                    ->label('Fecha de Inscripción')
                    ->default(now())
                    ->nullable(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('first_name')
            ->columns([
                TextColumn::make('first_name')
                    ->label('Estudiante')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('pivot.academic_level')
                    ->label('Nivel Académico')
                    ->formatStateUsing(fn ($state) => AcademicLevel::find($state)?->name ?? 'Sin asignar')
                    ->badge(),

                TextColumn::make('pivot.status')
                    ->label('Estatus')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'transferred' => 'warning',
                        'finished' => 'gray',
                        'dropped' => 'danger',
                        default => 'primary',
                    }),

                TextColumn::make('pivot.enrolled_at')
                    ->label('Inscripción')
                    ->date('d/m/Y'),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label('Agregar Estudiante Existente')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn ($query) => $query->where('students.status', 'active'))
                    ->form(fn (AttachAction $action): array => [
                        $action->getRecordSelect()
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                if (! $state) {
                                    return;
                                }

                                $student = Student::with('currentAcademicLevel')->find($state);
                                $currentLevel = $student?->currentAcademicLevel->first();

                                if ($currentLevel) {
                                    $set('academic_level', $currentLevel->id);
                                }
                            }),

                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options(AcademicLevel::query()->pluck('name', 'id'))
                            ->searchable()
                            ->nullable(),

                        Select::make('status')
                            ->label('Estatus')
                            ->options([
                                'active' => 'Activo',
                                'transferred' => 'Transferido',
                                'finished' => 'Finalizado',
                                'dropped' => 'Retirado',
                            ])
                            ->default('active')
                            ->required(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Inscripción')
                            ->default(now())
                            ->nullable(),
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['user_id'] = auth()->id();
                        return $data;
                    }),
            ])
            ->actions([
                EditAction::make(),
                DetachAction::make(),
                
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
   
}