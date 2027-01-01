<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Exceptions\DisplayException;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentCredit\Models\Pot;
use Paymenter\Extensions\Others\BloxentCredit\Pots;
use Paymenter\Extensions\Others\BloxentCredit\Presents;
use Paymenter\Extensions\Others\BloxentCredit\Refused;

/** Where people pay together. Anybody may look, whoever gives needs an account, for the invoice. */
class PotPage extends Component
{
    #[Locked]
    public int $pot;

    public string $amount = '';

    public string $name = '';

    public string $message = '';

    public bool $quiet = false;

    #[Locked]
    public int $shown = 12;

    public function mount(string $slug): void
    {
        $one = Pot::with('service')->firstWhere('slug', strtolower($slug));
        abort_unless($one && ($one->isOpen() || Auth::id() !== null && $one->user_id === Auth::id()), 404);
        $this->pot = $one->id;
        $kept = session()->pull("bxcredit.pot.$one->id", []);
        $this->amount = (string) ($kept['amount'] ?? $one->choices()[min(1, count($one->choices()) - 1)]);
        $this->name = (string) ($kept['name'] ?? mb_substr((string) Auth::user()?->first_name, 0, 80));
        $this->message = (string) ($kept['message'] ?? '');
        $this->quiet = (bool) ($kept['quiet'] ?? false);
    }

    public function pick(string $amount): void
    {
        $this->amount = $amount;
    }

    public function give()
    {
        [$least, $most] = Pots::limits();
        $plain = 'regex:'.Presents::PLAIN;
        $this->validate(['amount' => "required|numeric|min:$least|max:$most", 'name' => ['nullable', 'string', 'max:80', $plain], 'message' => ['nullable', 'string', 'max:300', $plain]],
            ['name.regex' => __('bxcredit::w.no_links'), 'message.regex' => __('bxcredit::w.no_links')], ['amount' => __('bxcredit::w.amount'), 'name' => __('bxcredit::w.your_name'), 'message' => __('bxcredit::w.message')]);
        $one = Pot::with('service')->findOrFail($this->pot);
        if (! Auth::check()) {
            session(["bxcredit.pot.$one->id" => $this->only(['amount', 'name', 'message', 'quiet']), 'url.intended' => $one->url()]);

            return $this->redirect(route('login'));
        }
        try {
            return $this->redirect(route('invoices.show', [Pots::give(Auth::user(), $one, (float) $this->amount, $this->quiet ? null : $this->name, $this->message), 'pay' => true]), true);
        } catch (Refused $e) {
            $this->addError('amount', __('bxcredit::w.'.$e->getMessage()));
        } catch (DisplayException $e) {
            $this->addError('amount', $e->getMessage());
        }

        return null;
    }

    public function more(): void
    {
        $this->shown = min(200, $this->shown + 24);
    }

    public function render()
    {
        $one = Pot::with(['currency', 'service.product', 'user'])->findOrFail($this->pot);
        $gifts = $one->gifts()->whereNotNull('paid_at')->whereColumn('back', '<', 'amount')->latest('paid_at')->limit($this->shown + 1)->get();

        return view('bxcredit::pot', ['one' => $one, 'got' => $one->collected(), 'people' => $one->gifts()->whereNotNull('paid_at')->whereColumn('back', '<', 'amount')->distinct()->count('user_id'), 'gifts' => $gifts->take($this->shown), 'more' => $gifts->count() > $this->shown])
            ->layoutData(['title' => $one->title]);
    }
}
