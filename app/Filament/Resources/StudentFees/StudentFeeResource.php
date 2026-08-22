<?php

namespace App\Filament\Resources\StudentFees;

use App\Filament\Resources\StudentFees\Pages\CreateStudentFee;
use App\Filament\Resources\StudentFees\Pages\EditStudentFee;
use App\Filament\Resources\StudentFees\Pages\ListStudentFees;
use App\Filament\Resources\StudentFees\Schemas\StudentFeeForm;
use App\Filament\Resources\StudentFees\Tables\StudentFeesTable;
use App\Models\StudentFee;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StudentFeeResource extends Resource
{
    protected static ?string $model = StudentFee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $recordTitleAttribute = 'period';

    protected static ?string $navigationLabel = 'Cuotas y Mensualidades';

    protected static ?string $pluralModelLabel = 'Cuotas y Mensualidades';
    protected static string | UnitEnum | null $navigationGroup = 'Cuentas por Cobrar (CxC):';


    /**
     * Filtra la consulta automáticamente según el rol del usuario
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        // Si es Root, Admin o Staff ve absolutamente todas las cuotas
        if (in_array($user->role, ['root', 'admin', 'staff'])){
            return $query;
        } 

        // Si es Representante o Estudiante, ve ÚNICAMENTE sus cuotas
        return $query->whereIn('student_id', $user->getAccessibleStudentIds());
    }

    public static function form(Schema $schema): Schema
    {
        return StudentFeeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentFeesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudentFees::route('/'),
            'create' => CreateStudentFee::route('/create'),
            'edit' => EditStudentFee::route('/{record}/edit'),
        ];
    }
}