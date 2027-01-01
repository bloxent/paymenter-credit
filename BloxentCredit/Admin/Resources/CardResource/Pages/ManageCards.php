<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\CardResource\Pages;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\CardResource;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;

class ManageCards extends ManageRecords
{
    protected static string $resource = CardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('make')->label('Make codes')->authorize('create', Card::class)
                ->schema([
                    TextInput::make('count')->label('How many')->integer()->required()->default(1)->minValue(1)->maxValue(1000),
                    Select::make('kind')->label('What it gives')->options(Card::KINDS)->default('credit')->required()->live()->selectablePlaceholder(false),
                    TextInput::make('amount')->label('Worth each')->numeric()->required()->minValue(0.01)->maxValue(100000)->visible(fn (Get $get): bool => $get('kind') === 'credit'),
                    Select::make('currency')->options(fn () => Currency::pluck('code', 'code'))->default(config('settings.default_currency'))->required()->visible(fn (Get $get): bool => in_array($get('kind'), ['credit', 'service'], true)),
                    Select::make('product_id')->label(fn (Get $get): string => $get('kind') === 'size' ? 'The larger product' : 'Product')->options(fn () => Product::orderBy('name')->pluck('name', 'id'))->searchable()->required()->live()->visible(fn (Get $get): bool => in_array($get('kind'), ['size', 'service'], true))
                        ->helperText(fn (Get $get): string => $get('kind') === 'size' ? 'The customer chooses one of their services that may be upgraded to it, as you set at the product.' : 'Best a product that asks nothing when it is ordered.'),
                    Select::make('plan_id')->label('What it costs afterwards')->options(fn (Get $get) => Plan::where(['priceable_type' => Product::class, 'priceable_id' => $get('product_id'), 'type' => 'recurring'])->pluck('name', 'id'))->required()->visible(fn (Get $get): bool => $get('kind') === 'service')->helperText('Near the end comes a bill, as for every service. Whoever does not pay it does not go on.'),
                    TextInput::make('days')->label('Days')->integer()->required()->default(30)->minValue(1)->maxValue(3650)->visible(fn (Get $get): bool => in_array($get('kind'), ['time', 'service'], true)),
                    Select::make('products')->label('Only for these products')->multiple()->options(fn () => Product::orderBy('name')->pluck('name', 'id'))->searchable()->placeholder('All')->visible(fn (Get $get): bool => in_array($get('kind'), ['time', 'size'], true)),
                    Toggle::make('same_price')->label('The price stays as it was')->visible(fn (Get $get): bool => $get('kind') === 'size')->helperText('Off: from the next bill on it costs what the larger one costs.'),
                    TextInput::make('uses')->label('How many people may use one')->integer()->required()->default(1)->minValue(1)->maxValue(100000)->helperText('Each person once. More than 1 makes a code for everybody, such as for an event.'),
                    DatePicker::make('until')->label('Last day')->minDate(now())->helperText('Empty: no end. Some countries have rules about how long a paid card must work.'),
                    TextInput::make('note')->maxLength(200)->helperText('Only you see it.'),
                ])
                ->modalDescription('Afterwards you get a file with the codes.')->modalSubmitActionLabel('Make them')
                ->action(function (array $data) {
                    $codes = self::codes($data);

                    return response()->streamDownload(function () use ($codes, $data): void {
                        $what = '"'.str_replace('"', '""', ltrim(Card::firstWhere('print', Card::print($codes[0]))->worth(), '=+-@')).'"';
                        echo "code,worth\n".implode('', array_map(fn (string $code): string => "$code,$what\n", $codes));
                    }, 'gift-cards.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }

    /** @return list<string> */
    public static function codes(array $data): array
    {
        return DB::transaction(fn (): array => array_map(fn (): string => Card::make((float) ($data['amount'] ?? 0), $data['currency'] ?? (string) config('settings.default_currency'), [
            'kind' => $data['kind'] ?? 'credit', 'days' => $data['days'] ?? null, 'product_id' => $data['product_id'] ?? null, 'plan_id' => $data['plan_id'] ?? null, 'products' => array_map(intval(...), $data['products'] ?? []) ?: null, 'same_price' => (bool) ($data['same_price'] ?? false),
            'uses' => (int) $data['uses'], 'expires_at' => ($data['until'] ?? null) ? \Illuminate\Support\Carbon::parse($data['until'])->endOfDay() : null, 'note' => $data['note'] ?? null,
        ])->code, range(1, min(1000, max(1, (int) $data['count'])))));
    }
}
