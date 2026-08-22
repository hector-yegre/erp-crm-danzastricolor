<?php

namespace App\Filament\Portal\Widgets;

use App\Models\CourseClass;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MyClassesTable extends TableWidget
{
    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        $ids = auth()->user()->getAccessibleStudentIds();

        return $table
            ->heading('Mis clases')
            ->query(fn (): Builder => CourseClass::query()
                ->select('course_classes.*')
                ->addSelect(DB::raw('MIN(ccs.enrolled_at) as ccs_enrolled_at'))
                ->join('course_class_students as ccs', 'ccs.course_class_id', '=', 'course_classes.id')
                ->whereIn('ccs.student_id', $ids)
                ->where('ccs.status', 'active')
                ->groupBy('course_classes.id'))
            ->columns([
                TextColumn::make('name')
                    ->label('Clase')
                    ->weight(FontWeight::Bold),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'recurrent' ? 'Recurrente' : 'Temporal'),

                TextColumn::make('schedule')
                    ->label('Horario')
                    ->formatStateUsing(function ($state): string {
                        $slots = json_decode((string) $state, true);

                        if (! is_array($slots) || $slots === []) {
                            return 'Por definir';
                        }

                        return collect($slots)
                            ->map(fn ($v, $k) => is_int($k) ? (string) $v : ucfirst((string) $k).': '.(string) $v)
                            ->implode(' · ');
                    }),

                TextColumn::make('location')
                    ->label('Lugar')
                    ->placeholder('—'),

                TextColumn::make('ccs_enrolled_at')
                    ->label('Inscrito desde')
                    ->date('d/m/Y'),
            ]);
    }
}
