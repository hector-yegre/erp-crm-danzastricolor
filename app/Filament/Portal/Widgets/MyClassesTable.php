<?php

namespace App\Filament\Portal\Widgets;

use App\Models\CourseClass;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class MyClassesTable extends TableWidget
{
    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        $ids = auth()->user()->getAccessibleStudentIds();

        return $table
            ->heading('Mis clases')
            ->query(fn (): Builder => CourseClass::query()
                // Usamos whereHas para filtrar de forma limpia las clases del usuario
                ->whereHas('students', function (Builder $query) use ($ids) {
                    $query->whereIn('student_id', $ids)
                          ->where('course_class_students.status', 'active');
                })
                // Añadimos dinámicamente la fecha mínima de inscripción de los estudiantes accesibles
                ->withMin(['students as ccs_enrolled_at' => function (Builder $query) use ($ids) {
                    $query->whereIn('student_id', $ids)
                          ->where('course_class_students.status', 'active');
                }], 'course_class_students.enrolled_at'))
            ->columns([
                TextColumn::make('name')
                    ->label('Clase')
                    ->weight(FontWeight::Bold),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'recurrent' ? 'Recurrente' : 'Temporal'),

               /*  TextColumn::make('schedule')
                    ->label('Horario')
                    ->formatStateUsing(function ($state): string {
                        $slots = json_decode((string) $state, true);

                        if (! is_array($slots) || $slots === []) {
                            return 'Por definir';
                        }

                        return collect($slots)
                            ->map(fn ($v, $k) => is_int($k) ? (string) $v : ucfirst((string) $k).': '.(string) $v)
                            ->implode(' · ');
                    }), */

                TextColumn::make('location')
                    ->label('Lugar')
                    ->placeholder('—'),

                TextColumn::make('ccs_enrolled_at')
                    ->label('Inscrito desde')
                    ->date('d/m/Y'),
            ]);
    }
}