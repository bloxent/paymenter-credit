<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use App\Models\Currency;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Pot;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

class PotResource extends Resource
{
    protected static ?string $model = Pot::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-hand-heart-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'page';

    protected static ?string $pluralModelLabel = 'paying together';

    protected static ?string $navigationLabel = 'Paying together';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'bloxent-credit-pots';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(120)->placeholder('New machines for everybody'),
            TextInput::make('slug')->label('Address')->maxLength(80)->alphaDash()->unique(ignoreRecord: true)->prefix('/support/')->placeholder('Made from the title'),
            Textarea::make('text')->label('What it is for')->maxLength(5000)->rows(4)->columnSpanFull(),
            TextInput::make('goal')->numeric()->minValue(0.01)->maxValue(100000000)->placeholder('None')->helperText('A bar shows how far it is.'),
            Select::make('currency_code')->label('Currency')->options(fn () => Currency::pluck('code', 'code'))->default(config('settings.default_currency'))->required()->disabled(fn (?Pot $record): bool => (bool) $record?->gifts()->exists()),
            TagsInput::make('amounts')->label('Amounts to choose from')->placeholder('5, 10, 25')->splitKeys([',', ' '])->nestedRecursiveRules(['numeric', 'min:1', 'max:100000'])->helperText('People can also write their own.'),
            DateTimePicker::make('ends_at')->label('Until')->placeholder('No end'),
            Toggle::make('monthly')->label('The goal starts anew every month'),
            Toggle::make('in_menu')->label('In the menu of the shop')->visible(fn (?Pot $record): bool => $record?->user_id === null),
            Toggle::make('is_on')->label('On')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'currency', 'service']))->columns([
            TextColumn::make('title')->searchable()->wrap()->description(fn (Pot $record): string => '/support/'.$record->slug),
            TextColumn::make('user.email')->label('For')->placeholder('Your shop')->searchable(),
            TextColumn::make('got')->label('Together')->state(fn (Pot $record): string => Wallet::say($record->collected(), $record->currency_code))->description(fn (Pot $record): ?string => (float) $record->goal > 0 ? $record->part().'% of '.Wallet::say((float) $record->goal, $record->currency_code).($record->monthly ? ' a month' : '') : null),
            TextColumn::make('state')->state(fn (Pot $record): string => $record->is_blocked ? 'Blocked by you' : ($record->isOpen() ? 'Open' : 'Closed'))->color(fn (Pot $record): string => $record->isOpen() ? 'success' : 'gray'),
        ])->filters([TernaryFilter::make('user_id')->label('Whose')->nullable()->placeholder('All')->trueLabel('Of customers')->falseLabel('Of the shop')])
            ->recordActions([
                Action::make('look')->label('Look')->url(fn (Pot $record): string => $record->url())->openUrlInNewTab()->visible(fn (Pot $record): bool => $record->isOpen()),
                EditAction::make(),
                ActionGroup::make([
                    Action::make('block')->label(fn (Pot $record): string => $record->is_blocked ? 'Allow again' : 'Block')->authorize('update')->requiresConfirmation()->visible(fn (Pot $record): bool => $record->user_id !== null)->action(fn (Pot $record) => $record->update(['is_blocked' => ! $record->is_blocked])),
                    DeleteAction::make()->modalDescription('The list of who paid goes with it. Invoices and credit stay.'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => PotResource\Pages\ManagePots::route('/')];
    }
}
