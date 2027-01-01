<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;

class CardResource extends Resource
{
    protected static ?string $model = Card::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-gift-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'gift card';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'bloxent-credit-cards';

    private const array STATES = ['good' => 'Can be used', 'used' => 'Used', 'old' => 'Too old', 'off' => 'Turned off'];

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'currency', 'product']))
            ->columns([
                TextColumn::make('tail')->label('Code ends with')->formatStateUsing(fn (string $state): string => "\u{2026}$state")->searchable()->fontFamily('mono'),
                TextColumn::make('amount')->label('Worth')->state(fn (Card $record): string => $record->worth())->description(fn (Card $record): ?string => $record->kind === 'credit' ? null : Card::KINDS[$record->kind])->sortable(),
                TextColumn::make('state')->state(fn (Card $record): string => self::STATES[$record->state()])->color(fn (Card $record): string => $record->state() === 'good' ? 'success' : 'gray'),
                TextColumn::make('used')->state(fn (Card $record): string => "$record->used of $record->uses"),
                TextColumn::make('user.email')->label('Bought by')->placeholder('Made here')->searchable(),
                TextColumn::make('expires_at')->label('Until')->date()->placeholder('No end')->sortable(),
                TextColumn::make('note')->placeholder('-')->searchable()->wrap(),
                TextColumn::make('created_at')->label('Made')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('kind')->options(Card::KINDS), SelectFilter::make('is_active')->label('State')->options([1 => 'On', 0 => 'Turned off'])])
            ->recordActions([
                \Filament\Actions\ActionGroup::make([
                Action::make('code')->label('Show code')->authorize('update')->modalHeading('The code')->modalDescription(fn (Card $record): string => $record->code)->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Action::make('switch')->label(fn (Card $record): string => $record->is_active ? 'Turn off' : 'Turn on')->authorize('update')->requiresConfirmation()->action(fn (Card $record) => $record->update(['is_active' => ! $record->is_active])),
                DeleteAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => CardResource\Pages\ManageCards::route('/')];
    }
}
