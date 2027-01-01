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
use Paymenter\Extensions\Others\BloxentCredit\{BloxentCredit, Codes, Pots, PresentMail, Presents, Rates, Refused, Rewards, Wallet};
use Paymenter\Extensions\Others\BloxentCredit\Admin\Resources\{BonusResource, CardResource, GiftResource, MoveResource, PotResource, PresentResource};
use Paymenter\Extensions\Others\BloxentCredit\Livewire\{Give, PotPage, PresentPage, Together, Wallet as WalletPage};
use Paymenter\Extensions\Others\BloxentCredit\Models\{Bonus, Card, Gift, Move, Pot, Present};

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
    Mail::fake(); $own = ['credits_enabled' => true, 'credits_auto_use' => true, 'credits_maximum_credit' => 500, 'credits_minimum_deposit' => 1, 'credits_maximum_deposit' => 400]; $on = function () use (&$own) { config(['settings' => $own + collect(config('settings'))->all()]); }; $on();
    Bonus::query()->delete(); $cur = Currency::first()->code; $own['default_currency'] = $cur; $on();
    // Paymenter reads the settings of the shop again with every request: ours have to come after them.
    Illuminate\Support\Facades\Event::listen(Illuminate\Routing\Events\RouteMatched::class, $on);
    Illuminate\Support\Facades\Event::forget(App\Events\Order\Creating::class); Illuminate\Support\Facades\Queue::fake();
    if (! Route::has('bxcredit.wallet')) (new BloxentCredit([]))->boot();
    Route::getRoutes()->refreshNameLookups();
    Wallet::$settings = ['points' => [$cur => 10.0], 'worth' => [$cur => 100.0], 'welcome' => [$cur => 1.5], 'least' => 50, 'low' => 5, 'cards' => [], 'presents' => [], 'pots' => false];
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
    RateLimiter::clear('bxcredit:'.request()->ip());
    Wallet::$settings['points'] = [$cur => 10.0];
    $c = Card::make(7, $cur); $t = Livewire::actingAs($g)->test(WalletPage::class); $t->set('code', $c->code)->call('redeem'); is('redeemed on the page', [37.0, ''], [$has($g), $t->get('code')]); $t->set('code', 'nope')->call('redeem'); is('says no', __('bxcredit::t.card_unknown'), $t->errors()->first('code'));
    foreach (range(1, 8) as $n) $t->set('code', 'nope')->call('redeem'); is('guessing ends', __('bxcredit::t.slow'), $t->errors()->first('code')); $c = Card::make(7, $cur); $t->set('code', $c->code)->call('redeem'); is('even with a right one', 37.0, $has($g)); RateLimiter::clear("bxcredit:$g->id");
    has('own code', $cards[0]->code, Livewire::actingAs($b)->test(WalletPage::class)->call('show', $cards[0]->id)->html());
    $t = Livewire::actingAs($g)->test(WalletPage::class); try { $t->call('show', $cards[0]->id); } catch (Throwable) {} is('codes of others', null, $t->get('open')); has('not in the page', $cards[0]->code, (string) $t->html(), false);
    Wallet::points($g, 200, 'earned'); $t = Livewire::actingAs($g)->test(WalletPage::class); $t->set('points', 200)->call('change'); is('changed on the page', 39.0, $has($g)); $t->set('points', -5)->call('change'); is('no minus', true, $t->errors()->has('points')); is('still', 39.0, $has($g));
    foreach (['ar', 'de', 'es', 'fr', 'zh'] as $l) { app()->setLocale($l); has("page in $l", 'bxcredit::t.', Livewire::actingAs($g)->test(WalletPage::class)->html(), false); } app()->setLocale('en');

    $app->bind(App\Http\Middleware\ResolveUserSession::class, fn () => new class { public function handle($r, $next) { return $next($r); } });
    $app->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); } });
    // Codes for time, size and servers. Runs one after the other come from one address.
    RateLimiter::clear('bxcredit:'.request()->ip()); RateLimiter::clear('bxcredit:127.0.0.1');
    $mkp = function (string $name, float $price) use ($category, $cur) { $x = Product::create(['name' => $name, 'slug' => Str::slug($name).Str::lower(Str::random(6)), 'category_id' => $category->id]); $pl = $x->plans()->create(['name' => 'Month', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month']); $pl->prices()->create(['currency_code' => $cur, 'price' => $price]); return [$x, $pl]; };
    [$small, $sp] = $mkp('Small one', 5); [$large, $lp] = $mkp('Large one', 12); $small->upgrades()->attach($large->id); $h = $person();
    $own1 = $serve($h, 5, ['status' => 'active', 'product_id' => $small->id, 'plan_id' => $sp->id, 'expires_at' => now()->addDays(10)->startOfDay()]); $own2 = $serve($h, 5, ['status' => 'suspended', 'product_id' => $large->id, 'plan_id' => $lp->id, 'expires_at' => now()->subDays(4)->startOfDay()]);
    $code = Card::make(0, $cur, ['kind' => 'time', 'days' => 30]); is('what it is worth', '30 days', $code->worth()); no('for which', 'card_which', fn () => Card::redeem($h, $code->code)); is('asking costs nothing', 0, (int) $code->fresh()->used); no('not for others', 'card_not_this', fn () => Card::redeem($h, $code->code, $serve($g, 5, ['status' => 'active', 'product_id' => $small->id, 'plan_id' => $sp->id, 'expires_at' => now()->addDay()])->id)); is('still good', 0, (int) $code->fresh()->used);
    Card::redeem($h, $code->code, $own1->id); is('longer', now()->addDays(40)->toDateString(), $own1->fresh()->expires_at->toDateString()); is('no money', 0.0, $has($h)); is('in the history', ['time', '30 days, '.$own1->fresh()->label, ''], [($l = Move::where('user_id', $h->id)->latest('id')->first())->kind, $l->note, $l->said()]); no('once', 'card_yours', fn () => Card::redeem($h, $code->code, $own1->id));
    Card::redeem($h, Card::make(0, $cur, ['kind' => 'time', 'days' => 7])->code, $own2->id); is('a sleeping one wakes, from today', ['active', now()->addDays(7)->toDateString()], [$own2->fresh()->status, $own2->fresh()->expires_at->toDateString()]);
    no('only for some products', 'card_nothing', fn () => Card::redeem($h, Card::make(0, $cur, ['kind' => 'time', 'days' => 7, 'products' => [$product->id]])->code, $own1->id)); $none1 = $person(); no('nothing there', 'card_nothing', fn () => Card::redeem($none1, Card::make(0, $cur, ['kind' => 'time', 'days' => 7])->code));
    $code = Card::make(0, $cur, ['kind' => 'size', 'product_id' => $large->id, 'same_price' => true]); is('only what can grow', [$own1->id], Codes::fitting($h, $code)->pluck('id')->all()); Card::redeem($h, $code->code, $own1->id); is('larger for the old price', [$large->id, $lp->id, 5.0], [(int) $own1->fresh()->product_id, (int) $own1->fresh()->plan_id, (float) $own1->fresh()->price]); no('not twice', 'card_nothing', fn () => Card::redeem($h, Card::make(0, $cur, ['kind' => 'size', 'product_id' => $large->id])->code, $own1->id));
    $own3 = $serve($h, 5, ['status' => 'active', 'product_id' => $small->id, 'plan_id' => $sp->id, 'expires_at' => now()->addDays(10)->startOfDay()]); $i = $bill($h, 5, Service::class, $own3->id); Card::redeem($h, Card::make(0, $cur, ['kind' => 'size', 'product_id' => $large->id])->code, $own3->id); is('or for the new one, in the open bill too', [12.0, 12.0], [(float) $own3->fresh()->price, (float) $i->items()->first()->price]);
    $code = Card::make(0, $cur, ['kind' => 'service', 'product_id' => $small->id, 'plan_id' => $sp->id, 'days' => 14, 'uses' => 5]); is('worth', 'Small one, 14 days', $code->worth()); Card::redeem($none1, $code->code); $s1 = Service::where('user_id', $none1->id)->first(); is('a server', ['active', now()->addDays(14)->toDateString(), 5.0], [$s1->status, $s1->expires_at->toDateString(), (float) $s1->price]); is('no bill', 0, Invoice::where('user_id', $none1->id)->count());
    $small->update(['stock' => 0]); no('sold out', 'card_sold', fn () => Card::redeem($p, $code->code)); is('the code stays', 1, (int) $code->fresh()->used); $small->update(['stock' => 3]); Card::redeem($p, $code->code); is('one less', 2, (int) $small->fresh()->stock);
    $t = Livewire::actingAs($h)->test(WalletPage::class)->set('code', ($code = Card::make(0, $cur, ['kind' => 'time', 'days' => 3]))->code)->call('redeem'); is('the page asks', [true, true], [$t->get('asks'), str_contains($t->html(), __('bxcredit::w.for_which'))]); $t->call('redeem'); is('until somebody chooses', true, $t->errors()->has('service')); $t->set('service', (string) $own2->id)->call('redeem'); is('done on the page', [1, now()->addDays(10)->toDateString(), false], [(int) $code->fresh()->used, $own2->fresh()->expires_at->toDateString(), $t->get('asks')]);

    // Presents.
    Mail::fake(); $sent = fn () => Mail::sent(PresentMail::class)->count(); $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create('/')); $giver = $person(); $data = ['name' => 'Nora', 'from' => 'Tim', 'message' => "Happy birthday!\n<b>x</b>", 'email' => 'nora@example.com', 'send_on' => null]; no('not wanted', 'present_amount', fn () => Presents::buy($giver, $cur, 10, $data)); Wallet::$settings['presents'] = [$cur => 50.0]; no('too much', 'present_amount', fn () => Presents::buy($giver, $cur, 51, $data)); no('too little', 'present_amount', fn () => Presents::buy($giver, $cur, 0.5, $data));
    foreach (['name' => 'see evil.com', 'from' => 'http://x', 'message' => "a\nwww.x", 'email' => 'x', 'send_on' => now()->subDay()->toDateString()] as $key => $bad1) { try { Presents::buy($giver, $cur, 10, [$key => $bad1] + $data); is("no $key like this", 'refused', 'taken'); } catch (Illuminate\Validation\ValidationException $x) { is("no $key like this", [$key], array_keys($x->errors())); } }
    $i = Presents::buy($giver, $cur, 20, $data); $one = Present::where('user_id', $giver->id)->first(); is('a bill first', ['pending', 20.0, null, 'unpaid'], [$i->status, (float) $i->items()->first()->price, $one->card_id, $one->state()]); is('no page yet', 404, $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($one->url()))->getStatusCode()); is('no mail', 0, $sent());
    ExtensionHelper::addPayment($i->id, null, 20); $one->refresh(); is('paid: a card, sent', ['good', 20.0, 'sent'], [$one->card->state(), (float) $one->card->amount, $one->state()]); is('one letter', [1, true], [$sent(), Mail::sent(PresentMail::class)->first()->hasTo('nora@example.com')]); event(new App\Events\Invoice\Paid($i->fresh())); is('one card', 1, Card::where('user_id', $giver->id)->count()); is('credit of the giver', 0.0, $has($giver));
    $html = (new PresentMail($one))->render(); has('leads to the page', $one->url(), $html); has('no code in the letter', $one->card->code, $html, false); has('words are words', '<b>x</b>', $html, false); has('words', 'Happy birthday!', $html);
    Auth::logout(); $t = Livewire::test(PresentPage::class, ['token' => $one->token]); has('the code waits', $one->card->code, $t->html(), false); has('for whom', 'Nora', $t->html()); $t->call('show'); has('opened', $one->card->code, $t->html()); is('seen', true, $one->fresh()->seen_at !== null); $nora = $person(); Auth::login($nora); request()->query->set('present', $one->token); $t = Livewire::withQueryParams(['present' => $one->token])->actingAs($nora)->test(WalletPage::class); is('filled in', $one->card->code, $t->get('code')); $t->call('redeem'); is('used', [20.0, 'used'], [$has($nora), $one->fresh()->state()]);
    $i = Presents::buy($giver, $cur, 20, ['send_on' => now()->addDays(3)->toDateString()] + $data); ExtensionHelper::addPayment($i->id, null, 20); $two = Present::where('user_id', $giver->id)->latest('id')->first(); is('waits for its day', ['waits', 0], [$two->state(), Presents::due()]); Auth::logout(); is('closed until then', 404, $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($two->url()))->getStatusCode()); $two->update(['send_on' => now()->toDateString()]); is('on the day', [1, 0], [Presents::due(), Presents::due()]); is('two letters', 2, $sent());
    $i->transactions()->first()->update(['refunded_amount' => 20]); is('money back: off', 'off', $two->fresh()->state()); $mine = Card::make(8, $cur, ['user_id' => $giver->id]); Presents::send($giver, $mine->id, ['email' => null] + $data); is('a card passed on', 'ready', Present::latest('id')->first()->state()); no('not twice', 'present_card', fn () => Presents::send($giver, $mine->id, $data)); no('not of others', 'present_card', fn () => Presents::send($nora, $mine->id, $data)); foreach (range(1, 5) as $n) Presents::buy($giver, $cur, 1, $data); no('not endless', 'present_many', fn () => Presents::buy($giver, $cur, 1, $data));
    $mine = Card::make(9, $cur, ['user_id' => $giver->id]); Auth::login($giver); $t = Livewire::actingAs($giver)->test(Give::class); has('own card offered', $mine->tail, $t->html()); $t->set('card', (string) $mine->id)->call('give'); is('needs a name', true, $t->errors()->has('name')); $t->set('name', 'Ali')->call('give'); is('passed on here', 'Ali', Present::where('card_id', $mine->id)->value('name')); $t = Livewire::actingAs($nora)->test(Give::class)->call('pick', '25')->set('name', 'Mo')->call('give'); is('to the bill', true, str_contains((string) ($t->effects['redirect'] ?? ''), '/invoices/')); foreach (['evil.com now' => true, 'I love you. Me too' => false, 'x://y' => true, "two\nlines" => false] as $text => $no) is("words: $text", $no, ! preg_match(Presents::PLAIN, $text));

    // Paying together.
    $shop = Pot::create(['title' => 'New Machines!', 'slug' => '', 'currency_code' => $cur, 'goal' => 100, 'amounts' => ['3', '7'], 'in_menu' => true]); is('address from the title', 1, preg_match('/^new-machines-[a-z0-9]{5}$/', $shop->slug)); is('amounts', [3.0, 7.0], $shop->choices()); $helper = $person(); $i = Pots::give($helper, $shop, 30, 'Lea', 'Go on'); is('nothing yet', 0.0, $shop->collected()); is('thinking again: the same bill', [$i->id, 40.0], [($i = Pots::give($helper, $shop, 40, 'Lea', 'Go on'))->id, (float) $i->items()->first()->price]); ExtensionHelper::addPayment($i->id, null, 40); is('there', [40.0, 40], [$shop->collected(), $shop->part()]); is('no credit for anybody', 0.0, $has($helper));
    event(new App\Events\Invoice\Paid($i->fresh())); is('once', 40.0, $shop->collected()); $i->transactions()->first()->update(['refunded_amount' => 10]); is('a part back', 30.0, $shop->collected()); no('too much', 'pot_amount', fn () => Pots::give($helper, $shop, 401, null, null)); Gift::first()->update(['paid_at' => now()->subMonths(2)]); $shop->update(['monthly' => true]); is('a new month', 0.0, $shop->collected()); $shop->update(['ends_at' => now()->subMinute()]); no('over', 'pot_closed', fn () => Pots::give($helper, $shop, 5, null, null)); $shop->update(['ends_at' => null]);
    no('customers not unless wanted', 'pot_closed', fn () => Pots::open($h, $own1->id)); Wallet::$settings['pots'] = true; no('not for a service of others', 'pot_closed', fn () => Pots::open($nora, $own1->id)); $pot = Pots::open($h, $own1->id); is('one each', $pot->id, Pots::open($h, $own1->id)->id); is('goal is the price', [5.0, true], [(float) $pot->goal, $pot->monthly]); no('not for oneself', 'pot_yours', fn () => Pots::give($h, $pot, 5, null, null)); $before = $has($h);
    $i = Pots::give($helper, $pot, 15, null, 'For the server'); ExtensionHelper::addPayment($i->id, null, 15); is('becomes credit', $before + 15, $has($h)); is('why', ['pot', null, __('bxcredit::w.somebody')], [($l = Move::where('user_id', $h->id)->latest('id')->first())->kind, $l->invoice_id, $l->note]); is('told', 1, App\Models\Notification::where('user_id', $h->id)->where('title', 'Somebody helped you')->count()); is('more than the goal is full', 100, $pot->part()); $i->transactions()->first()->update(['refunded_amount' => 5]); $i->transactions()->first()->update(['refunded_amount' => 15]); is('and back', [$before, 0.0], [$has($h), $pot->collected()]);
    Auth::logout(); $t = Livewire::test(PotPage::class, ['slug' => $pot->slug]); $t->set('amount', '12')->set('name', 'Guest')->call('give'); is('guests sign in', true, str_contains((string) $t->effects['redirect'], '/login')); is('their words are kept', 'Guest', session("bxcredit.pot.$pot->id")['name']); Auth::login($helper); $t = Livewire::test(PotPage::class, ['slug' => $pot->slug]); is('and there again', ['12', 'Guest'], [$t->get('amount'), $t->get('name')]); $t->call('give'); is('to the bill', true, str_contains((string) $t->effects['redirect'], '/invoices/')); $t->set('message', 'see x.com')->call('give'); is('no addresses', true, $t->errors()->has('message'));
    $t = Livewire::actingAs($h)->test(Together::class)->call('change', $pot->id)->set('title', 'Our world')->set('text', '<script>1</script> Hi')->set('goal', '20')->call('save'); is('changed', ['Our world', 20.0], [$pot->fresh()->title, (float) $pot->fresh()->goal]); has('words are words', '<script>1', Livewire::test(PotPage::class, ['slug' => $pot->slug])->html(), false); foreach (['change', 'turn'] as $do) { try { Livewire::actingAs($nora)->test(Together::class)->call($do, $pot->id); } catch (Throwable) {} } is('others change nothing', true, $pot->fresh()->is_on); $gift = Gift::where('pot_id', $pot->id)->first(); try { Livewire::actingAs($nora)->test(Together::class)->call('conceal', $gift->id); } catch (Throwable) {} is('nor hide words', false, $gift->fresh()->is_hidden); Livewire::actingAs($h)->test(Together::class)->call('conceal', $gift->id)->call('turn', $pot->id); is('the owner does', [true, false], [$gift->fresh()->is_hidden, $pot->fresh()->is_on]); $pot->update(['is_on' => true, 'is_blocked' => true]); is('blocked', false, $pot->fresh()->isOpen()); $pot->update(['is_blocked' => false]); Service::withoutEvents(fn () => $own1->forceFill(['user_id' => $nora->id])->save()); is('a service that moved', false, $pot->fresh()->isOpen()); is('its new owner gets a page', true, Pots::open($nora, $own1->id)->id !== $pot->id);
    foreach (['ar', 'de', 'es', 'fr', 'ru', 'zh', 'en'] as $l) { app()->setLocale($l); Auth::login($h); has("new words in $l", 'bxcredit::', Livewire::withQueryParams(['at' => 'give'])->actingAs($h)->test(WalletPage::class)->html().Livewire::withQueryParams(['at' => 'together'])->actingAs($h)->test(WalletPage::class)->html().Livewire::test(Together::class)->html().Livewire::actingAs($giver)->test(Give::class)->html().Livewire::test(PotPage::class, ['slug' => $shop->slug])->html().Livewire::test(PresentPage::class, ['token' => $one->token])->html(), false); }
    has('in the file of a person', 'Nora', json_encode(Illuminate\Support\Facades\Event::dispatch('bxguard.data', [$giver]))); Illuminate\Support\Facades\Event::dispatch('bxguard.forget', [$giver]); is('and gone', 0, Present::where('user_id', $giver->id)->where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('message'))->count());

    is('locked for guests', true, (function () use ($app) { Auth::logout(); return $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create(route('bxcredit.wallet')))->isRedirect(); })());
    Auth::login($g); $r = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create(route('bxcredit.wallet'))); $html = $r->getContent(); if ($r->exception ?? null) echo $r->exception->getMessage(), ' ', $r->exception->getFile(), ':', $r->exception->getLine(), "\n"; is('page', 200, $r->getStatusCode()); has('balance', '39.00', $html); has('in the menu', route('bxcredit.wallet'), $html);

    foreach ([[$shop->url(), null], [$one->url(), 'noindex'], [Pot::where('user_id', $nora->id)->first()->url(), 'noindex']] as $n => [$u1, $robots]) { $r = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle(Request::create($u1)); is("page $n", [200, $robots], [$r->getStatusCode(), $r->headers->get('X-Robots-Tag')]); } has('in the menu of the shop', $shop->slug, json_encode(Illuminate\Support\Facades\Event::dispatch('navigation')));

    // The admin area.
    $role = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['*']]); $none = Role::create(['name' => 'T'.Str::random(5), 'permissions' => ['admin.orders.view']]); $boss = $person($role->id); $clerk = $person($none->id);
    filament()->setCurrentPanel(filament()->getPanel('admin')); Auth::login($clerk); is('closed without the right', [false, false, false], [CardResource::canViewAny(), BonusResource::canViewAny(), MoveResource::canViewAny()]); Auth::login($boss);
    foreach ([CardResource\Pages\ManageCards::class, BonusResource\Pages\ManageBonuses::class, MoveResource\Pages\ListMoves::class] as $k) is(class_basename($k), true, strlen(Livewire::test($k)->html()) > 500);
    is('nobody changes the history', [false, false], [$boss->can('update', $u), $boss->can('delete', $u)]); is('a used card stays', false, $boss->can('delete', Card::where('used', 1)->first()));
    $many = CardResource\Pages\ManageCards::codes(['count' => 50, 'amount' => 3, 'currency' => $cur, 'uses' => 1, 'until' => now()->addDay()->toDateString()]); is('fifty different', 50, count(array_unique($many)));
    $x = $g->credits()->first(); $x->amount = 100; $x->save(); $l = Move::where('user_id', $g->id)->latest('id')->first(); is('by hand, and by whom', ['by_hand', $boss->id, 61.0], [$l->kind, $l->by, (float) $l->amount]);
    foreach ([PresentResource\Pages\ManagePresents::class, PotResource\Pages\ManagePots::class, GiftResource\Pages\ManageGifts::class] as $k) is(class_basename($k), true, strlen(Livewire::test($k)->html()) > 500); $make = function (array $with) { $x = Livewire::test(CardResource\Pages\ManageCards::class)->mountAction('make'); foreach ($with as $key => $v) $x->set("mountedActions.0.data.$key", $v); return array_keys($x->callMountedAction()->errors()->toArray()); };
    foreach ([['kind' => 'time', 'days' => 9], ['kind' => 'size', 'product_id' => $large->id], ['kind' => 'service', 'product_id' => $small->id, 'plan_id' => $sp->id, 'days' => 5], ['kind' => 'credit', 'amount' => 4]] as $with) { is("makes {$with['kind']}", [], $make($with)); is("it is {$with['kind']}", $with['kind'], Card::latest('id')->first()->kind); } is('a product is needed', true, $make(['kind' => 'size']) !== []); is('a new page', [], (function () { $x = Livewire::test(PotResource\Pages\ManagePots::class)->mountAction('create'); foreach (['title' => 'Film night', 'amounts' => ['5', '9']] as $k => $v) $x->set("mountedActions.0.data.$k", $v); return array_keys($x->callMountedAction()->errors()->toArray()); })()); is('with its amounts', [5.0, 9.0], Pot::firstWhere('title', 'Film night')?->choices()); Livewire::test(PotResource\Pages\ManagePots::class)->mountTableAction('block', $pot)->callMountedAction(); is('blocked from here', true, $pot->fresh()->is_blocked);
    $code = $bad ? 1 : 0;
} catch (Throwable $e) {
    echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1500)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($code);
