<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activar Cuenta - Danzas Tricolor</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-white rounded-xl shadow-lg p-6 space-y-6">
        <div class="text-center">
            <h1 class="text-2xl font-bold text-gray-800">Danzas Tricolor</h1>
            <p class="text-sm text-gray-500 mt-1">Bienvenido(a), {{ $user->name }}</p>
            <p class="text-xs text-gray-400">Establece tu contraseña y acepta los términos para ingresar.</p>
        </div>

        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-600 rounded-lg p-3 text-sm">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ request()->fullUrl() }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700">Nueva Contraseña</label>
                <input type="password" name="password" required 
                    class="mt-1 block w-full rounded-md border-gray-300 border p-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700">Confirmar Contraseña</label>
                <input type="password" name="password_confirmation" required 
                    class="mt-1 block w-full rounded-md border-gray-300 border p-2 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>

            <div class="border-t pt-4">
                <h2 class="text-sm font-semibold text-gray-700 mb-2">Manifiesto de Normativa Interna</h2>
                <div class="h-32 overflow-y-auto bg-gray-50 p-3 rounded text-xs text-gray-600 border mb-3">
                    <p class="font-bold mb-1">REGLAMENTO Y NORMATIVA INTERNA DE DANZAS TRICOLOR</p>
                    <p>1. El representante se compromete a cumplir con las fechas de pago estipuladas para las mensualidades.</p>
                    <p>2. El estudiante debe asistir uniformado y puntualmente a las clases asignadas.</p>
                    <p>3. La academia no se hace responsable por objetos de valor extraviados en sus instalaciones.</p>
                    <p>4. Toda inasistencia debe ser justificada oportunamente a la dirección académica.</p>
                </div>

                <label class="flex items-start space-x-2 cursor-pointer">
                    <input type="checkbox" name="accept_manifest" value="1" class="mt-1 rounded text-indigo-600 border-gray-300 focus:ring-indigo-500" required>
                    <span class="text-xs text-gray-600">He leído, comprendo y acepto la normativa interna de la academia.</span>
                </label>
            </div>

            <button type="submit" 
                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-2 px-4 rounded-lg transition duration-200">
                Guardar y Acceder al Sistema
            </button>
        </form>
    </div>
</body>
</html>