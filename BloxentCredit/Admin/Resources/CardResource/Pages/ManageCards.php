<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\CardResource\Pages;

use App\Models\Currency;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\CardResource;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;

class ManageCards extends ManageRecords
{
    protected static string $resource = CardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('make')->label('Make gift cards')->authorize('create', Card::class)
                ->schema([
                    TextInput::make('count')->label('How many')->integer()->required()->default(1)->minValue(1)->maxValue(1000),
                    TextInput::make('amount')->label('Worth each')->numeric()->required()->minValue(0.01)->maxValue(100000),
                    Select::make('currency')->options(fn () => Currency::pluck('code', 'code'))->default(config('settings.default_currency'))->required(),
                    TextInput::make('uses')->label('How many people may use one')->integer()->required()->default(1)->minValue(1)->maxValue(100000)->helperText('Each person once. More than 1 makes a code for everybody, such as for an event.'),
                    DatePicker::make('until')->label('Last day')->minDate(now())->helperText('Empty: no end. Some countries have rules about how long a paid card must work.'),
                    TextInput::make('note')->maxLength(200)->helperText('Only you see it.'),
                ])
                ->modalDescription('Afterwards you get a file with the codes.')
                ->action(function (array $data) {
                    $codes = self::codes($data);

                    return response()->streamDownload(function () use ($codes, $data): void {
                        echo "code,amount,currency\n".implode('', array_map(fn (string $code): string => "$code,{$data['amount']},{$data['currency']}\n", $codes));
                    }, 'gift-cards.csv', ['Content-Type' => 'text/csv']);
                }),
        ];
    }

    /** @return list<string> */
    public static function codes(array $data): array
    {
        return DB::transaction(fn (): array => array_map(fn (): string => Card::make((float) $data['amount'], $data['currency'], [
            'uses' => (int) $data['uses'], 'expires_at' => ($data['until'] ?? null) ? \Illuminate\Support\Carbon::parse($data['until'])->endOfDay() : null, 'note' => $data['note'] ?? null,
        ])->code, range(1, min(1000, max(1, (int) $data['count'])))));
    }
}
