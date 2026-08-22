@php
    $path = $payment->receipt_path;
    $url = $path ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : null;
    $isPdf = $path !== null && str_ends_with(mb_strtolower($path), '.pdf');
@endphp

<div class="space-y-3">
    @if ($url)
        <div class="flex justify-center">
            @if ($isPdf)
                <iframe src="{{ $url }}" title="Comprobante de pago #{{ $payment->id }}"
                        class="h-[32rem] w-full rounded-lg border border-gray-200 dark:border-gray-700"
                        loading="lazy"></iframe>
            @else
                <img src="{{ $url }}" alt="Comprobante de pago #{{ $payment->id }}"
                     class="max-h-[32rem] w-auto rounded-lg border border-gray-200 dark:border-gray-700 object-contain">
            @endif
        </div>
        <p class="text-center text-sm text-gray-500 dark:text-gray-400">
            {{ ucfirst($payment->payment_method) }}
            @if ($payment->reference_number)
                · Ref. {{ $payment->reference_number }}
            @endif
            · $ {{ number_format((float) $payment->amount_in_usd, 2) }} USD
            · <a href="{{ $url }}" target="_blank" rel="noopener" class="font-medium text-primary-600 hover:underline">Abrir en pestaña nueva</a>
        </p>
    @else
        <p class="text-center text-sm text-gray-500">Sin comprobante adjunto.</p>
    @endif
</div>
