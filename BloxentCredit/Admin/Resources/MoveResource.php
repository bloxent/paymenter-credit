<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use App\Admin\Resources\InvoiceResource;
use App\Admin\Resources\UserResource;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;

class MoveResource extends Resource
{
    protected static ?string $model = Move::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-history-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'change';

    protected static ?string $pluralModelLabel = 'history';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'bloxent-credit-history';

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'author', 'currency', 'invoice']))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('user.email')->label('Customer')->searchable()->url(fn (Move $record): ?string => $record->user ? UserResource::getUrl('edit', ['record' => $record->user_id]) : null),
                TextColumn::make('kind')->label('Why')->formatStateUsing(fn (string $state): string => Move::KINDS[$state] ?? $state)->description(fn (Move $record): ?string => $record->author ? 'by '.$record->author->email : $record->note),
                TextColumn::make('amount')->label('Change')->state(fn (Move $record): string => $record->said().($record->currency_code ? '' : ' points')),
                TextColumn::make('balance')->label('Then')->state(fn (Move $record): ?string => $record->currency_code ? (string) new \App\Classes\Price(['price' => $record->balance, 'currency' => $record->currency]) : null)->placeholder('-'),
                TextColumn::make('invoice_id')->label('Invoice')->state(fn (Move $record): ?string => $record->invoice ? '#'.($record->invoice->number ?: $record->invoice->id) : null)->placeholder('-')->url(fn (Move $record): ?string => $record->invoice ? InvoiceResource::getUrl('view', ['record' => $record->invoice]) : null),
            ])
            ->filters([SelectFilter::make('kind')->label('Why')->options(Move::KINDS)->multiple()]);
    }

    public static function getPages(): array
    {
        return ['index' => MoveResource\Pages\ListMoves::route('/')];
    }
}
