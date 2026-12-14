<?php

namespace App\Filament\Resources\Teachers\RelationManagers;

use App\Enums\TeacherClassRole;
use App\Models\CourseClass;
use App\Notifications\TeacherNotification;
use Filament\Actions\Action;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ClassesRelationManager extends RelationManager
{
    protected static string $relationship = 'classes';
    protected static ?string $title = 'Clases del Docente';
    protected static ?string $recordTitleAttribute = 'name';
    protected static string|\BackedEnum|null $icon = 'heroicon-o-book-open';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->activeClasses()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        $roleOptions = collect(TeacherClassRole::cases())
            ->mapWithKeys(fn (TeacherClassRole $role): array => [$role->value => $role->getLabel()])
            ->all();

        return $schema->components([
            Select::make('role')
                ->label('Rol')
                ->options($roleOptions)
                ->default('main')
                ->required(),
            DatePicker::make('assigned_at')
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
        $roleOptions = collect(TeacherClassRole::cases())
            ->mapWithKeys(fn (TeacherClassRole $role): array => [$role->value => $role->getLabel()])
            ->all();

        return $table
            ->heading(function (): string {
                $teacher = $this->getOwnerRecord();
                return "Clases Asignadas de {$teacher->first_name} {$teacher->last_name}";
            })
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('name')
                            ->label('Clase / Materia')
                            ->weight(FontWeight::Bold)
                            ->icon('heroicon-m-book-open')
                            ->color('primary')
                            ->grow(),

                        TextColumn::make('pivot.is_active')
                            ->badge()
                            ->label('Estado')
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Vigente' : 'Retirado')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

                    Split::make([
                        TextColumn::make('type')
                            ->badge()
                            ->label('Tipo')
                            ->color(fn (string $state): string => match ($state) {
                                'recurrent' => 'primary',
                                'temporary' => 'warning',
                                default => 'gray',
                            })
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'recurrent' => 'Frecuente',
                                'temporary' => 'Eventual',
                                default => $state,
                            })
                            ->grow(false),

                        TextColumn::make('pivot.role')
                            ->badge()
                            ->label('Rol')
                            ->formatStateUsing(fn (?string $state): string => TeacherClassRole::tryFrom($state ?? '')?->getLabel() ?? ($state ?? '—'))
                            ->color(fn (?string $state): string => match ($state) {
                                'main' => 'primary',
                                'support' => 'info',
                                default => 'gray',
                            })
                            ->grow(false),
                    ])->extraAttributes(['class' => 'pt-2 gap-3']),

                    Split::make([
                        TextColumn::make('pivot.assigned_at')
                            ->icon('heroicon-m-calendar')
                            ->prefix('Desde: ')
                            ->date('d/m/Y')
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('pivot.finished_at')
                            ->icon('heroicon-m-clock')
                            ->prefix('Hasta: ')
                            ->formatStateUsing(function ($state, $record) {
                                if (! empty($state)) {
                                    return \Carbon\Carbon::parse($state)->format('d/m/Y');
                                }
                                return ($record->pivot->is_active ?? false) ? 'En curso' : 'Retirado';
                            })
                            ->color('gray')
                            ->size('sm'),
                    ])->extraAttributes(['class' => 'pt-2 text-xs text-gray-500']),
                ])
                ->space(2)
                ->extraAttributes([
                    'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-info-500 hover:shadow-md transition-all',
                ]),
            ])
            ->contentGrid([
                'default' => 1,
            ])
            ->filters([
                Filter::make('solo_vigentes')
                    ->label('Vigentes')
                    ->query(fn (Builder $query): Builder => $query->where('course_class_teachers.is_active', true))
                    ->default(),
                Filter::make('solo_historial')
                    ->label('Historial (retirados)')
                    ->query(fn (Builder $query): Builder => $query->where('course_class_teachers.is_active', false)),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Editar Asignación')
                    ->form([
                        Select::make('role')
                            ->label('Rol')
                            ->options($roleOptions)
                            ->required(),
                        DatePicker::make('assigned_at')
                            ->label('Fecha de Inicio')
                            ->default(now())
                            ->required(),
                        DatePicker::make('finished_at')
                            ->label('Fecha de Finalización')
                            ->nullable(),
                        Select::make('is_active')
                            ->label('Estado')
                            ->options([
                                1 => 'Vigente',
                                0 => 'Retirado',
                            ])
                            ->required(),
                    ]),
                Action::make('retire')
                    ->label('Retirar de la Clase')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn ($record): bool => $record->pivot->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Retirar docente de esta clase')
                    ->modalDescription('El registro se conserva en el historial con la fecha de finalización de hoy.')
                    ->action(function ($record): void {
                        $record->pivot->update([
                            'is_active' => false,
                            'finished_at' => now()->toDateString(),
                        ]);

                        $this->getOwnerRecord()->notifyUser('class_removed', [
                            'class_name' => $record->name,
                            'reason' => 'Tu asignación fue retirada y quedó registrada en tu historial.',
                        ]);

                        Notification::make()
                            ->title('Docente retirado')
                            ->body("Se finalizó la asignación de {$record->name}.")
                            ->success()
                            ->send();
                    }),
                Action::make('reactivate')
                    ->label('Reactivar en la Clase')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->visible(fn ($record): bool => ! $record->pivot->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Reactivar asignación')
                    ->modalDescription('Se restaurará la asignación de este docente en la clase.')
                    ->action(function ($record): void {
                        $class = $record;
                        $teacher = $this->getOwnerRecord();

                        if ($teacher->activeClasses()->count() >= 2) {
                            Notification::make()
                                ->title('No es posible reactivar')
                                ->body('El docente ya tiene 2 clases activas.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $targetActiveCount = $class->activeTeachers()->count();
                        if ($targetActiveCount >= 2) {
                            Notification::make()
                                ->title('No es posible reactivar')
                                ->body('La clase ya tiene 2 docentes activos.')
                                ->danger()
                                ->send();
                            return;
                        }
                        $record->pivot->update([
                            'is_active' => true,
                            'finished_at' => null,
                        ]);

                        $this->getOwnerRecord()->notifyUser('class_assigned', [
                            'class_name' => $class->name,
                            'role' => TeacherNotification::roleLabel($record->pivot->role),
                            'assigned_at' => \Carbon\Carbon::parse($record->pivot->assigned_at)->format('d/m/Y'),
                        ]);

                        Notification::make()
                            ->title('Asignación reactivada')
                            ->body("Se restauró la asignación en {$class->name}.")
                            ->success()
                            ->send();
                    }),
                Action::make('changeClass')
                    ->label('Cambiar de Clase')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Cambiar a otra clase')
                    ->modalDescription('Se finalizará la asignación actual y se creará una nueva en la clase destino.')
                    ->form(fn (Action $action): array => [
                        Select::make('target_class_id')
                            ->label('Clase Destino')
                            ->options(fn () => CourseClass::query()
                                ->where('is_active', true)
                                ->where('id', '!=', $action->getRecord()?->id)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('target_role')
                            ->label('Rol en la Nueva Clase')
                            ->options($roleOptions)
                            ->default('main')
                            ->required(),
                    ])
                    ->action(function (array $data, $record): void {
                        $teacher = $this->getOwnerRecord();
                        $targetClass = CourseClass::find($data['target_class_id']);

                        if (! $targetClass) {
                            return;
                        }

                        $targetActiveCount = $targetClass->activeTeachers()->count();
                        if ($targetActiveCount >= 2) {
                            Notification::make()
                                ->title('No es posible realizar el cambio')
                                ->body('La clase destino ya tiene 2 docentes activos.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $alreadyAssigned = $teacher->classes()
                            ->wherePivot('is_active', true)
                            ->wherePivot('course_class_id', $data['target_class_id'])
                            ->exists();

                        if ($alreadyAssigned) {
                            Notification::make()
                                ->title('Ya está asignado')
                                ->body('El docente ya tiene una asignación vigente en esa clase.')
                                ->danger()
                                ->send();
                            return;
                        }

                        // Finalizar asignación actual y crear la nueva de forma atómica
                        DB::transaction(function () use ($record, $teacher, $data): void {
                            $record->pivot->update([
                                'is_active' => false,
                                'finished_at' => now()->toDateString(),
                            ]);

                            $teacher->classes()->attach($data['target_class_id'], [
                                'role' => $data['target_role'],
                                'is_active' => true,
                                'assigned_at' => now()->toDateString(),
                                'finished_at' => null,
                            ]);
                        });

                        $teacher->notifyUser('class_removed', [
                            'class_name' => $record->name,
                            'reason' => 'Tu asignación cambió de clase.',
                        ]);

                        $teacher->notifyUser('class_assigned', [
                            'class_name' => $targetClass->name,
                            'role' => TeacherNotification::roleLabel($data['target_role']),
                            'assigned_at' => \Carbon\Carbon::today()->format('d/m/Y'),
                        ]);

                        Notification::make()
                            ->title('Cambio realizado')
                            ->body("Se finalizó la asignación en {$record->name} y se asignó a {$targetClass->name}.")
                            ->success()
                            ->send();
                    }),
            ])
            ->headerActions([
                Action::make('assignClass')
                    ->label('Asignar a Clase')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->form([
                        Select::make('course_class_id')
                            ->label('Clase / Materia')
                            ->options(fn () => CourseClass::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make('role')
                            ->label('Rol')
                            ->options($roleOptions)
                            ->default('main')
                            ->required(),
                        DatePicker::make('assigned_at')
                            ->label('Fecha de Inicio')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $teacher = $this->getOwnerRecord();
                        $teacherActiveCount = $teacher->activeClasses()->count();

                        if ($teacherActiveCount >= 2) {
                            Notification::make()
                                ->title('No es posible asignar')
                                ->body('El docente ya tiene 2 clases activas. Finaliza o cambia una antes de asignar otra.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $class = CourseClass::find($data['course_class_id']);

                        if (! $class) {
                            Notification::make()
                                ->title('Clase no encontrada')
                                ->danger()
                                ->send();
                            return;
                        }

                        $classActiveCount = $class->activeTeachers()->count();
                        if ($classActiveCount >= 2) {
                            Notification::make()
                                ->title('Clase completa')
                                ->body('Esta clase ya tiene 2 docentes activos.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $alreadyAssigned = $teacher->classes()
                            ->wherePivot('is_active', true)
                            ->wherePivot('course_class_id', $data['course_class_id'])
                            ->exists();

                        if ($alreadyAssigned) {
                            Notification::make()
                                ->title('Ya asignado')
                                ->body('El docente ya tiene una asignación vigente en esta clase.')
                                ->danger()
                                ->send();
                            return;
                        }

                        $teacher->classes()->attach($data['course_class_id'], [
                            'role' => $data['role'],
                            'is_active' => true,
                            'assigned_at' => $data['assigned_at'],
                            'finished_at' => null,
                        ]);

                        $teacher->notifyUser('class_assigned', [
                            'class_name' => $class->name,
                            'role' => TeacherNotification::roleLabel($data['role']),
                            'assigned_at' => \Carbon\Carbon::parse($data['assigned_at'])->format('d/m/Y'),
                        ]);

                        Notification::make()
                            ->title('Asignación creada')
                            ->body("{$teacher->first_name} {$teacher->last_name} fue asignado a {$class->name}.")
                            ->success()
                            ->send();
                    }),
            ]);
    }
}