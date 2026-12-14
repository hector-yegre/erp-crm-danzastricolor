<?php

namespace App\Models;

use App\Enums\PaymentChannelCategory;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Canal de pago parametrizable (cuenta bancaria, pago móvil, billetera USD/Zelle, etc.)
 * que alimenta los métodos de pago disponibles en cobros y portal.
 */
class PaymentChannel extends Model
{
    protected $fillable = [
        'name',
        'category',
        'institution',
        'account_type',
        'account_number',
        'account_holder',
        'holder_document',
        'phone',
        'email',
        'instructions',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'category' => PaymentChannelCategory::class,
    ];

    /**
     * Opciones para el select "Método de pago", agrupadas por categoría.
     * Si no hay canales configurados, conserva los métodos legados.
     *
     * @return array<string, array<string, string>|string>
     */
    public static function formOptions(): array
    {
        $channels = static::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        if ($channels->isEmpty()) {
            return collect(PaymentMethod::cases())
                ->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->getLabel()])
                ->all();
        }

        return $channels
            ->groupBy(fn (self $channel): string => $channel->category?->getLabel() ?? 'Otros')
            ->mapWithKeys(fn ($group) => [
                $group->first()->category->getLabel() => $group
                    ->mapWithKeys(fn (self $channel): array => [$channel->name => $channel->name])
                    ->all(),
            ])
            ->all();
    }

    /**
     * Contenido legible con los datos de depósito del canal seleccionado,
     * para mostrarlo en los formularios de cobro y del portal.
     */
    public static function paymentDetailsHtml(?string $name): ?HtmlString
    {
        if (blank($name)) {
            return null;
        }

        $channel = static::query()->where('name', $name)->first();

        if (! $channel) {
            return new HtmlString(
                '<div class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-3 text-sm text-gray-500">'.
                'Este método usa un canal legado. Regístralo en <strong>Canales de Pago</strong> (Cuentas por Cobrar) '.
                'para mostrar aquí los datos del depósito.</div>'
            );
        }

        $lines = [];

        if ($channel->institution) {
            $lines[] = '<strong>Banco / Plataforma:</strong> '.e($channel->institution);
        }

        if ($channel->account_holder) {
            $document = $channel->holder_document ? ' ('.e($channel->holder_document).')' : '';
            $lines[] = '<strong>Titular:</strong> '.e($channel->account_holder).$document;
        }

        if ($channel->account_number) {
            $type = match ($channel->account_type) {
                'corriente' => 'Cuenta Corriente',
                'ahorro' => 'Cuenta de Ahorro',
                default => 'Cuenta',
            };
            $lines[] = "<strong>{$type}:</strong> ".e($channel->account_number);
        }

        if ($channel->phone) {
            $lines[] = '<strong>Teléfono / Banco (Pago Móvil):</strong> '.e($channel->phone);
        }

        if ($channel->email) {
            $lines[] = '<strong>Correo / Alias (Zelle):</strong> '.e($channel->email);
        }

        $instructions = $channel->instructions
            ? '<p class="mt-2 text-xs italic text-gray-500">'.nl2br(e($channel->instructions)).'</p>'
            : '';

        $list = '<ul class="mt-1 list-disc space-y-1 pl-5">'
            .implode('', array_map(fn (string $line): string => "<li>{$line}</li>", $lines))
            .'</ul>';

        return new HtmlString(
            '<div class="rounded-lg bg-gray-50 p-4 text-sm ring-1 ring-gray-200">'.$list.$instructions.'</div>'
        );
    }
}