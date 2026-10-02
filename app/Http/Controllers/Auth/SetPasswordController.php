<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Schema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;

class SetPassword extends SimplePage implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.auth.set-password';

    public ?int $userId = null;
    public ?array $data = [];

    public function mount(Request $request, int $user): void
    {
        // 1. Validar firma digital del enlace
        if (! $request->hasValidSignature()) {
            abort(403, 'El enlace de configuración de contraseña no es válido o ha expirado.');
        }

        $userModel = User::findOrFail($user);

        // 2. Bloqueo: Si ya aceptó términos / configuró contraseña, no lo dejamos reutilizar la URL
        if ($userModel->terms_accepted_at !== null) {
            Notification::make()
                ->title('Enlace ya utilizado')
                ->body('Ya has establecido tu contraseña anteriormente. Por favor inicia sesión.')
                ->warning()
                ->send();

            // Redirigir al login de Filament
            $this->redirect(config('filament.home_url', '/admin/login'));
            return;
        }

        $this->userId = $user;
        $this->form->fill();
    }

    public function getTitle(): string
    {
        return 'Establecer Contraseña y Aceptar Normativa';
    }

    public function getHeading(): string
    {
        return 'Bienvenido(a) a Danzas Tricolor';
    }

    public function getSubheading(): ?string
    {
        return 'Crea tu contraseña y acepta los términos del manifiesto para ingresar.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('password')
                    ->label('Nueva Contraseña')
                    ->password()
                    ->required()
                    ->minLength(8)
                    ->same('password_confirmation'),

                TextInput::make('password_confirmation')
                    ->label('Confirmar Contraseña')
                    ->password()
                    ->required(),

                Placeholder::make('manifesto_text')
                    ->label('Manifiesto de Normativa Interna')
                    ->content(new HtmlString('
                        <div style="max-height: 150px; overflow-y: auto; padding: 12px; border: 1px solid #e5e7eb; border-radius: 6px; font-size: 12px; color: #4b5563; background-color: #f9fafb;">
                            <p><strong>1. Asistencia y Puntualidad:</strong> Los alumnos deben asistir puntualmente a sus clases con el uniforme correspondiente.</p>
                            <p style="margin-top: 6px;"><strong>2. Respeto y Convivencia:</strong> Se exige mantener un trato respetuoso hacia profesores, compañeros e instalaciones.</p>
                            <p style="margin-top: 6px;"><strong>3. Pagos y Mensualidades:</strong> Las mensualidades deben cancelarse dentro de los primeros 5 días de cada mes.</p>
                            <p style="margin-top: 6px;"><strong>4. Compromiso Académico:</strong> La participación en presentaciones y ensayos generales es obligatoria.</p>
                        </div>
                    ')),

                Checkbox::make('accept_terms')
                    ->label('He leído, entiendo y acepto en su totalidad el Manifiesto de Normativa Interna.')
                    ->accepted()
                    ->validationMessages([
                        'accepted' => 'Debes aceptar la normativa interna para continuar.',
                    ]),
            ])
            ->statePath('data');
    }

    public function create(): void
    {
        $state = $this->form->getState();

        $user = User::findOrFail($this->userId);
        
        $user->update([
            'password' => Hash::make($state['password']),
            'terms_accepted_at' => now(),
        ]);

        Notification::make()
            ->title('Registro completado')
            ->body('Tu contraseña y la aceptación de la normativa han sido guardadas.')
            ->success()
            ->send();

        // OPCIÓN A: Iniciar sesión inmediatamente y enviarlo al panel
        auth()->login($user);
        $this->redirect(config('filament.home_url', '/admin'));

        // OPCIÓN B: (Si prefieres enviarlo al login para que ponga sus datos de nuevo, descomenta esto y comenta las 2 líneas anteriores):
        // $this->redirect(config('filament.home_url', '/admin/login'));
    }
}