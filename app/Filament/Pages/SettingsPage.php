<?php

namespace App\Filament\Pages;

use App\Models\Settings;
use App\Suport\Roles;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

class SettingsPage extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Configuración';

    protected static ?string $title = 'Configuración';

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'Sistema';

    protected string $view = 'filament.pages.settings';

    public static function getSlug(?Panel $panel = null): string
    {
        return 'settings';
    }

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Settings::instance()->toArray());
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return collect($user->effectiveRoleNames())
            ->intersect([
                Roles::ROOT->value,
                Roles::ADMIN->value,
            ])
            ->isNotEmpty();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Datos de la Academia')
                    ->description('Información pública de contacto e identidad visual de la escuela')
                    ->icon('heroicon-o-building-office-2')
                    ->schema([
                        FileUpload::make('school_logo')
                            ->label('Logo de la Academia')
                            ->image()
                            ->imageEditor()
                            ->disk('public')
                            ->directory('school-logo')
                            ->visibility('public')
                            ->maxSize(2048)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText('Se mostrará automáticamente en los paneles (/admin, /tbprofesor, /portal), correos y reportes PDF. Si lo dejas vacío se usa el logo por defecto (máx. 2 MB).')
                            ->nullable()
                            ->columnSpanFull(),
                        TextInput::make('school_name')
                            ->label('Nombre de la Academia')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('school_phone')
                            ->label('Teléfono de Contacto')
                            ->tel()
                            ->maxLength(50),
                        TextInput::make('school_email')
                            ->label('Correo de Contacto')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('school_address')
                            ->label('Dirección')
                            ->maxLength(255),
                    ])
                    ->columns(['sm' => 1, 'md' => 2])
                    ->columnSpanFull(),

                Section::make('Pagos y Tasa de Cambio')
                    ->description('Monedas recibidas y tasa BCV que se precarga en los cobros')
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        CheckboxList::make('currencies')
                            ->label('Monedas Aceptadas en Pagos')
                            ->options([
                                'VES' => 'Bolívares (VES)',
                                'USD' => 'Dólares (USD)',
                                'EUR' => 'Euros (EUR)',
                            ])
                            ->columns(['sm' => 1, 'md' => 3])
                            ->required(),
                        TextInput::make('default_exchange_rate')
                            ->label('Tasa BCV por Defecto')
                            ->numeric()
                            ->minValue(0.0001)
                            ->step(0.0001)
                            ->helperText('Se precarga en los formularios de cobro y pago del portal.')
                            ->required(),
                    ])
                    ->columns(['sm' => 1, 'md' => 2])
                    ->columnSpanFull(),

                Section::make('Parámetros de Mensualidades y Recordatorios')
                    ->description('Políticas de vencimiento, recargo y recordatorios automáticos de las cuotas mensuales')
                    ->icon('heroicon-o-calendar-days')
                    ->schema([
                        TextInput::make('default_fee_due_day')
                            ->label('Día de Vencimiento por Defecto (1-28)')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(28)
                            ->helperText('Día de cobro del calendario de mensualidades cuando el estudiante no define uno propio.')
                            ->required(),
                        TextInput::make('default_monthly_fee')
                            ->label('Mensualidad por Defecto (USD)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->prefix('$')
                            ->helperText('Base de las cuotas mensuales cuando el estudiante no tiene un acuerdo propio.')
                            ->required(),
                        TextInput::make('grace_days')
                            ->label('Días de Gracia')
                            ->numeric()
                            ->minValue(0)
                            ->helperText('Días posteriores al vencimiento sin aplicar recargo.')
                            ->required(),
                        TextInput::make('late_fee_percent')
                            ->label('Recargo por Mora (%)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->helperText('Porcentaje de recargo sobre la cuota vencida.')
                            ->required(),
                        TextInput::make('reminder_days_before')
                            ->label('Días previos de recordatorio')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(28)
                            ->default(3)
                            ->helperText('Cuántos días antes del vencimiento enviar recordatorio automático (0 = desactivado).')
                            ->required(),
                        TextInput::make('overdue_reminder_interval_days')
                            ->label('Recordatorio recurrente de mora (días)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(60)
                            ->default(7)
                            ->helperText('Cada cuántos días reenviar aviso mientras una cuota siga vencida (0 = solo el primer aviso).')
                            ->required(),
                    ])
                    ->columns(['sm' => 1, 'md' => 3])
                    ->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $oldLogo = Settings::instance()->school_logo;

        DB::transaction(function () use ($data): void {
            $settings = Settings::instance();
            $settings->fill($data);
            $settings->save();
        });

        $newLogo = $data['school_logo'] ?? null;
        if (filled($oldLogo) && $oldLogo !== $newLogo && Storage::disk('public')->exists($oldLogo)) {
            Storage::disk('public')->delete($oldLogo);
        }

        Notification::make()
            ->title('Configuración guardada')
            ->body('Los cambios quedaron registrados y ya están en vigencia.')
            ->success()
            ->send();
    }
}