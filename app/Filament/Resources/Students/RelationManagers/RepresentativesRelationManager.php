<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Filament\Resources\Representatives\Schemas\RepresentativeForm;
use App\Models\Representative;
use App\Models\Student;
use App\Services\StudentRepresentativeService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RepresentativesRelationManager extends RelationManager
{
    protected static string $relationship = 'representatives';

    protected static ?string $title = 'Representantes';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static string|BackedEnum|null $icon = 'heroicon-o-users';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Student $ownerRecord */
        return ! (bool) $ownerRecord->is_adult;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        /** @var Student $ownerRecord */
        $count = $ownerRecord->representatives()->count();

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
                /** @var Student $student */
                $student = $this->getOwnerRecord();

                return "Representantes de {$student->full_name}";
            })
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Representante')
                            ->formatStateUsing(fn (Representative $record): string => $record->full_name)
                            ->weight(FontWeight::Bold)
                            ->icon('heroicon-m-user')
                            ->color('primary')
                            ->grow(),

                        TextColumn::make('pivot.relationship')
                            ->badge()
                            ->color('gray')
                            ->placeholder('Sin parentesco')
                            ->grow(false),

                        TextColumn::make('pivot.is_primary')
                            ->badge()
                            ->color(fn (?bool $state): string => $state ? 'primary' : 'gray')
                            ->formatStateUsing(fn (?bool $state): string => $state ? 'Principal' : 'Adicional')
                            ->grow(false),

                        TextColumn::make('pivot.portal_authorized')
                            ->badge()
                            ->color(fn (?bool $state): string => $state ? 'success' : 'warning')
                            ->formatStateUsing(fn (?bool $state): string => $state ? 'Portal Autorizado' : 'Solo Contacto')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center pb-2 border-b border-gray-100 dark:border-gray-800']),

                    Split::make([
                        TextColumn::make('id_document')
                            ->prefix('CI: ')
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('phone')
                            ->icon('heroicon-m-phone')
                            ->formatStateUsing(fn ($state, Representative $record): string => $record->secondary_phone
                                ? "{$state} / {$record->secondary_phone}"
                                : (string) $state)
                            ->color('gray')
                            ->size('sm'),

                        TextColumn::make('email')
                            ->icon('heroicon-m-envelope')
                            ->placeholder('Sin correo')
                            ->color('gray')
                            ->size('sm'),
                    ])->extraAttributes(['class' => 'pt-2 text-xs text-gray-500']),
                ])
                    ->space(2)
                    ->extraAttributes([
                        'class' => 'p-4 my-1 bg-white dark:bg-gray-900 rounded-xl shadow-sm border-l-4 border-primary-500 hover:shadow-md transition-all',
                    ]),
            ])
            ->contentGrid(['default' => 1])
            ->headerActions([
                Action::make('addRepresentative')
                    ->label('Agregar Representante')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->modalHeading('Vincular o registrar representante')
                    ->modalDescription('Selecciona un representante ya registrado o completa los datos para crear uno nuevo. Puedes decidir si tiene acceso al portal (/portal).')
                    ->form(fn (): array => RepresentativeForm::getFormRepresentantive(isWizard: true))
                    ->action(function (array $data): void {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();
                        $isFirst = $student->representatives()->count() === 0;
                        $isPrimary = $isFirst || (bool) ($data['is_primary'] ?? false);
                        $portalAuthorized = (bool) ($data['portal_authorized'] ?? false);

                        try {
                            $linked = StudentRepresentativeService::resolveAndLink(
                                student: $student,
                                data: $data,
                                isPrimary: $isPrimary,
                                portalAuthorized: $portalAuthorized,
                            );

                            if ($portalAuthorized && $linked['user']) {
                                // Si es autorización nueva, enviar notificación
                                StudentRepresentativeService::setPortalAuthorization(
                                    student: $student,
                                    representative: $linked['representative'],
                                    authorized: true,
                                );
                            }

                            Notification::make()
                                ->success()
                                ->title('Representante vinculado')
                                ->body("{$linked['representative']->full_name} quedó asociado a {$student->full_name}.")
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo vincular')
                                ->body(collect($e->errors())->flatten()->first() ?? 'Verifica los datos.')
                                ->send();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('authorizePortal')
                    ->label('Autorizar Portal')
                    ->icon('heroicon-o-lock-open')
                    ->color('success')
                    ->visible(fn (Representative $record): bool => ! (bool) $record->pivot->portal_authorized)
                    ->requiresConfirmation()
                    ->modalHeading('Autorizar acceso al portal familiar')
                    ->modalDescription('Se habilitará el acceso a /portal para este representante (creando su cuenta si aún no tiene) y recibirá notificaciones de pagos, cuotas y clases.')
                    ->action(function (Representative $record): void {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();

                        try {
                            $res = StudentRepresentativeService::setPortalAuthorization($student, $record, true);

                            Notification::make()
                                ->title('Acceso al portal autorizado')
                                ->body($res['mail_failed']
                                    ? "{$record->full_name} ya tiene acceso al portal, pero el correo falló (revisa SMTP)."
                                    : "{$record->full_name} ya puede ver y gestionar a {$student->full_name} en /portal.")
                                ->color($res['mail_failed'] ? 'warning' : 'success')
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Falta correo electrónico')
                                ->body(collect($e->errors())->flatten()->first() ?? 'Agrega un correo al representante.')
                                ->send();
                        }
                    }),

                Action::make('revokePortal')
                    ->label('Revocar Portal')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->visible(fn (Representative $record): bool => (bool) $record->pivot->portal_authorized)
                    ->requiresConfirmation()
                    ->modalHeading('Revocar acceso al portal')
                    ->modalDescription('Este representante seguirá vinculado como contacto familiar, pero dejará de ver a este estudiante en /portal.')
                    ->action(function (Representative $record): void {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();

                        StudentRepresentativeService::setPortalAuthorization($student, $record, false);

                        Notification::make()
                            ->warning()
                            ->title('Acceso al portal revocado')
                            ->body("{$record->full_name} quedó como contacto sin acceso al portal para este estudiante.")
                            ->send();
                    }),

                Action::make('makePrimary')
                    ->label('Hacer Principal')
                    ->icon('heroicon-o-star')
                    ->color('info')
                    ->visible(fn (Representative $record): bool => ! (bool) $record->pivot->is_primary)
                    ->requiresConfirmation()
                    ->action(function (Representative $record): void {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();
                        StudentRepresentativeService::setPrimary($student, $record);

                        Notification::make()
                            ->success()
                            ->title('Representante principal actualizado')
                            ->body("{$record->full_name} es ahora el representante principal.")
                            ->send();
                    }),

                Action::make('editRelationship')
                    ->label('Parentesco')
                    ->icon('heroicon-o-pencil-square')
                    ->fillForm(fn (Representative $record): array => [
                        'relationship' => $record->pivot->relationship,
                    ])
                    ->form([
                        Select::make('relationship')
                            ->label('Parentesco')
                            ->options(StudentRepresentativeService::relationshipOptions())
                            ->searchable()
                            ->nullable(),
                    ])
                    ->action(function (Representative $record, array $data): void {
                        DB::table('representative_student')
                            ->where('id', $record->pivot->id)
                            ->update([
                                'relationship' => $data['relationship'] ?? null,
                                'updated_at' => now(),
                            ]);

                        Notification::make()->success()->title('Parentesco actualizado')->send();
                    }),

                Action::make('unlinkRepresentative')
                    ->label('Quitar')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Se desvinculará este representante del estudiante (el representante no se borra del sistema).')
                    ->action(function (Representative $record): void {
                        /** @var Student $student */
                        $student = $this->getOwnerRecord();

                        $wasPrimary = (bool) $record->pivot->is_primary;
                        $student->representatives()->detach($record->id);

                        if ($wasPrimary) {
                            $next = $student->representatives()->first();
                            if ($next) {
                                StudentRepresentativeService::setPrimary($student, $next);
                            } else {
                                $student->update(['representative_id' => null]);
                            }
                        }

                        Notification::make()->success()->title('Representante desvinculado')->send();
                    }),
            ]);
    }
}
