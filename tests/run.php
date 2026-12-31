<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Helpers\ExtensionHelper;
use App\Models\{Category, Credit, Currency, Invoice, NotificationTemplate, Order, Product, Role, Service, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Mail, RateLimiter, Schema};
use Illuminate\Support\Str;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentCredit\{BloxentCredit, Rates, Refused, Rewards, Wallet};
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\{BonusResource, CardResource, MoveResource};
use Paymenter\Extensions\Others\BloxentCredit\Livewire\Wallet as WalletPage;
use Paymenter\Extensions\Others\BloxentCredit\Models\{Bonus, Card, Move};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what: wanted ".json_encode($want).', got '.Str::limit(json_encode($got), 300)."\n";
}
function has(string $what, string $needle, string $in, bool $yes = true): void { is($what, $yes, str_contains($in, $needle)); }
function no(string $what, string $key, callable $do): void { try { $do(); is($what, $key, 'taken'); } catch (Refused $e) { is($what, $key, $e->getMessage()); } }

if (! Schema::hasTable('ext_bloxent_credit_moves')) { echo "Turn the extension on first.\n"; exit(1); }
$code = 1;
// What Paymenter does after a commit has to happen inside the transaction of this test.
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of an answer runs once, as in a real shop, and not again after each of the next ones.
Illuminate\Support\Facades\Event::listen(Illuminate\Foundation\Events\Terminating::class, fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app()));
try {
    Mail::fake(); config(['settings.credits_enabled' => true, 'settings.credits_auto_use' => true, 'settings.credits_maximum_credit' => 500, 'settings.credits_minimum_deposit' => 1, 'settings.credits_maximum_deposit' => 400]);
    Bonus::query()->delete(); $cur = Currency::first()->code; config(['settings.default_currency' => $cur]);
    // Paymenter reads the settings of the shop again with every request: ours have to come after them.
    $ours = config()->get(['settings.credits_enabled', 'settings.credits_auto_use', 'settings.credits_maximum_credit', 'settings.credits_minimum_deposit', 'settings.credits_maximum_deposit', 'settings.default_currency']); Illuminate\Support\Facades\Event::listen(Illuminate\Routing\Events\RouteMatched::class, fn () => config($ours));
    if (! Route::has('bxcredit.wallet')) (new BloxentCredit([]))->boot();
    Route::getRoutes()->refreshNameLookups();
    Wallet::$settings = ['points' => [$cur => 10.0], 'worth' => [$cur => 100.0], 'welcome' => [$cur => 1.5], 'least' => 50, 'low' => 5, 'cards' => []];
    $person = fn (?int $role = null, bool $sure = true) => tap(User::create(['first_name' => 'T', 'last_name' => 'T', 'email' => Str::random(12).'@example.com', 'password' => Str::random(30)]), fn ($u) => $u->forceFill(['role_id' => $role] + ($sure ? ['email_verified_at' => now()] : []))->save())->fresh();
    $has = fn (User $u) => (float) ($u->credits()->where('currency_code', $cur)->value('amount') ?? 0);
    $bill = function (User $u, float $price, ?string $type = Credit::class, ?int $id = null, int $n = 1) use ($cur) {
        $i = Invoice::create(['user_id' => $u->id, 'currency_code' => $cur, 'due_at' => now(), 'status' => 'pending']); $i->items()->create(['description' => 'x', 'quantity' => $n, 'price' => $price, 'reference_type' => $type, 'reference_id' => $id]); return $i->fresh();
    };
    $kinds = fn (User $u) => Move::where('user_id', $u->id)->orderBy('id')->pluck('kind')->all();

    // The settings.
    is('rates', ['read' => [$cur => 10.5]], ['read' => Rates::read(strtolower($cur).' = 10.5')]); is('no rates', [], Rates::read('')); foreach (['x', "$cur=0", "$cur=-1", 'ZZZ=1', "$cur=1=2"] as $t) is("wrong rate $t", null, Rates::read($t));

    // Welcome.
    $new = $person(null, false); is('nothing before the address is confirmed', 0.0, $has($new)); $new->forceFill(['email_verified_at' => now()])->save(); is('welcome', 1.5, $has($new)); $new->forceFill(['email_verified_at' => null])->save(); $new->forceFill(['email_verified_at' => now()])->save(); is('welcome once', 1.5, $has($new));
    $old = $person(null, false); $old->forceFill(['created_at' => now()->subYear()])->save(); $old->forceFill(['email_verified_at' => now()])->save(); is('not for old people', 0.0, $has($old));
    Wallet::$settings['welcome'] = [];

    // Topping up with a bonus.
    $a = $person(); $mk = fn (array $w) => Bonus::create($w + ['currency_code' => $cur, 'from_amount' => 20, 'value' => 10]);
    $mk([]); $mk(['from_amount' => 50, 'kind' => 'fixed', 'value' => 20]); $mk(['from_amount' => 10, 'value' => 90, 'is_active' => false]); $mk(['from_amount' => 10, 'value' => 90, 'ends_at' => now()->subDay()]); $mk(['from_amount' => 10, 'value' => 90, 'starts_at' => now()->addDay()]);
    $i = $bill($a, 30); ExtensionHelper::addPayment($i->id, null, 30); is('paid', 'paid', $i->fresh()->status); is('30 and 10% on top', 33.0, $has($a)); is('points for money', 300, Wallet::pointsOf($a));
    event(new App\Events\Invoice\Paid($i->fresh())); is('the same payment twice', [33.0, 300], [$has($a), Wallet::pointsOf($a)]);
    is('history says why', ['bonus', 'earned', 'top_up'], collect($kinds($a))->sort()->values()->all());
    $i = $bill($a, 60); ExtensionHelper::addPayment($i->id, null, 60); is('the best bonus only', 113.0, $has($a));
    $i = $bill($a, 5); ExtensionHelper::addPayment($i->id, null, 5); is('too little for a bonus', 118.0, $has($a));
    $m = $mk(['from_amount' => 1, 'value' => 50, 'most' => 3, 'first_only' => true]); is('first time only: not for old customers', null, Bonus::open($a, $cur)->find($m->id)); is('for new ones, at most 3', 3.0, Bonus::best($person(), $cur, 10)->gives(10));

    // Paying with credit.
    $i = $bill($a, 8, null); $before = Wallet::pointsOf($a);
    DB::transaction(function () use ($a, $i, $cur) { $c = $a->credits()->where('currency_code', $cur)->first(); $c->amount -= 8; $c->save(); ExtensionHelper::addPayment($i->id, null, amount: 8, isCreditTransaction: true); });
    is('no points for credit', $before, Wallet::pointsOf($a)); $u = Move::where('user_id', $a->id)->where('kind', 'used')->latest('id')->first(); is('used, with its invoice', [-8.0, $i->id, 110.0], [(float) $u->amount, $u->invoice_id, (float) $u->balance]);
    $i = $bill($a, 9, null); DB::transaction(function () use ($a, $i, $cur) { ExtensionHelper::addPayment($i->id, null, amount: 2, isCreditTransaction: true); $c = $a->credits()->where('currency_code', $cur)->first(); $c->amount -= 2; $c->save(); });
    is('the other order too', $i->id, Move::where('user_id', $a->id)->where('kind', 'used')->latest('id')->first()->invoice_id);
    is('the history adds up', $has($a), round((float) Move::where('user_id', $a->id)->sum('amount'), 2));

    // Points into credit.
    $p = $person(); Wallet::points($p, 1234, 'earned', 't1'); is('a name counts once', false, Wallet::points($p, 1234, 'earned', 't1')); is('change', 5.55, Wallet::change($p, 555, $cur)); is('only what it cost', [679, 5.55], [Wallet::pointsOf($p), $has($p)]);
    Wallet::$settings['worth'] = [$cur => 300.0]; is('down to whole cents', 0.33, Wallet::change($p, 100, $cur)); is('and only the points of these cents', 580, Wallet::pointsOf($p)); Wallet::$settings['worth'] = [$cur => 100.0];
    no('too few', 'few_points', fn () => Wallet::change($p, 49, $cur)); no('more than there are', 'not_enough', fn () => Wallet::change($p, 99999, $cur)); no('another currency', 'no_change', fn () => Wallet::change($p, 100, 'ZZZ'));

    // Gift cards.
    $c = Card::make(25, $cur); is('16 signs', 1, preg_match('/^([2-9A-HJ-NP-Z]{4}-){3}[2-9A-HJ-NP-Z]{4}$/', $c->code)); $raw = DB::table('ext_bloxent_credit_cards')->find($c->id); has('never plain in the database', str_replace('-', '', $c->code), json_encode($raw), false); has('nor with hyphens', $c->code, json_encode($raw), false);
    $g = $person(); Card::redeem($g, strtolower(str_replace('-', ' ', $c->code))); is('redeemed', 25.0, $has($g)); no('twice by the same', 'card_yours', fn () => Card::redeem($g, $c->code)); no('by another', 'card_used', fn () => Card::redeem($a, $c->code)); no('wrong', 'card_unknown', fn () => Card::redeem($a, 'AAAA')); no('empty', 'card_unknown', fn () => Card::redeem($a, ''));
    $c = Card::make(5, $cur, ['uses' => 2]); Card::redeem($g, $c->code); Card::redeem($a, $c->code); no('for two only', 'card_used', fn () => Card::redeem($p, $c->code));
    no('too old', 'card_old', fn () => Card::redeem($p, Card::make(5, $cur, ['expires_at' => now()->subMinute()])->code)); no('turned off', 'card_unknown', fn () => Card::redeem($p, Card::make(5, $cur, ['is_active' => false])->code)); no('more than the shop allows', 'card_full', fn () => Card::redeem($p, Card::make(499, $cur)->code));

    // Sold ones, and money back.
    $category = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]); $product = Product::create(['name' => 'Gift', 'slug' => 'g-'.Str::lower(Str::random(8)), 'category_id' => $category->id]); $plan = $product->plans()->create(['name' => 'x', 'type' => 'one-time']); Wallet::$settings['cards'] = [$product->id];
    $serve = function (User $u, float $price, array $w = []) use ($product, $plan, $cur) { $o = Order::create(['user_id' => $u->id, 'currency_code' => $cur]); return Service::withoutEvents(fn () => Service::create($w + ['order_id' => $o->id, 'product_id' => $product->id, 'plan_id' => $plan->id, 'user_id' => $u->id, 'currency_code' => $cur, 'price' => $price, 'quantity' => 1, 'status' => 'pending'])); };
    $b = $person(); $i = $bill($b, 15, Service::class, $serve($b, 15)->id, 2); ExtensionHelper::addPayment($i->id, null, 30); $cards = Card::where('user_id', $b->id)->get(); is('two cards for two', [15.0, 15.0], $cards->map(fn ($x) => (float) $x->amount)->all());
    event(new App\Events\Invoice\Paid($i->fresh())); is('not four', 2, Card::where('user_id', $b->id)->count()); is('told', 1, App\Models\Notification::where('user_id', $b->id)->where('title', 'Your gift card is ready')->count());
    is('points for the card', 300, Wallet::pointsOf($b)); $t = $i->transactions()->first(); $t->update(['refunded_amount' => 15]); is('half back: half the points', 150, Wallet::pointsOf($b)); is('cards still good', 2, Card::where('user_id', $b->id)->where('is_active', true)->count());
    $t->update(['fee' => 1]); is('another change takes nothing', 150, Wallet::pointsOf($b)); $t->update(['refunded_amount' => 30]); is('all back', 0, Wallet::pointsOf($b)); is('cards off', 0, Card::where('user_id', $b->id)->where('is_active', true)->count());
    $d = $person(); Bonus::query()->delete(); $mk([]); $i = $bill($d, 100); ExtensionHelper::addPayment($i->id, null, 100); is('110', 110.0, $has($d)); $i->transactions()->first()->update(['refunded_amount' => 100]); is('the bonus goes with the money', 100.0, $has($d));
    $e = $person(); $i = $bill($e, 100); ExtensionHelper::addPayment($i->id, null, 100); $x = $e->credits()->first(); $x->amount = 4; $x->save(); $i->transactions()->first()->update(['refunded_amount' => 100]); is('never below zero', 0.0, $has($e));

    // Credit that will not last.
    $f = $person(); $s = $serve($f, 12, ['status' => 'active', 'expires_at' => now()->addDays(3)]); Wallet::add($f, $cur, 20, 'welcome'); $count = fn () => App\Models\Notification::where('user_id', $f->id)->count(); Rewards::warn(); is('never used credit: no word', 0, $count());
    Wallet::$settings['points'] = []; $x = $f->credits()->first(); $x->amount = 13; $x->save(); Rewards::warn(); is('enough: no word', 0, $count()); $x->amount = 11; $x->save(); Rewards::warn(); Rewards::warn(); is('one word', 1, $count()); has('with both sums', '11', App\Models\Notification::where('user_id', $f->id)->first()->body);
    $s->expires_at = now()->addDays(4); $s->saveQuietly(); Rewards::warn(); is('again for the next end', 2, $count());

    // The page.
    Wallet::$settings['points'] = [$cur => 10.0];
    $c = Card::make(7, $cur); $t = Livewire::actingAs($g)->test(WalletPage::class); $t->set('code', $c->code)->call('redeem'); is('redeemed on the page', [37.0, ''], [$has($g), $t->get('code')]); $t->set('code', 'nope')->call('redeem'); is('says no', __('bxcredit::t.card_unknown'), $t->errors()->first('code'));
    foreach (range(1, 8) as $n) $t->set('code', 'nope')->call('redeem'); is('guessing ends', __('bxcredit::t.slow'), $t->errors()->first('code')); $c = Card::make(7, $cur); $t->set('code', $c->code)->call('redeem'); is('even with a right one', 37.0, $has($g)); RateLimiter::clear("bxcredit:$g->id");
    has('own code', $cards[0]->code, Livewire::actingAs($b)->test(WalletPage::class)->call('show', $cards[0]->id)->html());
    $t = Livewire::actingAs($g)->test(WalletPage::class); try { $t->call('show', $cards[0]->id); } catch (Throwable) {} is('codes of others', null, $t->get('open')); has('not in the page', $cards[0]->code, (string) $t->html(), false);
    Wallet::points($g, 200, 'earned'); $t = Livewire::actingAs($g)->test(WalletPage::class); $t->set('points', 200)->call('change'); is('changed on the page', 39.0, $has($g)); $t->set('points', -5)->call('change'); is('no minus', true, $t->errors()->has('points')); is('still', 39.0, $has($g));
    foreach (['ar', 'de', 'es', 'fr', 'zh'] as $l) { app()->setLocale($l); has("page in $l", 'bxcredit::t.', Livewire::actingAs($g)->test(WalletPage::class)->html(), false); } app()->setLocale('en');

    is('locked for guests', true, (function () use ($app) { Auth::logout(); return $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create(route('bxcredit.wallet')))->isRedirect(); })());
    $app->bind(App\Http\Middleware\ResolveUserSession::class, fn () => new class { public function handle($r, $next) { return $next($r); } });
    $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); } });
    Auth::login($g); $r = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create(route('bxcredit.wallet'))); $html = $r->getContent(); if ($r->exception ?? null) echo $r->exception->getMessage(), ' ', $r->exception->getFile(), ':', $r->exception->getLine(), "\n"; is('page', 200, $r->getStatusCode()); has('balance', '39.00', $html); has('in the menu', route('bxcredit.wallet'), $html);

    // The admin area.
    $role = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['*']]); $none = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['admin.orders.view']]); $boss = $person($role->id); $clerk = $person($none->id);
    filament()->setCurrentPanel(filament()->getPanel('admin')); Auth::login($clerk); is('closed without the right', [false, false, false], [CardResource::canViewAny(), BonusResource::canViewAny(), MoveResource::canViewAny()]); Auth::login($boss);
    foreach ([CardResource\Pages\ManageCards::class, BonusResource\Pages\ManageBonuses::class, MoveResource\Pages\ListMoves::class] as $k) is(class_basename($k), true, strlen(Livewire::test($k)->html()) > 500);
    is('nobody changes the history', [false, false], [$boss->can('update', $u), $boss->can('delete', $u)]); is('a used card stays', false, $boss->can('delete', Card::where('used', 1)->first()));
    $many = CardResource\Pages\ManageCards::codes(['count' => 50, 'amount' => 3, 'currency' => $cur, 'uses' => 1, 'until' => now()->addDay()->toDateString()]); is('fifty different', 50, count(array_unique($many)));
    $x = $g->credits()->first(); $x->amount = 100; $x->save(); $l = Move::where('user_id', $g->id)->latest('id')->first(); is('by hand, and by whom', ['by_hand', $boss->id, 61.0], [$l->kind, $l->by, (float) $l->amount]);
    $code = $bad ? 1 : 0;
} catch (Throwable $e) {
    echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1500)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($code);
