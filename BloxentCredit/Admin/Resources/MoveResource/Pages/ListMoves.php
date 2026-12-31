<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\MoveResource\Pages;

use App\Admin\Components\UserComponent;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\MoveResource;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

class ListMoves extends ListRecords
{
    protected static string $resource = MoveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('points')->label('Give or take points')->authorize('create', Move::class)
                ->schema([
                    UserComponent::make('user_id')->label('Customer')->required(),
                    TextInput::make('points')->integer()->required()->notIn([0])->minValue(-1000000000)->maxValue(1000000000)->helperText('With a minus they are taken away.'),
                    TextInput::make('note')->maxLength(200)->helperText('Only you see it.'),
                ])
                ->action(function (array $data): void {
                    Wallet::points(User::findOrFail($data['user_id']), (int) $data['points'], 'by_hand', null, null, $data['note'] ?? null);
                    Notification::make()->title('Done.')->success()->send();
                }),
        ];
    }
}
