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
use App\Models\User;
use Exception;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\Give;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\PotPage;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\PresentPage;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\Together;
use Paymenter\Extensions\Others\BloxentCredit\Livewire\Wallet as WalletPage;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Gift;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;
use Paymenter\Extensions\Others\BloxentCredit\Models\Pot;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;

#[ExtensionMeta(
    name: 'Credit',
    description: 'A wallet for your customers: history, bonus, gift cards, presents, codes for time and servers, points, and pages where people pay together.',
    version: '1.1.0',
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
            ['name' => 'presents', 'type' => 'text', 'label' => 'Presents: most that one may be worth', 'placeholder' => 'EUR=200, USD=200', 'required' => false, 'validation' => $rates, 'description' => 'Customers pay a gift card for somebody else, with their own words, on a day they choose. Empty: only gift cards they have already can be sent on.'],
            ['name' => 'pots', 'type' => 'checkbox', 'label' => 'Customers may make a page where friends pay for their server', 'default' => false, 'required' => false, 'description' => 'What is given becomes credit of the customer, never money. You see every page under Paying together.'],
            ['name' => 'welcome', 'type' => 'text', 'label' => 'Credit for new customers', 'placeholder' => 'EUR=1', 'required' => false, 'validation' => $rates, 'description' => 'Given once, after the e-mail address is confirmed. People can make several accounts, so keep it small.'],
            ['name' => 'low', 'type' => 'number', 'label' => 'Warn when credit will not last for the next days', 'default' => 5, 'min_value' => 0, 'max_value' => 30, 'required' => false, 'description' => 'Only people who have paid with credit before. 0: never. The text stands under Notification Templates.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxcredit', __DIR__.'/resources/views');
        Lang::addNamespace('bxcredit', __DIR__.'/lang');
        Livewire::component('bxcredit.wallet', WalletPage::class);
        foreach (['give' => Give::class, 'present' => PresentPage::class, 'pot' => PotPage::class, 'together' => Together::class] as $name => $class) {
            Livewire::component("bxcredit.$name", $class);
        }
        foreach ([Card::class, Bonus::class, Move::class, Present::class, Pot::class, Gift::class] as $one) {
            Gate::policy($one, CreditPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxcredit.view' => 'View gift cards, presents, bonus, pages to pay together and the history of credit', 'admin.bxcredit.update' => 'Make gift cards, bonus and pages to pay together']);

        Wallet::$settings = [
            'points' => Rates::read($this->config('points')) ?? [], 'worth' => Rates::read($this->config('worth')) ?? [], 'welcome' => Rates::read($this->config('welcome')) ?? [],
            'least' => max(1, (int) ($this->config('least') ?: 100)), 'low' => (int) ($this->config('low') ?? 5),
            'presents' => Rates::read($this->config('presents')) ?? [], 'pots' => (bool) $this->config('pots'),
            'cards' => array_map(intval(...), is_array($cards = $this->config('cards')) ? $cards : (json_decode((string) $cards, true) ?: [])),
        ];

        Route::middleware(['web', 'auth'])->get('/account/wallet', WalletPage::class)->name('bxcredit.wallet');
        Route::middleware(['web', 'throttle:60,1,bxcredit-present'])->get('/present/{token}', PresentPage::class)->where('token', '[A-Za-z0-9]{40}')->name('bxcredit.present');
        Route::middleware(['web'])->get('/support/{slug}', PotPage::class)->where('slug', '[A-Za-z0-9-]{1,80}')->name('bxcredit.pot');
        Event::listen('navigation', fn (): array => $this->pots());
        // Search engines find the pages of the shop, never a present or the page of a customer.
        Event::listen('bxpages.map', fn (): array => Pot::whereNull('user_id')->get()->filter->isOpen()->map(fn (Pot $one): array => [$one->url(), $one->updated_at, $one->title, (string) $one->text])->values()->all());
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            $route = $event->request->route();
            if ($route?->getName() === 'bxcredit.present' || $route?->getName() === 'bxcredit.pot' && Pot::where('slug', strtolower((string) $route->parameter('slug')))->whereNotNull('user_id')->exists()) {
                $event->response->headers->add(['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
            }
        });
        Event::listen('bxguard.data', fn (User $user): array => [
            'credit history' => Move::where('user_id', $user->id)->orderBy('id')->get(['kind', 'amount', 'currency_code', 'points', 'note', 'created_at'])->all(),
            'presents' => Present::where('user_id', $user->id)->orderBy('id')->get(['name', 'email', 'from', 'message', 'amount', 'currency_code', 'created_at'])->all(),
            'paid for others' => Gift::where('user_id', $user->id)->orderBy('id')->get(['name', 'message', 'amount', 'paid_at'])->all(),
        ]);
        Event::listen('bxguard.forget', function (User $user): void {
            Present::where('user_id', $user->id)->update(['from' => __('bxcredit::w.somebody'), 'name' => '-', 'email' => null, 'message' => null]);
            Gift::where('user_id', $user->id)->update(['name' => null, 'message' => null]);
            Pot::where('user_id', $user->id)->get()->each(fn (Pot $one) => $one->update(['is_on' => false, 'title' => '-', 'text' => null]));
        });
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
            Schedule::call(fn () => Presents::due())->name('bxcredit-presents')->everyTenMinutes()->withoutOverlapping(30)->onOneServer();
            Schedule::call(fn () => Rewards::warn())->name('bxcredit-low')->dailyAt('09:00')->withoutOverlapping(60)->onOneServer();
        }
    }

    /** The pages of the shop that belong into its menu. */
    private function pots(): array
    {
        return Pot::whereNull('user_id')->where(['in_menu' => true, 'is_on' => true])->get()->filter->isOpen()->map(fn (Pot $one): array => ['name' => $one->title, 'url' => $one->url(), 'icon' => 'ri-hand-heart', 'priority' => 60])->values()->all();
    }

    private function link(): array
    {
        // The side list stands beside the open entry only, so this one keeps what follows its address.
        return ['name' => __('bxcredit::t.wallet'), 'url' => request()->routeIs('bxcredit.wallet') ? request()->fullUrl() : route('bxcredit.wallet'), 'icon' => 'ri-wallet-3', 'params' => [], 'priority' => 31, 'condition' => (bool) config('settings.credits_enabled')];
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
