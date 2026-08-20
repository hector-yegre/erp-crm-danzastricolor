<?php

namespace App\Filament\Resources\CourseClasses\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema; // <--- Importante: usar el Schema de Filament
use App\Suport\DayOfWeek;
class CourseClassForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->schema([
            Wizard::make([
                // PASO 1
                Step::make('Información general')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre de la clase / curso')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Select::make('type')
                            ->label('Tipo de clase')
                            ->options([
                                'recurrent' => 'Recurrente',
                                'temporary' => 'Temporal / Eventual',
                            ])
                            ->default('recurrent')
                            ->required()
                            ->reactive(),
                        
                        TextInput::make('capacity')
                            ->label('Capacidad (Estudiantes)')
                            ->numeric()
                            ->minValue(1)
                            ->required(),

                        Toggle::make('is_active')
                            ->label('Activa / Disponible')
                            ->default(true)
                            ->required(),

                        TextInput::make('location')
                            ->label('Ubicación / Salón')
                            ->maxLength(255),
                    ])->columns(2),

                // PASO 2
                Step::make('Vigencia y fechas')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Fecha de inicio')
                            ->helperText('Útil para clases temporales o rango de vigencia.'),

                        DatePicker::make('end_date')
                            ->label('Fecha de fin')
                            ->after('start_date'),
                    ])->columns(2)->visible(fn ($get) => $get('type') === 'temporary'),

                // PASO 3
                Step::make('Horarios y Programación')
                    ->schema([
                        Repeater::make('schedule')
                            ->label('Bloques horarios')
                            ->schema([
                                Grid::make(3)
                                    ->schema([
                                        Select::make('day')
                                            ->label('Día')
                                            ->options(
                                                collect(
                                                    DayOfWeek::cases())->mapWithKeys(fn ($day) => [
                                                        $day->value => $day->getLabel()
                                                        ])->toArray())
                                            ->required()
                                            ->native(false)
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems(),

                                        TimePicker::make('start_time')
                                            ->label('Hora Inicio')
                                            ->format('H:i')
                                            ->seconds(false)
                                            ->required(),

                                        TimePicker::make('end_time')
                                            ->label('Hora Fin')
                                            ->format('H:i')
                                            ->seconds(false)
                                            ->required()
                                            ->after('start_time'),
                                    ]),
                            ])
                            ->defaultItems(1)
                            ->columnSpanFull()
                            ->collapsible()
                            ->cloneable()
                            ->addActionLabel('Agregar otro día/horario'),

                        Textarea::make('description')
                            ->label('Notas adicionales')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ])->columnSpanFull()
            ->skippable(false)
        ]);
    }
}
