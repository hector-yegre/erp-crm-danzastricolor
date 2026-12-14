<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Enums\LevelHistoryStatus;
use App\Models\AcademicLevel;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class AcademicLevelsRelationManager extends RelationManager
{
    protected static string $relationship = 'academicLevels';

    protected static ?string $title = 'Historial Académico';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-academic-cap';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->academicLevels()->count();

        return $count > 0 ? (string) $count : null;
    }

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
            ->heading(function (): string {
                $student = $this->getOwnerRecord();

                return "Historial Académico de {$student->full_name}";
            })
            ->headerActions([
                AttachAction::make()
                    ->label('Asignar Nivel Académico')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn ($query) => $query->where('is_active', true)->orderBy('hierarchy'))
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
                    ])
                    ->mutateFormDataUsing(function (array $data): array {
                        $student = $this->getOwnerRecord();
                        $status = $data['status'] instanceof \BackedEnum
                            ? $data['status']->value
                            : ($data['status'] ?? 'active');

                        // Si el nuevo nivel entra como 'active', cierra SOLO las filas pivote
                        // actualmente activas (por ID exacto, sin tocar historial previo repetido).
                        if ($status === 'active') {
                            DB::transaction(function () use ($student, $data): void {
                                DB::table('academic_student')
                                    ->where('student_id', $student->id)
                                    ->where('status', 'active')
                                    ->update([
                                        'status' => 'promoted',
                                        'finished_at' => $data['started_at'] ?? now()->toDateString(),
                                        'updated_at' => now(),
                                    ]);
                            });
                        }

                        $data['user_id'] = auth()->id();

                        return $data;
                    }),
            ])
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('name')
                            ->label('Nivel Académico')
                            ->weight(FontWeight::Bold)
                            ->icon('heroicon-m-academic-cap')
                            ->color('primary')
                            ->grow(),

                        TextColumn::make('pivot.status')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => LevelHistoryStatus::tryFrom((string) $state)?->getLabel() ?? ($state ?? '—'))
                            ->color(fn (?string $state): string => LevelHistoryStatus::tryFrom((string) $state)?->getColor() ?? 'primary')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

                    Split::make([
                        TextColumn::make('pivot.started_at')
                            ->icon('heroicon-m-calendar')
                            ->prefix('Inicio: ')
                            ->date('d/m/Y')
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('pivot.finished_at')
                            ->icon('heroicon-m-clock')
                            ->prefix('Fin: ')
                            ->formatStateUsing(function ($state, $record): string {
                                if (! empty($state)) {
                                    return Carbon::parse($state)->format('d/m/Y');
                                }

                                $status = $record->pivot->status ?? null;
                                if ($status === 'active' || $status === LevelHistoryStatus::Active->value) {
                                    return 'En curso';
                                }

                                return 'Finalizado';
                            })
                            ->color('gray')
                            ->size('sm'),
                    ])->extraAttributes(['class' => 'pt-2 text-xs text-gray-500']),
                ])
                    ->space(2)
                    ->extraAttributes([
                        'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-primary-500 hover:shadow-md transition-all',
                    ]),
            ])
            ->contentGrid([
                'default' => 1,
                'sm' => 1,
                'md' => 1,
            ])
            ->recordActions([
                Action::make('closeLevel')
                    ->label('Cerrar Nivel')
                    ->icon('heroicon-o-check-circle')
                    ->color('info')
                    ->visible(fn ($record): bool => ($record->pivot->status ?? null) === LevelHistoryStatus::Active->value)
                    ->form([
                        Select::make('status')
                            ->label('Motivo de cierre')
                            ->options([
                                LevelHistoryStatus::Completed->value => LevelHistoryStatus::Completed->getLabel(),
                                LevelHistoryStatus::Dropped->value => LevelHistoryStatus::Dropped->getLabel(),
                            ])
                            ->default(LevelHistoryStatus::Completed->value)
                            ->required(),

                        DatePicker::make('finished_at')
                            ->label('Fecha de Finalización')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function ($record, array $data): void {
                        DB::table('academic_student')
                            ->where('id', $record->pivot->id)
                            ->update([
                                'status' => $data['status'],
                                'finished_at' => $data['finished_at'],
                                'updated_at' => now(),
                            ]);

                        Notification::make()
                            ->success()
                            ->title('Nivel cerrado')
                            ->body('El registro quedó preservado en el récord académico.')
                            ->send();
                    }),

                EditAction::make(),

                // Borrado físico reservado exclusivamente a root por error de carga.
                DetachAction::make()
                    ->label('Eliminar (root)')
                    ->visible(fn (): bool => (bool) auth()->user()?->isRoot()),
            ]);
    }
}
