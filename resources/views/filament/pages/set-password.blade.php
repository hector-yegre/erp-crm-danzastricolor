<x-filament-panels::page.simple>
    <form wire:submit="create" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit" class="w-full">
            Guardar Contraseña e Iniciar Sesión
        </x-filament::button>
    </form>
</x-filament-panels::page.simple>