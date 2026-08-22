<?php

namespace App\Filament\Resources\Students;

use App\Filament\Resources\Students\Pages\CreateStudent;
use App\Filament\Resources\Students\Pages\EditStudent;
use App\Filament\Resources\Students\Pages\ListStudents;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\Tables\StudentsTable;
use App\Filament\Resources\Students\Pages\RegisterStudent;
use App\Models\Student;
use App\Filament\Resources\Students\RelationManagers;
use BackedEnum;
use UnitEnum;

use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;


class StudentResource extends Resource
{

    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'first_name';
    protected static ?string $navigationLabel = 'Estudiantes';
    protected static ?string $pluralModelLabel = 'Estudiantes';
    protected static ?string $modelLabel = 'Estudiante';
    protected static string | UnitEnum | null $navigationGroup = 'Control de estudio';

    //protected static ?string $navigationIcon = 'heroicon-o-academic-cap';

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
            RelationManagers\AcademicLevelsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
      return [
        'index' => ListStudents::route('/'),
        'create' => CreateStudent::route('/create'),          // Registro estándar e independiente
        'edit' => EditStudent::route('/{record}/edit'),
    ];
    }
}
