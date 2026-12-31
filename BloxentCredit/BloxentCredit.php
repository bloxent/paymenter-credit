<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Events\Invoice\Paid;
use App\Events\InvoiceTransaction\Created as TransactionCreated;
use App\Events\InvoiceTransaction\Updated as TransactionUpdated;
use App\Events\User\Created as UserCreated;
use App\Events\User\Updated as UserUpdated;
use App\Helpers\ExtensionHelper;
use App\Models\Credit;
use App\Models\Product;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\Wallet as WalletPage;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;

#[ExtensionMeta(
    name: 'Credit',
    description: 'A wallet for your customers: history, bonus for topping up, gift cards and points.',
    version: '1.0.1',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-credit',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cGF0aCBkPSJNMjIgMzRMODQgMTRhOCA4IDAgMCAxIDEwIDZMOTggMzZIMjJaIiBmaWxsPSIjRjJBQjYyIi8+PHJlY3QgeD0iMTAiIHk9IjM0IiB3aWR0aD0iMTA0IiBoZWlnaHQ9Ijc4IiByeD0iMTYiIGZpbGw9IiM4RTg3RTAiLz48cmVjdCB4PSI3MiIgeT0iNTgiIHdpZHRoPSI1MCIgaGVpZ2h0PSIzMCIgcng9IjEzIiBmaWxsPSIjNTc1MTk5Ii8+PGNpcmNsZSBjeD0iODkiIGN5PSI3MyIgcj0iNyIgZmlsbD0iI0YyQUI2MiIvPjwvc3ZnPg==',
)]
class BloxentCredit extends Extension
{
    private const string PATH = 'extensions/Others/BloxentCredit/database/migrations';

    public function getConfig($values = []): array
    {
        $rates = ['nullable', function ($name, $value, $fail): void {
            Rates::read($value) === null && $fail('Write it like EUR=10, USD=9. Only currencies of your shop and numbers above 0.');
        }];
        try {
            $products = Product::orderBy('name')->pluck('name', 'id')->map(fn (string $name, int $id): array => ['value' => (string) $id, 'label' => $name])->values()->all();
        } catch (Exception) {
            $products = [];
        }

        return [
            ['name' => 'in_menu', 'type' => 'checkbox', 'label' => 'Show the balance in the account menu', 'default' => true, 'required' => false],
            ['name' => 'points', 'type' => 'text', 'label' => 'Points for each 1 of money paid', 'placeholder' => 'EUR=10, USD=9', 'required' => false, 'validation' => $rates, 'description' => 'Empty: no points. Only real money counts, paying with credit gives none, so nothing is counted twice.'],
            ['name' => 'worth', 'type' => 'text', 'label' => 'Points that become 1 of credit', 'placeholder' => 'EUR=1000, USD=900', 'required' => false, 'validation' => $rates, 'description' => 'Empty: points can be collected but not changed yet.'],
            ['name' => 'least', 'type' => 'number', 'label' => 'Fewest points to change at once', 'default' => 100, 'min_value' => 1, 'required' => false],
            ['name' => 'cards', 'type' => 'select', 'label' => 'Products that are gift cards', 'multiple' => true, 'database_type' => 'array', 'options' => $products, 'required' => false, 'description' => 'Whoever pays for one gets a code worth what was paid. Use products with one payment and without a server.'],
            ['name' => 'welcome', 'type' => 'text', 'label' => 'Credit for new customers', 'placeholder' => 'EUR=1', 'required' => false, 'validation' => $rates, 'description' => 'Given once, after the e-mail address is confirmed. People can make several accounts, so keep it small.'],
            ['name' => 'low', 'type' => 'number', 'label' => 'Warn when credit will not last for the next days', 'default' => 5, 'min_value' => 0, 'max_value' => 30, 'required' => false, 'description' => 'Only people who have paid with credit before. 0: never. The text stands under Notification Templates.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxcredit', __DIR__.'/resources/views');
        Lang::addNamespace('bxcredit', __DIR__.'/lang');
        Livewire::component('bxcredit.wallet', WalletPage::class);
        foreach ([Card::class, Bonus::class, Move::class] as $one) {
            Gate::policy($one, CreditPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxcredit.view' => 'View gift cards, bonus and the history of credit', 'admin.bxcredit.update' => 'Make gift cards and bonus, give points']);

        Wallet::$settings = [
            'points' => Rates::read($this->config('points')) ?? [], 'worth' => Rates::read($this->config('worth')) ?? [], 'welcome' => Rates::read($this->config('welcome')) ?? [],
            'least' => max(1, (int) ($this->config('least') ?: 100)), 'low' => (int) ($this->config('low') ?? 5),
            'cards' => array_map(intval(...), is_array($cards = $this->config('cards')) ? $cards : (json_decode((string) $cards, true) ?: [])),
        ];

        Route::middleware(['web', 'auth'])->get('/account/wallet', WalletPage::class)->name('bxcredit.wallet');
        Event::listen('navigation.account', fn (): array => $this->link());
        Event::listen('navigation.account-dropdown', fn (): ?array => ($this->config('in_menu') ?? true) && config('settings.credits_enabled') ? ['name' => $this->said(), 'url' => route('bxcredit.wallet')] : null);

        // The history is written wherever credit changes, by whomever.
        Event::listen('eloquent.created: '.Credit::class, fn (Credit $credit) => Wallet::note($credit, (float) $credit->amount));
        Event::listen('eloquent.updated: '.Credit::class, fn (Credit $credit) => Wallet::note($credit, round((float) $credit->amount - (float) $credit->getOriginal('amount'), 2)));
        Event::listen(TransactionCreated::class, fn (TransactionCreated $event) => Wallet::usedFor($event->invoiceTransaction));
        Event::listen(Paid::class, fn (Paid $event) => Rewards::paid($event->invoice));
        Event::listen(TransactionUpdated::class, fn (TransactionUpdated $event) => Rewards::refunded($event->invoiceTransaction));
        foreach ([UserCreated::class, UserUpdated::class] as $one) {
            Event::listen($one, fn ($event) => Rewards::welcome($event->user));
        }
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Rewards::warn())->name('bxcredit-low')->dailyAt('09:00')->withoutOverlapping(60)->onOneServer();
        }
    }

    private function link(): array
    {
        return ['name' => __('bxcredit::t.wallet'), 'url' => route('bxcredit.wallet'), 'icon' => 'ri-wallet-3', 'params' => [], 'priority' => 31, 'condition' => (bool) config('settings.credits_enabled')];
    }

    /** "Wallet: $12.00", in the currency the person looks at. */
    private function said(): string
    {
        $code = session('currency', config('settings.default_currency'));
        $credit = Auth::user()?->credits->sortByDesc('amount')->sortByDesc(fn (Credit $one): bool => $one->currency_code === $code && $one->amount > 0)->first();

        return __('bxcredit::t.wallet').($credit && $credit->amount > 0 ? ': '.$credit->formattedAmount : '');
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
