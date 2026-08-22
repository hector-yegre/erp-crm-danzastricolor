<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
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

    protected string $view = 'filament.pages.set-password';

    public ?int $userId = null;
    public ?array $data = [];

    public function mount(Request $request, int $user): void
    {
        // Validación relativa (coherente con el middleware signed:relative):
        // solo path + query, independiente del host/puerto/esquema de acceso
        if (!$request->hasValidSignature(false)) {
            abort(403, 'El enlace de configuración de contraseña no es válido o ha expirado.');
        }

        $userModel = User::findOrFail($user);

        // Bloqueo: Si ya aceptó los términos / configuró su contraseña, no dejamos reutilizar la URL
        if ($userModel->manifest_accepted_at !== null) {
            Notification::make()
                ->title('Enlace ya utilizado')
                ->body('Ya has establecido tu contraseña anteriormente. Por favor inicia sesión.')
                ->warning()
                ->send();

            // Cada perfil inicia en SU panel: staff en /admin, familias en /portal
            $this->redirect($userModel->isStaff() ? '/admin/login' : '/portal/login');
            return;
        }

        $this->userId = $user;
        $this->form->fill();
    }

    public function getTitle(): string
    {
        return 'Establecer Contraseña';
    }

    public function getHeading(): string
    {
        return 'Crea tu Contraseña';
    }

    public function getSubheading(): ?string
    {
        return 'Ingresa una nueva contraseña para acceder a la plataforma.';
    }

    // Cambiamos Form por Schema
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

            // 1. Mostrar el manifiesto en un cuadro con scroll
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

            // 2. Casilla obligatoria (si no se marca, no deja enviar)
            Checkbox::make('accept_terms')
                ->label('He leído, entiendo y acepto en su totalidad el Manifiesto de Normativa Interna.')
                ->accepted() // Indica que es OBLIGATORIO marcarlo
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
            'manifest_accepted_at' => now(),
        ]);

        $user->manifestoAcceptances()->create([
            'accepted_at' => now(),
            'ip_address' => request()->ip(),
        ]);

        Notification::make()
            ->title('Contraseña creada exitosamente')
            ->success()
            ->send();

        auth()->login($user);

        // Cada perfil aterriza en SU panel: staff en /admin, familias en /portal.
        // Evita el 403 de RestrictPanelAccess para student/representative.
        $this->redirect($user->isStaff() ? config('filament.home_url', '/admin') : '/portal');
    }
}