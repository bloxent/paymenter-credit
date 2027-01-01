<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Gift;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

class GiftResource extends Resource
{
    protected static ?string $model = Gift::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-user-heart-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'payment together';

    protected static ?string $pluralModelLabel = 'who paid';

    protected static ?string $navigationLabel = 'Who paid';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'bloxent-credit-gifts';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('paid_at', 'desc')->modifyQueryUsing(fn ($query) => $query->whereNotNull('paid_at')->with(['user', 'pot']))
            ->columns([
                TextColumn::make('name')->placeholder('Without a name')->description(fn (Gift $record): ?string => $record->user?->email)->searchable(),
                TextColumn::make('amount')->state(fn (Gift $record): string => Wallet::say((float) $record->amount, $record->pot->currency_code))->description(fn (Gift $record): ?string => (float) $record->back > 0 ? 'Went back: '.Wallet::say((float) $record->back, $record->pot->currency_code) : null)->sortable(),
                TextColumn::make('pot.title')->label('Page')->searchable()->wrap(),
                TextColumn::make('message')->placeholder('-')->wrap()->description(fn (Gift $record): ?string => $record->is_hidden ? 'Hidden' : null),
                TextColumn::make('paid_at')->label('When')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('pot_id')->label('Page')->relationship('pot', 'title')->searchable()])
            ->recordActions([Action::make('hide')->label(fn (Gift $record): string => $record->is_hidden ? 'Show words' : 'Hide words')->authorize('update')->visible(fn (Gift $record): bool => $record->name || $record->message)->action(fn (Gift $record) => $record->update(['is_hidden' => ! $record->is_hidden]))]);
    }

    public static function getPages(): array
    {
        return ['index' => GiftResource\Pages\ManageGifts::route('/')];
    }
}
