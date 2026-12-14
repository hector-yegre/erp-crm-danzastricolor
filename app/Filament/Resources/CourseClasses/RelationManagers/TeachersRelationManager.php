<?php

namespace App\Filament\Resources\CourseClasses\RelationManagers;

use App\Enums\TeacherClassRole;
use App\Models\CourseClass;
use App\Models\Teacher;
use App\Notifications\TeacherNotification;
use BackedEnum;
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
use Illuminate\Database\Eloquent\Model;

class TeachersRelationManager extends RelationManager
{
    protected static string $relationship = 'teachers';

    protected static ?string $title = 'Docentes Asignados';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static string|BackedEnum|null $icon = 'heroicon-o-user-group';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var CourseClass $ownerRecord */
        $count = $ownerRecord->activeTeachers()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return ! (bool) auth()->user()?->isAdminOrRoot();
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

        $canManage = (bool) auth()->user()?->isAdminOrRoot();

        return $table
            ->heading(function (): string {
                /** @var CourseClass $class */
                $class = $this->getOwnerRecord();
                $active = $class->activeTeachers()->count();

                return "Docentes de {$class->name} ({$active}/2 activos)";
            })
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Docente')
                            ->formatStateUsing(fn (Teacher $record): string => $record->full_name)
                            ->weight(FontWeight::Bold)
                            ->icon('heroicon-m-user')
                            ->color('primary')
                            ->grow(),

                        TextColumn::make('pivot.role')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => TeacherClassRole::tryFrom($state ?? '')?->getLabel() ?? ($state ?? '—'))
                            ->color(fn (?string $state): string => match ($state) {
                                'main' => 'primary',
                                'support' => 'info',
                                default => 'gray',
                            })
                            ->grow(false),

                        TextColumn::make('pivot.is_active')
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Vigente' : 'Retirado')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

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
                            ->formatStateUsing(function ($state, $record): string {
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
                        'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-primary-500 hover:shadow-md transition-all',
                    ]),
            ])
            ->contentGrid(['default' => 1, 'md' => 2])
            ->filters([
                Filter::make('solo_vigentes')
                    ->label('Vigentes')
                    ->query(fn (Builder $query): Builder => $query->where('course_class_teachers.is_active', true))
                    ->default(),

                Filter::make('solo_historial')
                    ->label('Historial (retirados)')
                    ->query(fn (Builder $query): Builder => $query->where('course_class_teachers.is_active', false)),
            ])
            ->headerActions([
                Action::make('assignTeacher')
                    ->label('Asignar Docente')
                    ->icon('heroicon-o-plus-circle')
                    ->color('primary')
                    ->visible(fn (): bool => $canManage)
                    ->form([
                        Select::make('teacher_id')
                            ->label('Docente')
                            ->options(fn (): array => Teacher::query()
                                ->where('is_active', true)
                                ->orderBy('first_name')
                                ->orderBy('last_name')
                                ->get()
                                ->mapWithKeys(function (Teacher $t): array {
                                    $count = $t->activeClasses()->count();

                                    return [$t->id => "{$t->full_name} ({$count}/2 clases activas)"];
                                })
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('role')
                            ->label('Rol en la Clase')
                            ->options($roleOptions)
                            ->default('main')
                            ->required(),

                        DatePicker::make('assigned_at')
                            ->label('Fecha de Inicio')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        /** @var CourseClass $class */
                        $class = $this->getOwnerRecord();

                        if ($class->activeTeachers()->count() >= 2) {
                            Notification::make()
                                ->danger()
                                ->title('Clase completa')
                                ->body('Esta clase ya tiene 2 docentes activos. Retira uno antes de asignar otro.')
                                ->send();

                            return;
                        }

                        $teacher = Teacher::find($data['teacher_id']);

                        if (! $teacher) {
                            Notification::make()->danger()->title('Docente no encontrado')->send();

                            return;
                        }

                        if ($teacher->activeClasses()->count() >= 2) {
                            Notification::make()
                                ->danger()
                                ->title('Límite de clases alcanzado')
                                ->body("{$teacher->full_name} ya tiene 2 clases activas.")
                                ->send();

                            return;
                        }

                        $alreadyAssigned = $class->teachers()
                            ->wherePivot('is_active', true)
                            ->wherePivot('teacher_id', $teacher->id)
                            ->exists();

                        if ($alreadyAssigned) {
                            Notification::make()
                                ->danger()
                                ->title('Ya asignado')
                                ->body("{$teacher->full_name} ya está activo en esta clase.")
                                ->send();

                            return;
                        }

                        $class->teachers()->attach($teacher->id, [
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
                            ->success()
                            ->title('Docente asignado')
                            ->body("{$teacher->full_name} fue asignado a {$class->name}.")
                            ->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Editar')
                    ->visible(fn (): bool => $canManage)
                    ->form([
                        Select::make('role')
                            ->label('Rol')
                            ->options($roleOptions)
                            ->required(),
                        DatePicker::make('assigned_at')
                            ->label('Fecha de Inicio')
                            ->required(),
                        DatePicker::make('finished_at')
                            ->label('Fecha de Finalización')
                            ->nullable(),
                    ]),

                Action::make('retireTeacher')
                    ->label('Retirar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn ($record): bool => $canManage && (bool) $record->pivot->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Retirar docente de esta clase')
                    ->modalDescription('El registro se conserva en el historial con fecha de salida de hoy.')
                    ->action(function ($record): void {
                        /** @var CourseClass $class */
                        $class = $this->getOwnerRecord();

                        $record->pivot->update([
                            'is_active' => false,
                            'finished_at' => now()->toDateString(),
                        ]);

                        $record->notifyUser('class_removed', [
                            'class_name' => $class->name,
                            'reason' => 'Tu asignación fue retirada y quedó registrada en tu historial.',
                        ]);

                        Notification::make()
                            ->success()
                            ->title('Docente retirado')
                            ->body("Se finalizó la asignación de {$record->full_name}.")
                            ->send();
                    }),

                Action::make('reactivateTeacher')
                    ->label('Reactivar')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->visible(fn ($record): bool => $canManage && ! (bool) $record->pivot->is_active)
                    ->requiresConfirmation()
                    ->action(function ($record): void {
                        /** @var CourseClass $class */
                        $class = $this->getOwnerRecord();

                        if ($class->activeTeachers()->count() >= 2) {
                            Notification::make()->danger()->title('La clase ya tiene 2 docentes activos')->send();

                            return;
                        }

                        if ($record->activeClasses()->count() >= 2) {
                            Notification::make()->danger()->title("{$record->full_name} ya tiene 2 clases activas")->send();

                            return;
                        }

                        $record->pivot->update([
                            'is_active' => true,
                            'finished_at' => null,
                        ]);

                        $record->notifyUser('class_assigned', [
                            'class_name' => $class->name,
                            'role' => TeacherNotification::roleLabel($record->pivot->role),
                            'assigned_at' => \Carbon\Carbon::parse($record->pivot->assigned_at)->format('d/m/Y'),
                        ]);

                        Notification::make()->success()->title('Asignación reactivada')->send();
                    }),
            ]);
    }
}
