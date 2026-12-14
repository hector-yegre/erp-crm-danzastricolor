<?php

namespace App\Filament\Teachers\Widgets;

use App\Models\CourseClass;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class TeacherClassHistoryWidget extends TableWidget
{
    public function table(Table $table): Table
    {
        $student = auth()->user()->teacher?->student;

        if (! $student) {
            return $table->query(fn (): Builder => CourseClass::query()->whereRaw('1 = 0'));
        }

        $studentId = $student->id;

        return $table
            ->heading('Mis formaciones (clases donde participo como estudiante)')
            ->query(fn (): Builder => CourseClass::query()
                ->whereHas('students', fn (Builder $q) => $q->whereKey($studentId))
                ->with(['students' => fn ($q) => $q->whereKey($studentId)])
                ->orderByDesc('course_classes.updated_at'))
            ->columns([
                TextColumn::make('name')
                    ->label('Clase / Formación')
                    ->weight('bold')
                    ->icon('heroicon-m-book-open')
                    ->color('primary'),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'recurrent' ? 'primary' : 'warning')
                    ->formatStateUsing(fn (string $state): string => $state === 'recurrent' ? 'Frecuente' : 'Eventual'),

                TextColumn::make('status')
                    ->label('Estatus')
                    ->badge()
                    ->formatStateUsing(fn ($state, CourseClass $record): string => str()->ucfirst((string) ($record->students->first()?->pivot?->status ?? '—')))
                    ->color(fn ($state, CourseClass $record): string => match ($record->students->first()?->pivot?->status) {
                        'active' => 'success',
                        'finished', 'completed' => 'info',
                        'transferred' => 'warning',
                        'dropped' => 'danger',
                        default => 'gray',
                    }),

                TextColumn::make('enrolled_at')
                    ->label('Inscrito')
                    ->formatStateUsing(fn ($state, CourseClass $record) => ($record->students->first()?->pivot?->enrolled_at) ? \Carbon\Carbon::parse($record->students->first()->pivot->enrolled_at)->format('d/m/Y') : null),

                TextColumn::make('exonerated')
                    ->label('Beca / Exoneración')
                    ->badge()
                    ->color('success')
                    ->icon('heroicon-m-academic-cap')
                    ->formatStateUsing(fn ($state, CourseClass $record): string => (bool) ($record->students->first()?->pivot?->exonerated ?? false) ? 'Exonerado' : '')
                    ->visible(fn (CourseClass $record = null): bool => $record !== null && (bool) ($record->students->first()?->pivot?->exonerated ?? false)),
            ])
            ->emptyStateHeading('Sin formaciones académicas')
            ->emptyStateDescription('Cuando un responsable te inscriba como estudiante en alguna clase, aparecerá aquí.');
    }
}