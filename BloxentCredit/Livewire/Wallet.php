<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Attributes\DisabledIf;
use App\Exceptions\DisplayException;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\BloxentCredit\Codes;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet as Purse;

#[DisabledIf('credits_enabled', reverse: true)]
class Wallet extends Component
{
    public string $code = '';

    public ?int $points = null;

    public string $currency = '';

    /** What is open: the wallet, a present for somebody, or paying together. */
    #[Url(except: '')]
    public string $at = '';

    /** The service a code is for, when it asks for one. */
    public string $service = '';

    #[Locked]
    public bool $asks = false;

    #[Locked]
    public int $shown = 15;

    /** The card whose code is shown. */
    #[Locked]
    public ?int $open = null;

    public function mount(): void
    {
        $now = session('currency', config('settings.default_currency'));
        $this->currency = isset(Purse::$settings['worth'][$now]) ? $now : (string) array_key_first(Purse::$settings['worth']);
        $this->points = Purse::pointsOf(Auth::user());
        // Somebody who comes from the page of a present does not type its code.
        $token = request()->query('present');
        if (is_string($token) && strlen($token) === 40 && ($present = Present::with('card')->firstWhere('token', $token)) && $present->isDue() && $present->card?->state() === 'good') {
            $this->code = (string) $present->card->code;
        }
        if (! in_array($this->at, $this->places(), true)) {
            $this->at = '';
        }
    }

    /** @return list<string> */
    private function places(): array
    {
        return array_values(array_filter(['', Purse::$settings['presents'] || Card::where(['user_id' => Auth::id(), 'kind' => 'credit'])->exists() ? 'give' : null, Purse::$settings['pots'] ? 'together' : null], fn (?string $one): bool => $one !== null));
    }

    public function go(string $at): void
    {
        $this->at = in_array($at, $this->places(), true) ? $at : '';
    }

    public function updatedCode(): void
    {
        $this->asks = false;
        $this->service = '';
    }

    public function redeem(): void
    {
        $this->validate(['code' => 'required|string|max:60'], attributes: ['code' => __('bxcredit::t.code')]);
        // Guessing must be hopeless: few tries for a person, and for an address.
        foreach (['bxcredit:'.Auth::id() => 8, 'bxcredit:'.request()->ip() => 30] as $key => $tries) {
            if (! RateLimiter::attempt($key, $tries, fn (): bool => true, 900)) {
                $this->addError('code', __('bxcredit::t.slow'));

                return;
            }
        }
        try {
            $card = Card::redeem(Auth::user(), $this->code, $this->asks ? (int) $this->service : null);
        } catch (Refused $e) {
            if ($e->getMessage() === 'card_which') {
                // The code is right; what is left is to say for what.
                $this->asks ? $this->addError('service', __('bxcredit::w.card_which')) : RateLimiter::clear('bxcredit:'.Auth::id());
                $this->asks = true;

                return;
            }
            $key = $e->getMessage();
            $this->addError('code', __((Lang::has("bxcredit::w.$key") ? 'bxcredit::w.' : 'bxcredit::t.').$key));

            return;
        } catch (DisplayException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        RateLimiter::clear('bxcredit:'.Auth::id());
        $this->reset('code', 'service', 'asks');
        $this->notify($card->kind === 'credit' ? __('bxcredit::t.added', ['amount' => $card->worth()]) : __('bxcredit::w.done_code', ['what' => $card->worth()]));
    }

    public function change(): void
    {
        $this->validate(['points' => 'required|integer|min:1|max:1000000000', 'currency' => 'required|string|size:3'], attributes: ['points' => __('bxcredit::t.points')]);
        try {
            $amount = Purse::change(Auth::user(), (int) $this->points, $this->currency);
        } catch (Refused $e) {
            $this->addError('points', __('bxcredit::t.'.$e->getMessage(), ['least' => Purse::$settings['least']]));

            return;
        }
        $this->points = Purse::pointsOf(Auth::user());
        $this->notify(__('bxcredit::t.added', ['amount' => (string) new \App\Classes\Price(['price' => $amount, 'currency' => \App\Models\Currency::find($this->currency)])]));
    }

    public function show(int $id): void
    {
        $this->open = $this->open === $id ? null : Card::where('user_id', Auth::id())->findOrFail($id)->id;
    }

    public function more(): void
    {
        $this->shown = min(500, $this->shown + 25);
    }

    public function render()
    {
        $user = Auth::user();
        $moves = Move::where('user_id', $user->id)->with(['currency', 'invoice'])->latest('id')->limit($this->shown + 1)->get();
        $code = session('currency', config('settings.default_currency'));

        try {
            $fits = $this->asks ? Codes::fitting($user, Card::look($user, $this->code)) : collect();
        } catch (Refused) {
            $fits = collect();
        }

        return view('bxcredit::wallet', [
            'places' => $this->places(), 'fits' => $fits,
            'credits' => $user->credits()->with('currency')->get()->filter(fn ($one): bool => (float) $one->amount != 0.0), 'mine' => Purse::pointsOf($user), 'worth' => Purse::$settings['worth'], 'collects' => Purse::$settings['points'] !== [], 'least' => Purse::$settings['least'],
            'bonuses' => Bonus::open($user, $code), 'money' => \App\Models\Currency::find($code), 'cards' => Card::where('user_id', $user->id)->with('currency')->latest('id')->limit(100)->get(),
            'moves' => $moves->take($this->shown), 'more' => $moves->count() > $this->shown,
        ])->layoutData(['title' => __('bxcredit::t.wallet'), 'sidebar' => true]);
    }
}
