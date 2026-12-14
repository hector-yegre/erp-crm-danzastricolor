<?php

namespace App\Filament\Resources\Representatives\RelationManagers;

use App\Models\Student;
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

class StudentsRelationManager extends RelationManager
{
    protected static string $relationship = 'students';

    protected static ?string $title = 'Estudiantes vinculados';

    protected static ?string $recordTitleAttribute = 'first_name';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-users';

    public static function getBadge(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->students()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(function (): string {
                $rep = $this->getOwnerRecord();

                return "Estudiantes de {$rep->first_name} {$rep->last_name}";
            })
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('first_name')
                            ->label('Estudiante')
                            ->weight(FontWeight::Bold)
                            ->formatStateUsing(fn ($record) => "{$record->first_name} {$record->last_name}")
                            ->searchable(['first_name', 'last_name'])
                            ->grow(),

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

                        TextColumn::make('is_adult')
                            ->badge()
                            ->color('info')
                            ->icon('heroicon-m-user')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Mayor de edad' : 'Menor de edad')
                            ->grow(false),
                    ])->extraAttributes(['class' => 'items-center']),
                ])->space(2),
            ])
            ->recordActions([])
            ->headerActions([
                Action::make('linkStudent')
                    ->label('Vincular Estudiante (sin representante)')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->modalHeading('Vincular estudiante a este representante')
                    ->modalDescription('Solo se listan estudiantes que aún no tienen representante. El representante ya está cargado en el sistema.')
                    ->form([
                        Select::make('student_id')
                            ->label('Estudiante sin representante')
                            ->options(fn (): array => Student::query()
                                ->whereNull('representative_id')
                                ->orderBy('first_name')
                                ->get()
                                ->mapWithKeys(fn (Student $s): array => [
                                    $s->id => "{$s->first_name} {$s->last_name} (CI: ".($s->id_document ?? 'Sin CI').')',
                                ])
                                ->all())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('Se relaciona con un representante ya cargado en el sistema; el estudiante deja de aparecer como "sin representante".'),
                    ])
                    ->action(function (array $data): void {
                        $student = Student::find($data['student_id']);

                        if (! $student) {
                            Notification::make()
                                ->title('Estudiante no encontrado')
                                ->danger()
                                ->send();

                            return;
                        }

                        if ($student->representative_id) {
                            Notification::make()
                                ->title('Ya tiene representante')
                                ->body("{$student->first_name} {$student->last_name} ya está vinculado a un representante.")
                                ->warning()
                                ->send();

                            return;
                        }

                        $student->representative_id = $this->getOwnerRecord()->id;
                        $student->save();

                        $rep = $this->getOwnerRecord();

                        Notification::make()
                            ->title('Estudiante vinculado')
                            ->body("{$student->first_name} {$student->last_name} ahora pertenece a {$rep->first_name} {$rep->last_name}.")
                            ->success()
                            ->send();
                    }),
            ]);
    }
}