<?php

namespace App\Filament\Resources\CourseClasses\RelationManagers;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicLevel;
use App\Models\CourseClass;
use App\Models\CourseClassStudent;
use App\Models\Settings;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\CourseClassPaymentService;
use App\Services\StudentEnrollmentService;
use App\Services\StudentFeesService;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Estudiantes Inscritos';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-users';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->enrollments()->where('is_active', true)->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function isReadOnlyByParent(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        $levelsMap = AcademicLevel::query()->pluck('name', 'id')->all();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['student', 'academicLevel'])
                ->orderByDesc('is_active')
                ->orderByDesc('enrolled_at')
                ->orderByDesc('id'))
            ->heading(function (): string {
                /** @var CourseClass $class */
                $class = $this->getOwnerRecord();
                $active = StudentEnrollmentService::activeEnrollmentCount($class);
                $cap = (int) $class->capacity;

                return $cap > 0
                    ? "Estudiantes ({$active}/{$cap} cupos ocupados)"
                    : "Estudiantes ({$active} activos)";
            })
            ->contentGrid([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('student.first_name')
                            ->label('Estudiante')
                            ->formatStateUsing(fn (CourseClassStudent $record): string => $record->student?->full_name ?? 'Estudiante eliminado')
                            ->weight(FontWeight::Bold)
                            ->size('lg')
                            ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                                'student',
                                fn (Builder $sq) => $sq->where(fn (Builder $wq) => $wq
                                    ->where('first_name', 'like', "%{$search}%")
                                    ->orWhere('last_name', 'like', "%{$search}%")),
                            )),

                        TextColumn::make('status')
                            ->badge()
                            ->color(fn (?string $state): string => EnrollmentStatus::tryFrom((string) $state)?->getColor() ?? 'primary')
                            ->formatStateUsing(fn (?string $state): string => EnrollmentStatus::tryFrom((string) $state)?->getLabel() ?? ($state ?? '—'))
                            ->grow(false),
                    ]),

                    TextColumn::make('academicLevel.name')
                        ->formatStateUsing(fn (?string $state): string => 'Nivel: '.($state ?: 'Sin asignar'))
                        ->placeholder('Nivel: Sin asignar')
                        ->color('gray')
                        ->size('sm'),

                    TextColumn::make('enrolled_at')
                        ->formatStateUsing(fn ($state, CourseClassStudent $record): string => 'Inscrito: '
                            .($state ? \Carbon\Carbon::parse($state)->format('d/m/Y') : 'N/A')
                            .($record->finished_at ? ' · Salida: '.$record->finished_at->format('d/m/Y') : ''))
                        ->color('gray')
                        ->size('xs'),

                    TextColumn::make('exonerated')
                        ->badge()
                        ->color(fn (?bool $state): string => $state ? 'success' : 'gray')
                        ->icon(fn (?bool $state): ?string => $state ? 'heroicon-m-academic-cap' : null)
                        ->formatStateUsing(fn (?bool $state): ?string => $state ? 'Beca / Exonerado' : null)
                        ->placeholder('')
                        ->extraAttributes(['class' => 'w-full']),
                ])->space(2),
            ])
            ->filters([
                Filter::make('solo_vigentes')
                    ->label('Vigentes')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', true))
                    ->default(),

                Filter::make('solo_historial')
                    ->label('Historial (retirados / transferidos / finalizados)')
                    ->query(fn (Builder $query): Builder => $query->where('is_active', false)),
            ])
            ->headerActions([
                Action::make('enrollExistingStudent')
                    ->label('Agregar Estudiante Existente')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->form(fn (): array => [
                        Select::make('student_id')
                            ->label('Estudiante')
                            ->options(fn (): array => Student::query()
                                ->where('status', 'active')
                                ->orderBy('first_name')
                                ->orderBy('last_name')
                                ->get()
                                ->mapWithKeys(fn (Student $s): array => [$s->id => "{$s->full_name}".($s->id_document ? " (CI: {$s->id_document})" : '')])
                                ->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, $set): void {
                                if (! $state) {
                                    return;
                                }

                                $levelId = Student::find($state)?->currentAcademicLevel()->value('academic_levels.id');
                                if ($levelId) {
                                    $set('academic_level', $levelId);
                                }
                            })
                            ->required(),

                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Inscripción')
                            ->default(now())
                            ->required(),

                        Toggle::make('exonerated')
                            ->label('Beca / Exoneración de mensualidades')
                            ->helperText('Si está activo, NO se le cobran mensualidades ni cuotas por esta clase.')
                            ->live()
                            ->default(false),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->placeholder('Ej: beca por desempeño, convenio, familiar del personal...')
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (excepción administrativa)')
                            ->helperText('Autoriza inscribir aunque esta clase haya alcanzado su capacidad máxima.')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (array $data): void {
                        $student = Student::find($data['student_id']);
                        /** @var CourseClass $class */
                        $class = $this->getOwnerRecord();

                        if (! $student) {
                            Notification::make()->danger()->title('Estudiante no encontrado')->send();

                            return;
                        }

                        try {
                            StudentEnrollmentService::enroll(
                                student: $student,
                                class: $class,
                                attrs: [
                                    'academic_level' => $data['academic_level'] ?? null,
                                    'enrolled_at' => $data['enrolled_at'] ?? now()->toDateString(),
                                    'exonerated' => (bool) ($data['exonerated'] ?? false),
                                    'exoneration_reason' => $data['exoneration_reason'] ?? null,
                                ],
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()
                                ->success()
                                ->title('Estudiante inscrito')
                                ->body("{$student->full_name} fue inscrito/a en {$class->name}.")
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo inscribir')
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),

                Action::make('associateTeacherAsStudent')
                    ->label('Agregar Docente como Estudiante')
                    ->icon('heroicon-o-academic-cap')
                    ->color('info')
                    ->modalHeading('Docente como estudiante en esta clase')
                    ->modalDescription('Crea (o reutiliza/restaura) la ficha del docente como estudiante y lo inscribe. Puedes marcar beca/exoneración para no cobrarle.')
                    ->form([
                        Select::make('teacher_id')
                            ->label('Docente')
                            ->options(fn (): array => Teacher::query()
                                ->where('is_active', true)
                                ->orderBy('first_name')
                                ->get()
                                ->mapWithKeys(fn (Teacher $t): array => [$t->id => "{$t->first_name} {$t->last_name}".($t->email ? " ({$t->email})" : '')])
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Inscripción')
                            ->default(now())
                            ->required(),

                        Toggle::make('exonerated')
                            ->label('Beca / Exoneración de mensualidades')
                            ->helperText('Si está activo, NO se le cobran mensualidades ni cuotas por esta clase y el docente será notificado de que quedó exonerado.')
                            ->live()
                            ->default(false),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->placeholder('Ej: beca por desempeño, convenio...')
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        DatePicker::make('birth_date')
                            ->label('Fecha de Nacimiento (solo si crea ficha nueva)')
                            ->helperText('Se usa solo cuando el docente aún no tiene ficha como estudiante y no tiene fecha registrada.')
                            ->nullable(),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (excepción administrativa)')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (array $data): void {
                        /** @var CourseClass $class */
                        $class = $this->getOwnerRecord();
                        $teacher = Teacher::find($data['teacher_id']);

                        if (! $teacher) {
                            Notification::make()->title('Docente no encontrado')->danger()->send();

                            return;
                        }

                        // Restaurar ficha soft-deleted si existía (evita colisión UNIQUE teacher_id).
                        $student = Student::withTrashed()
                            ->where('teacher_id', $teacher->id)
                            ->first();

                        $createdStudent = false;

                        if ($student && $student->trashed()) {
                            $student->restore();
                            $student->update(['status' => 'active']);
                        }

                        if (! $student) {
                            $byDocument = $teacher->id_document
                                ? Student::withTrashed()->where('id_document', $teacher->id_document)->first()
                                : null;

                            if ($byDocument && $byDocument->trashed()) {
                                $byDocument->restore();
                            }

                            $birthDate = $data['birth_date']
                                ?? $teacher->birth_date?->toDateString()
                                ?? $byDocument?->birth_date?->toDateString();

                            // Bug lógico corregido: validar cuando falta birth_date al crear ficha nueva.
                            if (! $byDocument && ! $birthDate) {
                                Notification::make()
                                    ->title('Falta la fecha de nacimiento')
                                    ->body("Selecciona la fecha de nacimiento de {$teacher->full_name} para crear su ficha como estudiante.")
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $student = $byDocument ?? new Student;
                            $student->fill([
                                'user_id' => $teacher->user?->id,
                                'teacher_id' => $teacher->id,
                                'first_name' => $teacher->first_name,
                                'last_name' => $teacher->last_name,
                                'id_document' => $byDocument ? $byDocument->id_document : ($student->id_document ?? $teacher->id_document),
                                'email' => $byDocument ? $byDocument->email : null,
                                'phone' => $teacher->phone,
                                'gender' => $teacher->gender,
                                'birth_date' => $birthDate ?? $byDocument->birth_date,
                                'payment_due_day' => (int) (Settings::instance()->default_fee_due_day ?: 10),
                                'status' => 'active',
                                'is_adult' => true,
                                'registration_date' => now()->toDateString(),
                            ])->save();

                            $createdStudent = true;
                        }

                        try {
                            StudentEnrollmentService::enroll(
                                student: $student,
                                class: $class,
                                attrs: [
                                    'academic_level' => $data['academic_level'] ?? null,
                                    'enrolled_at' => $data['enrolled_at'] ?? now()->toDateString(),
                                    'exonerated' => (bool) ($data['exonerated'] ?? false),
                                    'exoneration_reason' => $data['exoneration_reason'] ?? null,
                                ],
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                                notify: false,
                            );
                        } catch (DomainException $e) {
                            Notification::make()->warning()->title('No se pudo inscribir')->body($e->getMessage())->send();

                            return;
                        }

                        $teacher->notifyUser((bool) ($data['exonerated'] ?? false) ? 'exoneration' : 'charge', [
                            'class_name' => $class->name,
                            'reason' => $data['exoneration_reason'] ?? null,
                        ]);

                        Notification::make()
                            ->title($createdStudent ? 'Docente inscrito como estudiante' : 'Docente agregado a la clase')
                            ->body((bool) ($data['exonerated'] ?? false)
                                ? "{$teacher->full_name} quedó exonerado/a (beca) en {$class->name}."
                                : "{$teacher->full_name} fue inscrito/a en {$class->name}; se le cobrará mensualidad/cuotas.")
                            ->success()
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('transferClass')
                    ->label('Cambiar de Clase')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('warning')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->modalHeading(fn (CourseClassStudent $record): string => 'Cambiar de clase a '.($record->student?->full_name ?? ''))
                    ->modalDescription('Cierra la inscripción en esta clase como "Transferido" y abre una nueva inscripción activa en la clase destino preservando el historial.')
                    ->fillForm(fn (CourseClassStudent $record): array => [
                        'transfer_date' => now()->toDateString(),
                        'academic_level' => $record->academic_level,
                        'exonerated' => (bool) $record->exonerated,
                        'exoneration_reason' => $record->exoneration_reason,
                        'allow_overcapacity' => false,
                    ])
                    ->form(fn (CourseClassStudent $record): array => [
                        Select::make('target_class_id')
                            ->label('Clase Destino')
                            ->options(fn (): array => StudentEnrollmentService::activeClassOptions($record->course_class_id))
                            ->searchable()
                            ->preload()
                            ->required(),

                        DatePicker::make('transfer_date')
                            ->label('Fecha del Cambio')
                            ->default(now())
                            ->required(),

                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        Toggle::make('exonerated')
                            ->label('Mantener Beca / Exoneración')
                            ->live(),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (excepción administrativa)')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        $targetClass = CourseClass::find($data['target_class_id']);

                        if (! $targetClass) {
                            Notification::make()->danger()->title('Clase destino no encontrada')->send();

                            return;
                        }

                        try {
                            StudentEnrollmentService::transfer(
                                origin: $record,
                                targetClass: $targetClass,
                                attrs: [
                                    'transfer_date' => $data['transfer_date'] ?? now()->toDateString(),
                                    'academic_level' => $data['academic_level'] ?? null,
                                    'exonerated' => (bool) ($data['exonerated'] ?? false),
                                    'exoneration_reason' => $data['exoneration_reason'] ?? null,
                                ],
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()
                                ->success()
                                ->title('Transferencia completada')
                                ->body("{$record->student?->full_name} fue transferido/a a {$targetClass->name}.")
                                ->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('No se pudo transferir')->body($e->getMessage())->send();
                        }
                    }),

                Action::make('finishEnrollment')
                    ->label('Finalizar')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->requiresConfirmation()
                    ->form([
                        DatePicker::make('finished_at')
                            ->label('Fecha de Finalización')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        StudentEnrollmentService::close($record, EnrollmentStatus::Finished, $data['finished_at'] ?? null);
                        Notification::make()->success()->title('Inscripción finalizada')->send();
                    }),

                Action::make('dropEnrollment')
                    ->label('Retirar')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (CourseClassStudent $record): bool => (bool) $record->is_active)
                    ->requiresConfirmation()
                    ->form([
                        DatePicker::make('finished_at')
                            ->label('Fecha de Retiro')
                            ->default(now())
                            ->required(),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        StudentEnrollmentService::close($record, EnrollmentStatus::Dropped, $data['finished_at'] ?? null);
                        Notification::make()->warning()->title('Estudiante retirado de la clase')->send();
                    }),

                Action::make('editEnrollment')
                    ->label('Editar')
                    ->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (CourseClassStudent $record): array => [
                        'academic_level' => $record->academic_level,
                        'status' => $record->status,
                        'enrolled_at' => $record->enrolled_at?->toDateString(),
                        'finished_at' => $record->finished_at?->toDateString(),
                        'exonerated' => (bool) $record->exonerated,
                        'exoneration_reason' => $record->exoneration_reason,
                        'allow_overcapacity' => false,
                    ])
                    ->form([
                        Select::make('academic_level')
                            ->label('Nivel Académico')
                            ->options($levelsMap)
                            ->searchable()
                            ->nullable(),

                        Select::make('status')
                            ->label('Estatus')
                            ->options(EnrollmentStatus::class)
                            ->required(),

                        DatePicker::make('enrolled_at')
                            ->label('Fecha de Inscripción')
                            ->required(),

                        DatePicker::make('finished_at')
                            ->label('Fecha de Salida')
                            ->nullable(),

                        Toggle::make('exonerated')
                            ->label('Beca / Exoneración de mensualidades')
                            ->live(),

                        Textarea::make('exoneration_reason')
                            ->label('Motivo de la Beca / Exoneración')
                            ->rows(2)
                            ->visible(fn (Get $get): bool => (bool) $get('exonerated')),

                        Toggle::make('allow_overcapacity')
                            ->label('Permitir sobre-cupo (si reactiva en clase llena)')
                            ->default(false)
                            ->visible(fn (): bool => (bool) auth()->user()?->isAdminOrRoot()),
                    ])
                    ->action(function (CourseClassStudent $record, array $data): void {
                        try {
                            StudentEnrollmentService::update(
                                enrollment: $record,
                                attrs: $data,
                                allowOvercapacity: (bool) ($data['allow_overcapacity'] ?? false),
                            );

                            Notification::make()->success()->title('Inscripción actualizada')->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title('Error al actualizar')->body($e->getMessage())->send();
                        }
                    }),

                Action::make('forceDeleteEnrollment')
                    ->label('Eliminar (root)')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => (bool) auth()->user()?->isRoot())
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar registro histórico permanentemente')
                    ->modalDescription('Solo para corregir errores de carga (rol root).')
                    ->action(function (CourseClassStudent $record): void {
                        $student = $record->student;
                        CourseClassPaymentService::cancelPendingForEnrollment((int) $record->id);
                        $record->delete();
                        if ($student) {
                            StudentFeesService::syncExoneration($student);
                        }

                        Notification::make()->success()->title('Registro eliminado por root')->send();
                    }),
            ]);
    }
}
