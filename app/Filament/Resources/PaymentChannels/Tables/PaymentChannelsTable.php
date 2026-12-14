<?php

namespace App\Filament\Resources\PaymentChannels\Tables;

use App\Enums\PaymentChannelCategory;
use App\Models\PaymentChannel;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PaymentChannelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Canal de Pago')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (PaymentChannel $record): ?string => $record->instructions),

                TextColumn::make('category')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (PaymentChannelCategory $state): ?string => $state->getLabel())
                    ->color(fn (PaymentChannelCategory $state): string | array | null => $state->getColor()),

                TextColumn::make('institution')
                    ->label('Banco / Plataforma')
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('account_holder')
                    ->label('Titular')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('account_number')
                    ->label('Cuenta')
                    ->placeholder('—'),

                TextColumn::make('is_active')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Activo' : 'Inactivo')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Tipo de Canal')
                    ->options(collect(PaymentChannelCategory::cases())->mapWithKeys(
                        fn (PaymentChannelCategory $category): array => [$category->value => $category->getLabel()]
                    ))
                    ->placeholder('Todos los tipos'),
                TernaryFilter::make('is_active')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Solo activos')
                    ->falseLabel('Solo inactivos'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Editar'),
                Action::make('toggleActive')
                    ->label(fn (PaymentChannel $record): string => $record->is_active ? 'Desactivar' : 'Activar')
                    ->icon(fn (PaymentChannel $record): string => $record->is_active ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (PaymentChannel $record): string => $record->is_active ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (PaymentChannel $record): string => $record->is_active
                        ? 'Desactivar canal de pago'
                        : 'Activar canal de pago')
                    ->modalDescription(fn (PaymentChannel $record): string => $record->is_active
                        ? "El canal \"{$record->name}\" dejará de aparecer como método de pago en cobros y portal."
                        : "El canal \"{$record->name}\" volverá a aparecer como método de pago en cobros y portal.")
                    ->action(function (PaymentChannel $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Canal activado' : 'Canal desactivado')
                            ->body("El canal \"{$record->name}\" " . ($record->is_active ? 'ya está disponible.' : 'ya no está disponible.'))
                            ->success()
                            ->send();
                    }),
            ]);
    }
}