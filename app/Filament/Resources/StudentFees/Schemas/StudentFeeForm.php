<?php

namespace App\Filament\Resources\StudentFees\Schemas;

use App\Enums\FeeStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class StudentFeeForm
{
    public static function configure(Schema $schema): Schema
    {
        $isStaff = fn (): bool => ! (bool) auth()->user()?->isStaff();

        return $schema
            ->components([
                Select::make('student_id')
                    ->label('Estudiante')
                    ->relationship('student', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name}")
                    ->required()
                    ->searchable()
                    ->disabled($isStaff),

                Select::make('academic_level_id')
                    ->label('Nivel Académico')
                    ->relationship('academicLevel', 'name')
                    ->nullable()
                    ->disabled($isStaff),

                TextInput::make('period')
                    ->label('Período (Año-Mes)')
                    ->placeholder('2026-08')
                    ->required()
                    ->disabled($isStaff),

                TextInput::make('amount')
                    ->label('Monto ($)')
                    ->numeric()
                    ->prefix('$')
                    ->required()
                    ->disabled($isStaff),

                DatePicker::make('due_date')
                    ->label('Fecha Límite de Pago')
                    ->required()
                    ->disabled($isStaff),

                Select::make('status')
                    ->label('Estado de Pago')
                    ->options(FeeStatus::class)
                    ->required()
                    ->default(FeeStatus::Pending)
                    ->disabled($isStaff),

                Toggle::make('exonerated')
                    ->label('Exonerada (beca, sin cargo)')
                    ->helperText('Muestra la cuota como exonerada pero mantiene el historial; se puede revertir.')
                    ->live()
                    ->disabled($isStaff),

                Textarea::make('exoneration_reason')
                    ->label('Motivo de la Exoneración')
                    ->rows(2)
                    ->placeholder('Ej: beca por desempeño, convenio...')
                    ->visible(fn (Get $get): bool => (bool) $get('exonerated'))
                    ->disabled($isStaff),

                TextInput::make('grace_days')
                    ->label('Días de Gracia (al crearse)')
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Precargado al generar la cuota desde Configuración.')
                    ->disabled($isStaff),

                TextInput::make('late_fee_percent')
                    ->label('Recargo por Mora % (al crearse)')
                    ->numeric()
                    ->step(0.01)
                    ->minValue(0)
                    ->helperText('Precargado al generar la cuota desde Configuración.')
                    ->disabled($isStaff),
            ]);
    }
}