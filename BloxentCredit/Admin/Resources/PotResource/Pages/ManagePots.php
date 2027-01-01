<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\PotResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\PotResource;

class ManagePots extends ManageRecords
{
    protected static string $resource = PotResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New page')];
    }
}
