<?php

namespace App\Filament\Resources\Representatives\RelationManagers;

use App\Models\Representative;
use App\Models\Student;
use App\Services\StudentRepresentativeService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'students';

    protected static ?string $title = 'Estudiantes vinculados';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static string|BackedEnum|null $icon = 'heroicon-o-users';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Representative $ownerRecord */
        $count = $ownerRecord->students()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(function (): string {
                /** @var Representative $rep */
                $rep = $this->getOwnerRecord();

                return "Estudiantes de {$rep->full_name}";
            })
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Estudiante')
                            ->weight(FontWeight::Bold)
                            ->formatStateUsing(fn (Student $record): string => $record->full_name)
                            ->searchable(['first_name', 'last_name'])
                            ->grow(),

                        TextColumn::make('pivot.relationship')
                            ->badge()
                            ->color('gray')
                            ->placeholder('Sin parentesco')
                            ->grow(false),

                        TextColumn::make('pivot.portal_authorized')
                            ->badge()
                            ->color(fn (?bool $state): string => $state ? 'success' : 'warning')
                            ->formatStateUsing(fn (?bool $state): string => $state ? 'Portal Autorizado' : 'Solo Contacto')
                            ->grow(false),

                        TextColumn::make('status')
                            ->badge()
                            ->color(fn (?string $state): string => $state === 'active' ? 'success' : 'gray')
                            ->formatStateUsing(fn (?string $state): string => $state === 'active' ? 'Activo' : 'Inactivo')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center']),

                    Split::make([
                        TextColumn::make('id_document')
                            ->label('Cédula / Pasaporte')
                            ->icon('heroicon-m-identification')
                            ->placeholder('Sin CI')
                            ->searchable()
                            ->grow(),

                        TextColumn::make('pivot.is_primary')
                            ->badge()
                            ->color(fn (?bool $state): string => $state ? 'primary' : 'gray')
                            ->formatStateUsing(fn (?bool $state): string => $state ? 'Representante Principal' : 'Representante Adicional')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center']),
                ])->space(2),
            ])
            ->recordActions([
                Action::make('togglePortalAuth')
                    ->label(fn (Student $record): string => (bool) $record->pivot->portal_authorized ? 'Revocar Portal' : 'Autorizar Portal')
                    ->icon(fn (Student $record): string => (bool) $record->pivot->portal_authorized ? 'heroicon-o-lock-closed' : 'heroicon-o-lock-open')
                    ->color(fn (Student $record): string => (bool) $record->pivot->portal_authorized ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->action(function (Student $record): void {
                        /** @var Representative $rep */
                        $rep = $this->getOwnerRecord();
                        $newStatus = ! (bool) $record->pivot->portal_authorized;

                        try {
                            StudentRepresentativeService::setPortalAuthorization($record, $rep, $newStatus);

                            Notification::make()
                                ->title($newStatus ? 'Portal autorizado' : 'Portal revocado')
                                ->color($newStatus ? 'success' : 'warning')
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo autorizar')
                                ->body(collect($e->errors())->flatten()->first() ?? 'Verifica el correo del representante.')
                                ->send();
                        }
                    }),
            ])
            ->headerActions([
                Action::make('linkStudent')
                    ->label('Vincular Estudiante')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->modalHeading('Vincular estudiante a este representante')
                    ->modalDescription('Puedes vincular estudiantes sin representante o añadir este representante como segundo responsable de un menor.')
                    ->form([
                        Select::make('student_id')
                            ->label('Estudiante')
                            ->options(function (): array {
                                /** @var Representative $rep */
                                $rep = $this->getOwnerRecord();
                                $alreadyIds = $rep->students()->pluck('students.id')->all();

                                return Student::query()
                                    ->where('is_adult', false)
                                    ->whereNotIn('id', $alreadyIds)
                                    ->orderBy('first_name')
                                    ->get()
                                    ->mapWithKeys(fn (Student $s): array => [
                                        $s->id => "{$s->full_name} (CI: ".($s->id_document ?? 'Sin CI').')',
                                    ])
                                    ->all();
                            })
                            ->searchable()
                            ->preload()
                            ->required(),

                        Select::make('relationship')
                            ->label('Parentesco')
                            ->options(StudentRepresentativeService::relationshipOptions())
                            ->searchable()
                            ->nullable(),

                        Toggle::make('is_primary')
                            ->label('Marcar como representante principal')
                            ->default(false),

                        Toggle::make('portal_authorized')
                            ->label('Autorizar acceso al portal (/portal)')
                            ->default(true),
                    ])
                    ->action(function (array $data): void {
                        /** @var Representative $rep */
                        $rep = $this->getOwnerRecord();
                        $student = Student::find($data['student_id']);

                        if (! $student) {
                            Notification::make()->title('Estudiante no encontrado')->danger()->send();

                            return;
                        }

                        $isPrimary = (bool) ($data['is_primary'] ?? false) || $student->representatives()->count() === 0;
                        $portalAuthorized = (bool) ($data['portal_authorized'] ?? false);

                        try {
                            StudentRepresentativeService::resolveAndLink(
                                student: $student,
                                data: [
                                    'existing_representative_id' => $rep->id,
                                    'relationship' => $data['relationship'] ?? null,
                                ],
                                isPrimary: $isPrimary,
                                portalAuthorized: $portalAuthorized,
                            );

                            Notification::make()
                                ->title('Estudiante vinculado')
                                ->body("{$student->full_name} quedó vinculado a {$rep->full_name}.")
                                ->success()
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo vincular')
                                ->body(collect($e->errors())->flatten()->first() ?? 'Verifica los datos.')
                                ->send();
                        }
                    }),
            ]);
    }
}
