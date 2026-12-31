<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet as Purse;

#[DisabledIf('credits_enabled', reverse: true)]
class Wallet extends Component
{
    public string $code = '';

    public ?int $points = null;

    public string $currency = '';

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
            $card = Card::redeem(Auth::user(), $this->code);
        } catch (Refused $e) {
            $this->addError('code', __('bxcredit::t.'.$e->getMessage()));

            return;
        }
        RateLimiter::clear('bxcredit:'.Auth::id());
        $this->reset('code');
        $this->notify(__('bxcredit::t.added', ['amount' => (string) new \App\Classes\Price(['price' => $card->amount, 'currency' => $card->currency])]));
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

        return view('bxcredit::wallet', [
            'credits' => $user->credits()->with('currency')->get()->filter(fn ($one): bool => (float) $one->amount != 0.0), 'mine' => Purse::pointsOf($user), 'worth' => Purse::$settings['worth'], 'collects' => Purse::$settings['points'] !== [], 'least' => Purse::$settings['least'],
            'bonuses' => Bonus::open($user, $code), 'money' => \App\Models\Currency::find($code), 'cards' => Card::where('user_id', $user->id)->with('currency')->latest('id')->limit(100)->get(),
            'moves' => $moves->take($this->shown), 'more' => $moves->count() > $this->shown,
        ])->layoutData(['title' => __('bxcredit::t.wallet'), 'sidebar' => true]);
    }
}
