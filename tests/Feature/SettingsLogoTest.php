<?php

use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('Settings devuelve logo por defecto cuando no hay logo personalizado o el archivo no existe', function () {
    Storage::fake('public');

    $settings = Settings::instance();
    expect($settings->school_logo)->toBeNull()
        ->and(Settings::logoUrl())->toBe('/'.Settings::DEFAULT_LOGO_PUBLIC_PATH);

    // Si apunta a un archivo inexistente, vuelve de forma segura al logo por defecto
    $settings->update(['school_logo' => 'school-logo/inexistente.png']);
    expect(Settings::logoUrl())->toBe('/'.Settings::DEFAULT_LOGO_PUBLIC_PATH);
});

test('Settings resuelve URL y ruta fisica cuando existe un logo personalizado y los paneles lo renderizan', function () {
    Storage::fake('public');

    // PNG válido de 1x1 píxel
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO7+8N8AAAAASUVORK5CYII=');
    Storage::disk('public')->put('school-logo/academia.png', $png);

    Settings::instance()->update([
        'school_name' => 'Academia Danza Viva',
        'school_logo' => 'school-logo/academia.png',
    ]);

    expect(Settings::logoUrl())->toBe('/storage/school-logo/academia.png')
        ->and(Settings::logoFilePath())->toBe(Storage::disk('public')->path('school-logo/academia.png'))
        ->and(Settings::schoolName())->toBe('Academia Danza Viva');

    // Verificar que los logins de los 3 paneles renderizan el logo personalizado
    $this->get('/admin/login')->assertOk()->assertSee('/storage/school-logo/academia.png');
    $this->get('/portal/login')->assertOk()->assertSee('/storage/school-logo/academia.png');
    $this->get('/tbprofesor/login')->assertOk()->assertSee('/storage/school-logo/academia.png');

    // Verificar acceso a Configuración para admin
    $admin = User::create([
        'name' => 'Admin Logo',
        'email' => 'admin_logo@test.com',
        'password' => 'secret123',
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->actingAs($admin)->get('/admin/settings')->assertOk();
});
