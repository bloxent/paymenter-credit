<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;
use Paymenter\Extensions\Others\BloxentCredit\Presents;

class PresentResource extends Resource
{
    protected static ?string $model = Present::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-mail-star-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Credit';

    protected static ?string $modelLabel = 'present';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'bloxent-credit-presents';

    private const array STATES = ['unpaid' => 'Not paid yet', 'waits' => 'Waits for its day', 'ready' => 'The giver passes it on', 'sent' => 'Sent', 'seen' => 'Opened', 'used' => 'Used', 'off' => 'Turned off'];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['user', 'card', 'invoice']))
            ->columns([
                TextColumn::make('name')->label('For')->description(fn (Present $record): ?string => $record->email)->searchable(['name', 'email']),
                TextColumn::make('from')->description(fn (Present $record): ?string => $record->user?->email)->searchable(),
                TextColumn::make('amount')->label('Worth')->state(fn (Present $record): string => \Paymenter\Extensions\Others\BloxentCredit\Wallet::say((float) $record->amount, $record->currency_code))->sortable(),
                TextColumn::make('message')->limit(60)->placeholder('-')->wrap(),
                TextColumn::make('state')->state(fn (Present $record): string => self::STATES[$record->state()])->description(fn (Present $record): ?string => $record->tries >= 5 && ! $record->sent_at ? 'The mail did not go out, five times' : null)->color(fn (Present $record): string => in_array($record->state(), ['used', 'seen', 'sent'], true) ? 'success' : 'gray'),
                TextColumn::make('send_on')->label('Day')->date()->placeholder('At once'),
            ])
            ->recordActions([
                Action::make('again')->label('Send again')->authorize('update')->requiresConfirmation()->modalDescription(fn (Present $record): string => "A new letter goes to $record->email.")->visible(fn (Present $record): bool => $record->email && $record->card?->state() === 'good' && $record->isDue())
                    ->action(function (Present $record): void {
                        $record->update(['sent_at' => null, 'tries' => 0]);
                        $done = Presents::deliver($record);
                        Notification::make()->title($done ? 'Sent' : 'It did not go out. Look at your mail settings.')->status($done ? 'success' : 'danger')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => PresentResource\Pages\ManagePresents::route('/')];
    }
}
