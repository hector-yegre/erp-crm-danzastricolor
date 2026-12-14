<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use App\Suport\Roles;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components(static::getFormUser());
    }

    public static function getFormUser(): array
    {
        return [
            Section::make('Datos de la Cuenta')
                ->description('Información base del usuario y rol asignado')
                ->icon('heroicon-o-user')
                ->schema([
                    TextInput::make('name')
                        ->label('Nombre Completo')
                        ->required()
                        ->minLength(3)
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('Correo Electrónico')
                        ->email()
                        ->unique(table: User::class, column: 'email', ignoreRecord: true)
                        ->required()
                        ->maxLength(255),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),

            Section::make('Credenciales')
                ->icon('heroicon-o-lock-closed')
                ->schema([
                    TextInput::make('password')
                        ->label('Contraseña')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn ($state): bool => filled($state))
                        ->helperText(fn (string $operation): string => $operation === 'edit'
                            ? 'Déjalo en blanco para conservar la contraseña actual.'
                            : 'Mínimo 8 caracteres.')
                        ->minLength(8)
                        ->maxLength(255)
                        ->columnSpanFull(),
                ])
                ->columns(1)
                ->columnSpanFull(),

            Section::make('Rol y Estado')
                ->description('Definición de accesos y disponibilidad de la cuenta')
                ->icon('heroicon-o-shield-check')
                ->schema([
                    Select::make('role')
                        ->label('Rol')
                        ->options(collect(Roles::cases())->mapWithKeys(
                            fn (Roles $role): array => [$role->value => $role->getLabel()]
                        ))
                        ->searchable()
                        ->preload()
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Cuenta Activa')
                        ->helperText('Desmarca para desvincular (desactivar) la cuenta: no podrá iniciar sesión.')
                        ->default(true)
                        ->disabled(fn (?User $record): bool => $record?->is(auth()->user()))
                        ->dehydrated(),
                ])
                ->columns(['sm' => 1, 'md' => 2])
                ->columnSpanFull(),
        ];
    }
}