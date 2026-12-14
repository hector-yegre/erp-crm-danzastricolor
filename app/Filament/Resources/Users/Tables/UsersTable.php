<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Suport\Roles;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(fn (User $record): string => UserResource::getUrl('view', ['record' => $record]))
            ->columns([
                Stack::make([
                    Split::make([
                        Stack::make([
                            TextColumn::make('name')
                                ->label('Usuario')
                                ->searchable()
                                ->sortable()
                                ->weight('bold')
                                ->description(fn (User $record): string => $record->email, position: 'below'),

                            TextColumn::make('email')
                                ->label('Correo')
                                ->icon('heroicon-m-envelope')
                                ->color('gray')
                                ->searchable()
                                ->toggleable(isToggledHiddenByDefault: true),
                        ])
                        ->space(1)
                        ->grow(),

                        TextColumn::make('role')
                            ->label('Roles')
                            ->badge()
                            ->color(fn (string $state): string => in_array($state, Roles::staffRoleValues(), true) ? 'success' : 'gray')
                            ->formatStateUsing(fn (User $record): array => collect($record->effectiveRoleNames())
                                ->map(fn (string $role) => Roles::tryFrom($role)?->getLabel() ?? $role)
                                ->all())
                            ->searchable()
                            ->grow(),

                        Stack::make([
                            TextColumn::make('student')
                                ->label('Estudiante')
                                ->icon('heroicon-m-academic-cap')
                                ->state(fn (User $record): ?string => $record->student
                                    ? "{$record->student->first_name} {$record->student->last_name}"
                                    : null)
                                ->placeholder('Sin estudiante')
                                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                                    'student',
                                    fn (Builder $sq) => $sq->where(fn (Builder $wq) => $wq
                                        ->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%")),
                                )),

                            TextColumn::make('representative')
                                ->label('Representante')
                                ->icon('heroicon-m-user')
                                ->state(fn (User $record): ?string => $record->representative
                                    ? "{$record->representative->first_name} {$record->representative->last_name}"
                                    : null)
                                ->placeholder('Rep: sin vínculo')
                                ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                                    'representative',
                                    fn (Builder $rq) => $rq->where(fn (Builder $wq) => $wq
                                        ->where('first_name', 'like', "%{$search}%")
                                        ->orWhere('last_name', 'like', "%{$search}%")),
                                )),
                        ])
                        ->space(1)
                        ->grow(),

                        TextColumn::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Desvinculado')
                            ->grow(false),

                        TextColumn::make('created_at')
                            ->label('Registrado')
                            ->date('d/m/Y')
                            ->color('gray')
                            ->sortable()
                            ->toggleable()
                            ->grow(false),
                    ])
                    ->from('md')
                    ->extraAttributes(['class' => 'items-center w-full pb-3']),
                ])->space(2),
            ])
            ->actionsPosition(RecordActionsPosition::BeforeCells)
            ->filters([
                SelectFilter::make('role')
                    ->label('Rol')
                    ->options(collect(Roles::cases())->mapWithKeys(
                        fn (Roles $role): array => [$role->value => $role->getLabel()]
                    ))
                    ->placeholder('Todos los roles'),
                TernaryFilter::make('is_active')
                    ->label('Estado de Cuenta')
                    ->placeholder('Todas')
                    ->trueLabel('Solo activas')
                    ->falseLabel('Solo desvinculadas'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Ver'),
                EditAction::make()
                    ->label('Editar'),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->is_active ? 'Desvincular' : 'Activar')
                    ->icon(fn (User $record): string => $record->is_active ? 'heroicon-o-user-minus' : 'heroicon-o-user-plus')
                    ->color(fn (User $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => $record->is_active
                        ? 'Desvincular usuario'
                        : 'Activar usuario')
                    ->modalDescription(fn (User $record): string => $record->is_active
                        ? "Se desactivará la cuenta de {$record->name} ({$record->email}). No podrá iniciar sesión hasta que se reactive."
                        : "Se reactivará la cuenta de {$record->name} ({$record->email}). Podrá iniciar sesión nuevamente.")
                    ->disabled(fn (User $record): bool => $record->is(auth()->user()))
                    ->tooltip(fn (User $record): ?string => $record->is(auth()->user())
                        ? 'No puedes desvincular tu propia cuenta.'
                        : null)
                    ->action(function (User $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Cuenta reactivada' : 'Cuenta desvinculada')
                            ->body("{$record->name} ({$record->email}) " . ($record->is_active ? 'ya puede acceder al sistema.' : 'ya no puede acceder al sistema.'))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}