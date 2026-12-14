<?php

namespace App\Filament\Resources\CourseClasses\Schemas;

use App\Suport\DayOfWeek;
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
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class CourseClassForm
{
    public static function configure(Schema $schema): Schema
    {
        $operation = $schema->getOperation();

        // Botones de acción HTML compatibles para el envío del Wizard
        $submitButtons = ($operation === 'create') 
            ? new HtmlString('
                <div class="flex items-center gap-x-3">
                    <button type="submit" wire:click="create" class="fi-btn fi-btn-color-primary fi-btn-size-md inline-flex items-center justify-center font-semibold rounded-lg shadow-sm px-3 py-2 text-sm bg-primary-600 text-white hover:bg-primary-500">
                        Crear
                    </button>
                    
                    <button type="button" wire:click="createAnother" class="fi-btn fi-btn-color-gray fi-btn-size-md inline-flex items-center justify-center font-semibold rounded-lg shadow-sm px-3 py-2 text-sm bg-white text-gray-950 ring-1 ring-gray-950/10 hover:bg-gray-50">
                        Crear y crear otro
                    </button>
                </div>
            ') 
            : null;

        return $schema->schema([
            Wizard::make([
                // PASO 1
                Step::make('Información general')
                    ->icon('heroicon-o-information-circle')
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

                        Toggle::make('has_extra_cost')
                            ->label('Costo adicional por la clase')
                            ->helperText('Solo para temporales/eventuales: al inscribir un estudiante no exonerado se generará automáticamente un pago por este costo, visible en el portal.')
                            ->live()
                            ->default(false)
                            ->afterStateUpdated(function ($state, $set): void {
                                if (! $state) {
                                    $set('extra_cost_amount', null);
                                    $set('extra_cost_label', null);
                                }
                            })
                            ->visible(fn ($get): bool => $get('type') === 'temporary'),

                        TextInput::make('extra_cost_amount')
                            ->label('Monto del costo adicional (USD)')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(999999.99)
                            ->required(fn ($get): bool => (bool) $get('has_extra_cost'))
                            ->helperText('Monto base en USD; el representante lo pagará en la moneda que elija desde el portal.')
                            ->dehydrateStateUsing(fn ($state, $get) => (bool) $get('has_extra_cost') ? $state : null)
                            ->visible(fn ($get): bool => (bool) $get('has_extra_cost')),

                        TextInput::make('extra_cost_label')
                            ->label('Concepto del costo')
                            ->maxLength(255)
                            ->placeholder('Ej: Taller de vestuario, montaje escénico...')
                            ->dehydrateStateUsing(fn ($state, $get) => (bool) $get('has_extra_cost') ? $state : null)
                            ->visible(fn ($get): bool => (bool) $get('has_extra_cost')),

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
                    ])
                    ->columns([
                        'default' => 1,
                        'sm' => 2,
                    ]),

                // PASO 2
                Step::make('Vigencia y fechas')
                    ->icon('heroicon-o-calendar')
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Fecha de inicio')
                            ->helperText('Útil para clases temporales o rango de vigencia.'),

                        DatePicker::make('end_date')
                            ->label('Fecha de fin')
                            ->after('start_date'),
                    ])
                    ->columns([
                        'default' => 1,
                        'sm' => 2,
                    ])
                    ->visible(fn ($get) => $get('type') === 'temporary'),

                // PASO 3
                Step::make('Horarios y Programación')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Repeater::make('schedule')
                            ->label('Bloques horarios')
                            ->schema([
                                Grid::make([
                                    'default' => 1, // 1 columna en móvil / PWA
                                    'md' => 3,      // 3 columnas en escritorio
                                ])
                                ->schema([
                                    Select::make('day')
                                        ->label('Día')
                                        ->options(
                                            collect(DayOfWeek::cases())->mapWithKeys(fn ($day) => [
                                                $day->value => $day->getLabel(),
                                            ])->toArray()
                                        )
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
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ])
            ->columnSpanFull()
            ->skippable(false)
            ->submitAction($submitButtons),
        ]);
    }
}