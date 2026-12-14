<?php

namespace App\Filament\Portal\Widgets;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class PaymentHistoryTable extends TableWidget
{
    protected static ?int $sort = 5;

    public function table(Table $table): Table
    {
        $ids = auth()->user()->getAccessibleStudentIds();

        return $table
            ->heading('Historial de pagos')
            ->query(fn (): Builder => Payment::query()
                ->whereIn('student_id', $ids)
                ->with(['studentFee'])
                ->orderByDesc('created_at')
                ->limit(50))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i'),

                TextColumn::make('studentFee.period')
                    ->label('Cuota')
                    ->placeholder('Pago suelto'),

                TextColumn::make('payment_method')
                    ->label('Método')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PaymentMethod::tryFrom($state)?->getLabel() ?? $state),

                TextColumn::make('amount_in_usd')
                    ->label('Monto USD')
                    ->money('USD')
                    ->weight(FontWeight::Bold),

                TextColumn::make('reference_number')
                    ->label('Referencia')
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (string $state): string => PaymentStatus::tryFrom($state)?->getColor() ?? 'gray')
                    ->formatStateUsing(fn (string $state): string => PaymentStatus::tryFrom($state)?->getLabel() ?? $state),
            ]);
    }
}
