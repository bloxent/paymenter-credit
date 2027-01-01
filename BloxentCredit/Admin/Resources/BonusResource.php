<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use App\Models\Currency;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;

class BonusResource extends Resource
{
    protected static ?string $model = Bonus::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-coins-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'bonus';

    protected static ?string $pluralModelLabel = 'bonus for topping up';

    protected static ?string $navigationLabel = 'Bonus';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'bloxent-credit-bonus';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('currency_code')->label('Currency')->options(fn () => Currency::pluck('code', 'code'))->default(config('settings.default_currency'))->required(),
            TextInput::make('from_amount')->label('From')->numeric()->required()->minValue(0.01)->maxValue(1000000)->helperText('Topped up at once.'),
            Select::make('kind')->options(['percent' => 'Percent of it', 'fixed' => 'A fixed amount'])->default('percent')->required()->live()->selectablePlaceholder(false),
            TextInput::make('value')->label('Bonus')->numeric()->required()->minValue(0.01)->maxValue(fn (Get $get): int => $get('kind') === 'percent' ? 100 : 1000000)->suffix(fn (Get $get): ?string => $get('kind') === 'percent' ? '%' : null),
            TextInput::make('most')->label('At most')->numeric()->minValue(0.01)->visible(fn (Get $get): bool => $get('kind') === 'percent')->placeholder('No limit'),
            Toggle::make('first_only')->label('Only the first time')->inline(false),
            DateTimePicker::make('starts_at')->label('From')->placeholder('Now'),
            DateTimePicker::make('ends_at')->label('Until')->after('starts_at')->placeholder('No end'),
            Toggle::make('is_active')->label('On')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('from_amount')->columns([
            TextColumn::make('from_amount')->label('Topped up')->state(fn (Bonus $record): string => "$record->from_amount $record->currency_code or more"),
            TextColumn::make('value')->label('Bonus')->state(fn (Bonus $record): string => $record->kind === 'percent' ? (float) $record->value.'%'.($record->most ? ", at most $record->most" : '') : "$record->value $record->currency_code"),
            TextColumn::make('first_only')->label('For whom')->formatStateUsing(fn (bool $state): string => $state ? 'The first time' : 'Always'),
            TextColumn::make('starts_at')->label('From')->dateTime()->placeholder('-'),
            TextColumn::make('ends_at')->label('Until')->dateTime()->placeholder('-'),
            ToggleColumn::make('is_active')->label('On')->disabled(fn (Bonus $record): bool => ! auth()->user()->can('update', $record)),
        ])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => BonusResource\Pages\ManageBonuses::route('/')];
    }
}
