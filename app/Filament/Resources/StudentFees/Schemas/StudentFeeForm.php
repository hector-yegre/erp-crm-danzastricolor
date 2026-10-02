<?php

namespace App\Filament\Resources\StudentFees\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StudentFeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('student_id')
                    ->label('Estudiante')
                    ->relationship('student', 'first_name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->first_name} {$record->last_name}")
                    ->required()
                    ->searchable()
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),

                Select::make('academic_level_id')
                    ->label('Nivel Académico')
                    ->relationship('academicLevel', 'name')
                    ->nullable()
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),

                TextInput::make('period')
                    ->label('Período (Año-Mes)')
                    ->placeholder('2026-08')
                    ->required()
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),

                TextInput::make('amount')
                    ->label('Monto ($)')
                    ->numeric()
                    ->prefix('$')
                    ->required()
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),

                DatePicker::make('due_date')
                    ->label('Fecha Límite de Pago')
                    ->required()
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),

                Select::make('status')
                    ->label('Estado de Pago')
                    ->options([
                        'pending' => 'Pendiente',
                        'partially_paid' => 'Abonado',
                        'paid' => 'Pagado / Aprobado',
                        'overdue' => 'Vencido',
                    ])
                    ->required()
                    ->default('pending')
                    ->disabled(fn () => ! auth()->user()->hasRole(['root', 'admin', 'staff'])),
            ]);
    }
}