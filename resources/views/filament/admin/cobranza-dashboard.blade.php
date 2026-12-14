@php
    use App\Services\CobranzaReporteService;

    $datos = $this->getDatos();
    $descRango = CobranzaReporteService::etiquetaMes($datos['desde']).' – '.CobranzaReporteService::etiquetaMes($datos['hasta']);
    $badgeColor = static fn (string $color): string => match ($color) {
        'danger' => 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-400',
        'warning' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400',
        'info' => 'bg-sky-100 text-sky-700 dark:bg-sky-500/10 dark:text-sky-400',
        default => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400',
    };
    $u = static fn (float $n): string => '$ '.number_format($n, 2);
    $cifras = [
        ['Estimado', 'estimado', 'text-indigo-600 dark:text-indigo-400'],
        ['Pagado', 'pagado', 'text-emerald-600 dark:text-emerald-400'],
        ['Pendiente', 'pendiente', 'text-amber-600 dark:text-amber-400'],
    ];
@endphp

<div class="space-y-6">
    {{-- Resumen y reportes --}}
    <x-filament::section heading="Resumen de cobranza" :description="$descRango">
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button
                tag="a"
                :href="$datos['urlMensualidades']"
                icon="heroicon-m-document-arrow-down"
                size="sm"
            >
                Reporte PDF · Mensualidades
            </x-filament::button>

            <x-filament::button
                tag="a"
                :href="$datos['urlDocente']"
                icon="heroicon-m-document-arrow-down"
                size="sm"
            >
                Reporte PDF · Docente
            </x-filament::button>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            @foreach ($cifras as [$etiqueta, $llave, $clase])
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ $etiqueta }}@if ($datos['docenteNombre'] !== null) · {{ $datos['docenteNombre'] }}@endif
                    </p>
                    <p class="mt-1 text-2xl font-bold {{ $clase }}">
                        $ {{ number_format($datos['docenteNombre'] !== null ? $datos['totalesDocente'][$llave] : $datos['totalesGlobal'][$llave], 2) }}
                    </p>
                </div>
            @endforeach
        </div>

        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
            El estimado corresponde a las cuotas generadas (no exoneradas); el pagado, a los pagos
            aprobados vinculados a esas cuotas.
        </p>
    </x-filament::section>

    {{-- Deudores generales --}}
    <x-filament::section heading="Quiénes deben (todas las mensualidades)" :description="$descRango">
        @if ($datos['deudoresGlobal']->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Sin deudas pendientes en el período seleccionado.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <th class="py-2 pr-4">Estudiante</th>
                            <th class="py-2 pr-4">Cédula</th>
                            <th class="py-2 pr-4">Período</th>
                            <th class="py-2 pr-4 text-right">Mensualidad</th>
                            <th class="py-2 pr-4 text-right">Recargo</th>
                            <th class="py-2 pr-4 text-right">Total</th>
                            <th class="py-2 pr-4 text-right">Abonado</th>
                            <th class="py-2 pr-4 text-right">Por pagar</th>
                            <th class="py-2">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                        @foreach ($datos['deudoresGlobal'] as $deuda)
                            <tr>
                                <td class="py-2 pr-4 font-medium text-gray-900 dark:text-white">{{ $deuda['estudiante'] }}</td>
                                <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $deuda['cedula'] }}</td>
                                <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $deuda['peri_etiqueta'] }}</td>
                                <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['mensualidad']) }}</td>
                                <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['recargo']) }}</td>
                                <td class="py-2 pr-4 text-right font-medium text-gray-900 dark:text-white">{{ $u($deuda['total']) }}</td>
                                <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['abonado']) }}</td>
                                <td class="py-2 pr-4 text-right font-semibold text-amber-600 dark:text-amber-400">{{ $u($deuda['por_pagar']) }}</td>
                                <td class="py-2">
                                    <span class="inline-flex rounded-md px-2 py-0.5 text-xs font-medium {{ $badgeColor($this->feeStatusColor($deuda['estado'])) }}">
                                        {{ $this->feeStatusLabel($deuda['estado']) }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- Por docente --}}
    @if ($datos['docenteNombre'] !== null)
        <x-filament::section heading="Quiénes faltan por pagar / abonar" :description="'Docente: '.$datos['docenteNombre'].' · '.$descRango">
            @if ($datos['deudoresDocente']->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Todos los estudiantes de este docente están al día en el período seleccionado.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-4">Estudiante</th>
                                <th class="py-2 pr-4">Cédula</th>
                                <th class="py-2 pr-4">Período</th>
                                <th class="py-2 pr-4 text-right">Mensualidad</th>
                                <th class="py-2 pr-4 text-right">Recargo</th>
                                <th class="py-2 pr-4 text-right">Total</th>
                                <th class="py-2 pr-4 text-right">Abonado</th>
                                <th class="py-2 pr-4 text-right">Por pagar</th>
                                <th class="py-2">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($datos['deudoresDocente'] as $deuda)
                                <tr>
                                    <td class="py-2 pr-4 font-medium text-gray-900 dark:text-white">{{ $deuda['estudiante'] }}</td>
                                    <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $deuda['cedula'] }}</td>
                                    <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $deuda['peri_etiqueta'] }}</td>
                                    <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['mensualidad']) }}</td>
                                    <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['recargo']) }}</td>
                                    <td class="py-2 pr-4 text-right font-medium text-gray-900 dark:text-white">{{ $u($deuda['total']) }}</td>
                                    <td class="py-2 pr-4 text-right text-gray-600 dark:text-gray-300">{{ $u($deuda['abonado']) }}</td>
                                    <td class="py-2 pr-4 text-right font-semibold text-amber-600 dark:text-amber-400">{{ $u($deuda['por_pagar']) }}</td>
                                    <td class="py-2">
                                        <span class="inline-flex rounded-md px-2 py-0.5 text-xs font-medium {{ $badgeColor($this->feeStatusColor($deuda['estado'])) }}">
                                            {{ $this->feeStatusLabel($deuda['estado']) }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @else
        <x-filament::section heading="Quiénes faltan por pagar / abonar" :description="'Seleccione un docente en el filtro para ver su detalle'">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Seleccione un docente en el filtro de arriba para ver sus estimados, pagos y
                quiénes faltan por pagar o abonar su mensualidad.
            </p>
        </x-filament::section>
    @endif
</div>