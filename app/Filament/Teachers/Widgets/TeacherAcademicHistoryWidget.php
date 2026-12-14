<?php

namespace App\Filament\Teachers\Widgets;

use App\Enums\LevelHistoryStatus;
use App\Models\AcademicLevel;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class TeacherAcademicHistoryWidget extends TableWidget
{
    public function table(Table $table): Table
    {
        $student = auth()->user()->teacher?->student;

        if (! $student) {
            return $table->query(fn (): Builder => AcademicLevel::query()->whereRaw('1 = 0'));
        }

        $studentId = $student->id;

        return $table
            ->heading('Mi historial académico (niveles)')
            ->query(fn (): Builder => AcademicLevel::query()
                ->whereHas('students', fn (Builder $q) => $q->whereKey($studentId))
                ->with(['students' => fn ($q) => $q->whereKey($studentId)])
                ->orderByDesc('academic_levels.updated_at'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nivel')
                    ->weight('bold')
                    ->icon('heroicon-m-academic-cap')
                    ->color('primary'),

                TextColumn::make('status')
                    ->label('Estatus')
                    ->badge()
                    ->formatStateUsing(fn ($state, AcademicLevel $record): string => LevelHistoryStatus::tryFrom((string) ($record->students->first()?->pivot?->status ?? ''))?->getLabel() ?? '—')
                    ->color(fn ($state, AcademicLevel $record): string => LevelHistoryStatus::tryFrom((string) ($record->students->first()?->pivot?->status ?? ''))?->getColor() ?? 'gray'),

                TextColumn::make('started_at')
                    ->label('Inicio')
                    ->formatStateUsing(fn ($state, AcademicLevel $record) => ($record->students->first()?->pivot?->started_at) ? \Carbon\Carbon::parse($record->students->first()->pivot->started_at)->format('d/m/Y') : null),

                TextColumn::make('finished_at')
                    ->label('Fin')
                    ->formatStateUsing(function ($state, AcademicLevel $record) {
                        $finished = $record->students->first()?->pivot?->finished_at;
                        if (! empty($finished)) {
                            return \Carbon\Carbon::parse($finished)->format('d/m/Y');
                        }
                        return 'En curso';
                    }),
            ])
            ->emptyStateHeading('Sin historial académico')
            ->emptyStateDescription('En este momento no participas como estudiante en ningún nivel.');
    }
}