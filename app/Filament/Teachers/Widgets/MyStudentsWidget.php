<?php

namespace App\Filament\Teachers\Widgets;

use App\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyStudentsWidget extends TableWidget
{
    protected static ?int $sort = 2;

    public function table(Table $table): Table
    {
        $classIds = auth()->user()->teacher?->activeClasses()->pluck('course_classes.id')->all() ?? [];

        return $table
            ->heading('Mis estudiantes')
            ->query(fn (): Builder => Student::query()
                ->whereHas('courseClasses', function (Builder $q) use ($classIds): void {
                    $q->whereIn('course_classes.id', $classIds)
                        ->where('course_class_students.is_active', true);
                })
                ->with(['currentAcademicLevel'])
                ->withCount([
                    'courseClasses as active_classes_count' => fn (Builder $q) => $q->where('course_class_students.is_active', true),
                    'courseClasses as active_exonerated_count' => fn (Builder $q) => $q
                        ->where('course_class_students.is_active', true)
                        ->where('course_class_students.exonerated', true),
                ])
                ->where('status', 'active')
                ->orderBy('first_name'))
            ->columns([
                TextColumn::make('full_name')
                    ->label('Estudiante')
                    ->weight('bold')
                    ->icon('heroicon-m-user'),

                TextColumn::make('phone')
                    ->label('Teléfono')
                    ->placeholder('—'),

                TextColumn::make('level')
                    ->label('Nivel académico')
                    ->state(fn (Student $record): ?string => $record->currentAcademicLevel->first()?->name)
                    ->placeholder('—'),

                TextColumn::make('active_classes_count')
                    ->label('Clases')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('beca')
                    ->label('Beca / Exoneración')
                    ->badge()
                    ->color(fn (Student $record): string => ((int) ($record->active_exonerated_count ?? 0)) > 0 ? 'success' : 'gray')
                    ->icon(fn (Student $record): ?string => ((int) ($record->active_exonerated_count ?? 0)) > 0 ? 'heroicon-m-academic-cap' : null)
                    ->state(fn (Student $record): string => ((int) ($record->active_exonerated_count ?? 0)) > 0 ? 'Beca activa' : '—'),
            ]);
    }
}