<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\BonusResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\BonusResource;

class ManageBonuses extends ManageRecords
{
    protected static string $resource = BonusResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New bonus')];
    }
}
