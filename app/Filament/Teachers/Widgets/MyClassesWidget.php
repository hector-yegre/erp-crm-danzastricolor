<?php

namespace App\Filament\Teachers\Widgets;

use App\Enums\TeacherClassRole;
use App\Models\CourseClass;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyClassesWidget extends TableWidget
{
    protected static ?int $sort = 1;

    public function table(Table $table): Table
    {
        $teacher = auth()->user()->teacher;

        if (! $teacher) {
            return $table->query(fn (): Builder => CourseClass::query()->whereRaw('1 = 0'));
        }

        $teacherId = $teacher->id;

        return $table
            ->heading('Mis clases asignadas')
            ->query(fn (): Builder => CourseClass::query()
                ->whereHas('teachers', fn (Builder $q) => $q
                    ->where('teachers.id', $teacherId)
                    ->where('course_class_teachers.is_active', true))
                ->with(['teachers' => fn ($q) => $q
                    ->where('teachers.id', $teacherId)
                    ->where('course_class_teachers.is_active', true)])
                ->withCount(['students' => fn (Builder $q) => $q->where('course_class_students.is_active', true)])
                ->orderByDesc('course_classes.updated_at'))
            ->columns([
                TextColumn::make('name')
                    ->label('Clase / Materia')
                    ->weight('bold')
                    ->icon('heroicon-m-book-open')
                    ->color('primary'),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'recurrent' ? 'primary' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $state === 'recurrent' ? 'Frecuente' : 'Eventual'),

                TextColumn::make('role')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(fn ($state, CourseClass $record): string => TeacherClassRole::tryFrom((string) ($record->teachers->first()?->pivot?->role ?? ''))?->getLabel() ?? '—')
                    ->color(fn ($state, CourseClass $record): string => ($record->teachers->first()?->pivot?->role ?? '') === 'main' ? 'primary' : 'info'),

                TextColumn::make('assigned_at')
                    ->label('Desde')
                    ->formatStateUsing(fn ($state, CourseClass $record) => ($record->teachers->first()?->pivot?->assigned_at) ? \Carbon\Carbon::parse($record->teachers->first()->pivot->assigned_at)->format('d/m/Y') : null),

                TextColumn::make('schedule')
                    ->label('Horario')
                    ->formatStateUsing(fn ($state) => self::formatSchedule($state)),

                TextColumn::make('students_count')
                    ->label('Estudiantes')
                    ->badge()
                    ->color('gray')
                    ->state(fn (CourseClass $record): int => (int) $record->students_count),
            ])
            ->emptyStateHeading('Sin clases asignadas')
            ->emptyStateDescription('Cuando la academia te asigne a una clase, aparecerá aquí y lo notificaremos a tu correo.');
    }

    public static function formatSchedule(mixed $schedule): ?string
    {
        if (blank($schedule) || ! is_array($schedule)) {
            return null;
        }

        return collect($schedule)
            ->map(fn ($s): string => trim(
                ucfirst((string) ($s['day'] ?? ''))
                .($s['start_time'] ? ' '.$s['start_time'].'-'.($s['end_time'] ?? '') : '')
            ))
            ->filter()
            ->join(' · ');
    }
}