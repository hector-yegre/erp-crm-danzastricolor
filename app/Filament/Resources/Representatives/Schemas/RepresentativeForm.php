<?php

namespace App\Filament\Resources\Representatives\Schemas;

use App\Models\Representative;
use App\Services\StudentRepresentativeService;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class RepresentativeForm
{
    public static function getFormRepresentantive(bool $isWizard = false): array
    {
        $fields = [];

        if ($isWizard) {
            $fields[] = Select::make('existing_representative_id')
                ->label('¿Es un representante ya registrado?')
                ->placeholder('Selecciona para autocompletar o deja vacío para registrar uno nuevo')
                ->options(fn (): array => Representative::query()
                    ->orderBy('first_name')
                    ->orderBy('last_name')
                    ->get()
                    ->mapWithKeys(fn (Representative $rep): array => [
                        $rep->id => "{$rep->full_name} (C.I: {$rep->id_document})",
                    ])
                    ->all())
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    if (! $state) {
                        return;
                    }

                    $rep = Representative::find($state);

                    if ($rep) {
                        $set('first_name', $rep->first_name);
                        $set('last_name', $rep->last_name);
                        $set('id_document', $rep->id_document);
                        $set('phone', $rep->phone);
                        $set('secondary_phone', $rep->secondary_phone);
                        $set('email', $rep->email);
                        $set('address', $rep->address);
                        $set('emergency_contact_name', $rep->emergency_contact_name);
                        $set('emergency_contact_phone', $rep->emergency_contact_phone);
                        $set('occupation', $rep->occupation);
                    }
                })
                ->columnSpanFull();

            $fields[] = Select::make('relationship')
                ->label('Parentesco')
                ->options(StudentRepresentativeService::relationshipOptions())
                ->searchable()
                ->placeholder('Madre, Padre, Tutor Legal...')
                ->nullable();
        }

        $idDocumentField = TextInput::make('id_document')
            ->label('Cédula / Pasaporte')
            ->placeholder('V-12345678')
            ->required()
            ->minLength(5)
            ->maxLength(20);

        if ($isWizard) {
            // En el wizard no hay $record de Representative: ignora el ID si se seleccionó
            // un representante existente para evitar choque con la regla unique.
            $idDocumentField->rule(function (Get $get) {
                $existingId = $get('existing_representative_id');

                return $existingId
                    ? Rule::unique('representatives', 'id_document')->ignore($existingId)
                    : Rule::unique('representatives', 'id_document');
            });
        } else {
            $idDocumentField->unique(ignoreRecord: true);
        }

        $fields = array_merge($fields, [
            TextInput::make('first_name')
                ->label('Nombres')
                ->required()
                ->minLength(2)
                ->maxLength(50),

            TextInput::make('last_name')
                ->label('Apellidos')
                ->required()
                ->minLength(2)
                ->maxLength(50),

            $idDocumentField,

            TextInput::make('phone')
                ->label('Teléfono Principal')
                ->tel()
                ->required()
                ->minLength(6)
                ->maxLength(30),

            TextInput::make('secondary_phone')
                ->label('Teléfono / Contacto Adicional')
                ->tel()
                ->placeholder('Número alternativo o WhatsApp secundario')
                ->nullable()
                ->maxLength(30),

            TextInput::make('email')
                ->label('Correo Electrónico')
                ->email()
                ->required(fn (Get $get): bool => $isWizard && (bool) $get('portal_authorized'))
                ->helperText($isWizard ? 'Obligatorio si este representante tiene acceso autorizado al portal (/portal).' : null)
                ->nullable()
                ->maxLength(100),

            TextInput::make('occupation')
                ->label('Ocupación (Opcional)')
                ->placeholder('Profesión u oficio')
                ->nullable()
                ->maxLength(120),

            Textarea::make('address')
                ->label('Dirección de Habitación')
                ->nullable()
                ->rows(2)
                ->maxLength(255)
                ->columnSpanFull(),

            TextInput::make('emergency_contact_name')
                ->label('Contacto de Emergencia — Nombre (Opcional)')
                ->placeholder('Familiar o persona autorizada a retirar')
                ->nullable()
                ->maxLength(100),

            TextInput::make('emergency_contact_phone')
                ->label('Contacto de Emergencia — Teléfono (Opcional)')
                ->tel()
                ->placeholder('Teléfono del contacto de emergencia')
                ->nullable()
                ->maxLength(30),
        ]);

        if ($isWizard) {
            $fields[] = Toggle::make('is_primary')
                ->label('Representante Principal')
                ->helperText('Figurará como responsable titular del estudiante (debe haber uno principal).')
                ->default(false);

            $fields[] = Toggle::make('portal_authorized')
                ->label('Autorizar acceso al portal (/portal)')
                ->helperText('Si está activo, se crea/vincula su cuenta en /portal y recibirá notificaciones, recibos y recordatorios.')
                ->live()
                ->default(false);
        }

        return $fields;
    }

    /**
     * Repeater del paso 2 del Wizard de Inscripción: permite registrar o asociar
     * 1 o más representantes con autorización individual de portal.
     */
    public static function getWizardRepeaterSchema(): array
    {
        return [
            Repeater::make('items')
                ->label('Representantes del Estudiante')
                ->helperText('Por defecto el primer representante queda como Principal con acceso al portal. Puedes agregar más representantes (ej. padre y madre) y autorizar el portal a uno o a ambos.')
                ->schema(self::getFormRepresentantive(isWizard: true))
                ->columns(['default' => 1, 'md' => 2])
                ->defaultItems(1)
                ->minItems(1)
                ->reorderable(false)
                ->collapsible()
                ->itemLabel(fn (array $state): string => trim(($state['first_name'] ?? '').' '.($state['last_name'] ?? '')) !== ''
                    ? trim(($state['first_name'] ?? '').' '.($state['last_name'] ?? ''))
                        .(filled($state['relationship'] ?? null) ? " ({$state['relationship']})" : '')
                        .((bool) ($state['portal_authorized'] ?? false) ? ' · Con portal' : ' · Solo contacto')
                    : 'Representante')
                ->addActionLabel('Agregar otro representante')
                ->columnSpanFull(),
        ];
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Información del Representante')
                    ->description('Gestiona la información personal, contacto adicional y contacto de emergencia')
                    ->schema(self::getFormRepresentantive())
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }
}
