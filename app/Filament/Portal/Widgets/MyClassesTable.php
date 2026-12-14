<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\EnrollmentStatus;
use App\Models\CourseClassStudent;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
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
            ->heading('Mis clases e historial')
            ->query(fn (): Builder => CourseClassStudent::query()
                ->whereIn('student_id', $ids)
                ->with(['student', 'courseClass', 'academicLevel'])
                ->orderByDesc('is_active')
                ->orderByDesc('enrolled_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('student.first_name')
                    ->label('Estudiante')
                    ->formatStateUsing(fn (CourseClassStudent $record): string => $record->student?->full_name ?? '—')
                    ->visible(fn (): bool => count($ids) > 1),

                TextColumn::make('courseClass.name')
                    ->label('Clase')
                    ->weight(FontWeight::Bold),

                TextColumn::make('courseClass.type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state === 'temporary' ? 'Eventual' : 'Frecuente'),

                TextColumn::make('academicLevel.name')
                    ->label('Nivel')
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (?string $state): string => EnrollmentStatus::tryFrom((string) $state)?->getColor() ?? 'gray')
                    ->formatStateUsing(fn (?string $state): string => EnrollmentStatus::tryFrom((string) $state)?->getLabel() ?? ($state ?? '—')),

                TextColumn::make('enrolled_at')
                    ->label('Ingreso')
                    ->date('d/m/Y'),

                TextColumn::make('finished_at')
                    ->label('Salida')
                    ->formatStateUsing(fn ($state, CourseClassStudent $record): string => $state
                        ? \Carbon\Carbon::parse($state)->format('d/m/Y')
                        : ($record->is_active ? 'En curso' : '—')),
            ])
            ->filters([
                Filter::make('solo_activas')
                    ->label('Clases activas')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', true))
                    ->default(),

                Filter::make('solo_historial')
                    ->label('Historial (transferidas / finalizadas / retiradas)')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', false)),
            ])
            ->recordActions([
                Action::make('downloadRecord')
                    ->label('Récord PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->url(fn (CourseClassStudent $record): string => route('portal.students.academic-record', ['student' => $record->student_id]))
                    ->openUrlInNewTab(),
            ]);
    }
}
