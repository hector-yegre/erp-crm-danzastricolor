<?php

namespace App\Filament\Resources\CourseClasses;

use App\Filament\Resources\CourseClasses\Pages\CreateCourseClass;
use App\Filament\Resources\CourseClasses\Pages\EditCourseClass;
use App\Filament\Resources\CourseClasses\Pages\ListCourseClasses;
use App\Filament\Resources\CourseClasses\Pages\ViewCourseClass;
use App\Filament\Resources\CourseClasses\Schemas\CourseClassForm;
use App\Filament\Resources\CourseClasses\Schemas\CourseClassInfolist;
use App\Filament\Resources\CourseClasses\Tables\CourseClassesTable;
use App\Models\CourseClass;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class CourseClassResource extends Resource
{
    protected static ?string $model = CourseClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;
    protected static string | UnitEnum | null $navigationGroup = 'Control de estudio';
    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $navigationLabel = 'Formacion academica';
    protected static ?string $pluralModelLabel = 'Formaciones academicas';
    protected static ?string $modelLabel = 'Formacion academica';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }
    public static function form(Schema $schema): Schema
    {
        return CourseClassForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CourseClassInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CourseClassesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\StudentsRelationManager::class,
            RelationManagers\TeachersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCourseClasses::route('/'),
            'create' => CreateCourseClass::route('/create'),
            'view' => ViewCourseClass::route('/{record}'),
            'edit' => EditCourseClass::route('/{record}/edit'),
        ];
    }
}
