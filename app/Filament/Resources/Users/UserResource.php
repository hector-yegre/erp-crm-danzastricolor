<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use UnitEnum;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $navigationLabel = 'Usuarios';
    protected static ?string $pluralModelLabel = 'Usuarios';
    protected static ?string $modelLabel = 'Usuario';
    protected static ?int $navigationSort = 1;
    protected static UnitEnum|string|null $navigationGroup = 'Usuarios y Accesos';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdminOrRoot();
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canAccess();
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canAccess() && (int) $record->getKey() !== (int) auth()->id();
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    // VISTA DE SOLO LECTURA (INFOLIST OPTIMIZADA)
    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cuenta')
                    ->icon('heroicon-o-user')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nombre Completo'),
                        TextEntry::make('email')
                            ->label('Correo Electrónico'),
                        TextEntry::make('role')
                            ->label('Rol Principal')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => $state
                                ? (\App\Suport\Roles::tryFrom($state)?->getLabel() ?? $state)
                                : 'Sin rol'),
                        TextEntry::make('roles')
                            ->label('Roles Asignados (Spatie)')
                            ->badge()
                            ->state(fn (User $record): array => $record->roles->pluck('name')->all())
                            ->placeholder('Ninguno'),
                        TextEntry::make('is_active')
                            ->label('Estado')
                            ->badge()
                            ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Desvinculado'),
                        TextEntry::make('created_at')
                            ->label('Fecha de Creación')
                            ->dateTime('d/m/Y h:i A'),
                    ])
                    ->columns(['default' => 1, 'sm' => 2, 'md' => 3]),

                Section::make('Vínculo con la Academia')
                    ->icon('heroicon-o-link')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('student')
                            ->label('Estudiante Vinculado')
                            ->state(fn (User $record): ?string => $record->student
                                ? "{$record->student->first_name} {$record->student->last_name}"
                                : null)
                            ->placeholder('Sin estudiante asociado'),
                        TextEntry::make('representative')
                            ->label('Representante Vinculado')
                            ->state(fn (User $record): ?string => $record->representative
                                ? "{$record->representative->first_name} {$record->representative->last_name}"
                                : null)
                            ->placeholder('Sin representante asociado'),
                        IconEntry::make('manifest_accepted_at')
                            ->label('Aceptó Manifestación')
                            ->boolean()
                            ->state(fn (User $record): bool => $record->manifest_accepted_at !== null),
                    ])
                    ->columns(['default' => 1, 'sm' => 3]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}