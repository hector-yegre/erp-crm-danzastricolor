<?php

namespace App\Filament\Resources\AcademicLevels;

use App\Filament\Resources\AcademicLevels\Pages\CreateAcademicLevel;
use App\Filament\Resources\AcademicLevels\Pages\EditAcademicLevel;
use App\Filament\Resources\AcademicLevels\Pages\ListAcademicLevels;
use App\Filament\Resources\AcademicLevels\Pages\ViewAcademicLevel;
use App\Filament\Resources\AcademicLevels\Schemas\AcademicLevelForm;
use App\Filament\Resources\AcademicLevels\Schemas\AcademicLevelInfolist;
use App\Filament\Resources\AcademicLevels\Tables\AcademicLevelsTable;
use App\Models\AcademicLevel;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;
class AcademicLevelResource extends Resource
{
    protected static ?string $model = AcademicLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $navigationLabel = 'Nivel Academico';
    protected static ?string $pluralModelLabel = 'Niveles Academicos';
    protected static ?string $modelLabel = 'Nivel Academico';
    protected static string | UnitEnum | null $navigationGroup = 'Control de estudio';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }


    public static function form(Schema $schema): Schema
    {
        return AcademicLevelForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return AcademicLevelInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AcademicLevelsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAcademicLevels::route('/'),
            'create' => CreateAcademicLevel::route('/create'),
            'view' => ViewAcademicLevel::route('/{record}'),
            'edit' => EditAcademicLevel::route('/{record}/edit'),
        ];
    }
}
