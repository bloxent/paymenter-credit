<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Exceptions\DisplayException;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;
use Paymenter\Extensions\Others\BloxentCredit\Presents;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet as Purse;

/** A present for somebody: a new one, or a gift card that was bought already. */
class Give extends Component
{
    public string $amount = '';

    /** A card of one's own instead of a new amount. */
    public string $card = '';

    public string $currency = '';

    public string $name = '';

    public string $email = '';

    public string $from = '';

    public string $message = '';

    public string $send_on = '';

    #[Locked]
    public int $shown = 10;

    public function mount(): void
    {
        $now = session('currency', config('settings.default_currency'));
        $this->currency = Presents::most($now) > 0 ? $now : (string) array_key_first(Purse::$settings['presents']);
        $this->amount = (string) ($this->choices()[1] ?? $this->choices()[0] ?? '');
        $this->from = mb_substr((string) Auth::user()->first_name, 0, 80);
    }

    /** @return list<float> */
    private function choices(): array
    {
        return array_values(array_filter([10.0, 25.0, 50.0, 100.0], fn (float $one): bool => $one <= Presents::most($this->currency)));
    }

    public function pick(string $amount): void
    {
        $this->amount = $amount;
        $this->card = '';
    }

    public function give()
    {
        $this->validate(Presents::rules() + ($this->card === '' ? ['amount' => 'required|numeric|min:1|max:'.Presents::most($this->currency)] : []),
            ['name.regex' => __('bxcredit::w.no_links'), 'from.regex' => __('bxcredit::w.no_links'), 'message.regex' => __('bxcredit::w.no_links')],
            ['name' => __('bxcredit::w.for_whom'), 'from' => __('bxcredit::w.from'), 'message' => __('bxcredit::w.message'), 'email' => __('bxcredit::w.email'), 'send_on' => __('bxcredit::w.day'), 'amount' => __('bxcredit::w.amount')]);
        $data = ['name' => $this->name, 'email' => $this->email ?: null, 'from' => $this->from, 'message' => $this->message ?: null, 'send_on' => $this->send_on ?: null];
        try {
            if ($this->card !== '') {
                Presents::send(Auth::user(), (int) $this->card, $data);
                $this->reset('name', 'email', 'message', 'send_on', 'card');
                $this->notify(__('bxcredit::w.present_made'));

                return null;
            }

            return $this->redirect(route('invoices.show', [Presents::buy(Auth::user(), $this->currency, (float) $this->amount, $data), 'pay' => true]), true);
        } catch (Refused $e) {
            $this->addError('amount', __('bxcredit::w.'.$e->getMessage()));
        } catch (DisplayException $e) {
            $this->addError('amount', $e->getMessage());
        }

        return null;
    }

    public function more(): void
    {
        $this->shown = min(200, $this->shown + 20);
    }

    public function render()
    {
        $all = Present::where('user_id', Auth::id())->with(['card', 'invoice'])->latest('id')->limit($this->shown + 1)->get();

        return view('bxcredit::give', [
            'can' => Purse::$settings['presents'] !== [], 'currencies' => array_keys(Purse::$settings['presents']), 'choices' => $this->choices(), 'most' => Presents::most($this->currency),
            'own' => Card::where(['user_id' => Auth::id(), 'kind' => 'credit', 'uses' => 1, 'used' => 0, 'is_active' => true])->whereNotIn('id', Present::whereNotNull('card_id')->select('card_id'))->latest('id')->limit(50)->get()->filter(fn (Card $one): bool => $one->state() === 'good'),
            'presents' => $all->take($this->shown), 'more' => $all->count() > $this->shown,
        ]);
    }
}
