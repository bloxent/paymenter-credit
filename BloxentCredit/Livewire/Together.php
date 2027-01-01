<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Livewire\Component;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentCredit\Models\Gift;
use Paymenter\Extensions\Others\BloxentCredit\Models\Pot;
use Paymenter\Extensions\Others\BloxentCredit\Pots;
use Paymenter\Extensions\Others\BloxentCredit\Presents;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet as Purse;

/** A customer's own pages: friends pay for the server too. */
class Together extends Component
{
    public string $service = '';

    #[Locked]
    public ?int $edit = null;

    public string $title = '';

    public string $text = '';

    public string $goal = '';

    public bool $monthly = false;

    /** A page of one's own, or nothing. */
    private function mine(?int $id): Pot
    {
        abort_unless(Purse::$settings['pots'], 404);

        return Pot::where('user_id', Auth::id())->findOrFail($id);
    }

    public function open(): void
    {
        try {
            $this->change(Pots::open(Auth::user(), (int) $this->service)->id);
        } catch (Refused $e) {
            $this->addError('service', __('bxcredit::w.'.$e->getMessage()));
        }
        $this->service = '';
    }

    public function change(int $id): void
    {
        $one = $this->mine($id);
        $this->edit = $one->id;
        $this->fill(['title' => $one->title, 'text' => (string) $one->text, 'goal' => $one->goal === null ? '' : (string) (float) $one->goal, 'monthly' => $one->monthly]);
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $one = $this->mine($this->edit);
        $plain = 'regex:'.Presents::PLAIN;
        $this->validate(['title' => ['required', 'string', 'max:120', $plain], 'text' => ['nullable', 'string', 'max:2000', $plain], 'goal' => 'nullable|numeric|min:1|max:1000000'],
            ['title.regex' => __('bxcredit::w.no_links'), 'text.regex' => __('bxcredit::w.no_links')], ['title' => __('bxcredit::w.title'), 'text' => __('bxcredit::w.text'), 'goal' => __('bxcredit::w.goal')]);
        $one->update(['title' => trim($this->title), 'text' => trim($this->text) ?: null, 'goal' => $this->goal === '' ? null : round((float) $this->goal, 2), 'monthly' => $this->monthly]);
        $this->edit = null;
        $this->notify(__('bxcredit::w.saved'));
    }

    public function shut(): void
    {
        $this->edit = null;
    }

    public function turn(int $id): void
    {
        $one = $this->mine($id);
        $one->update(['is_on' => ! $one->is_on]);
    }

    /** Words nobody wants on the page go, the money stays. */
    public function conceal(int $gift): void
    {
        abort_unless(Purse::$settings['pots'], 404);
        $one = Gift::whereHas('pot', fn ($query) => $query->where('user_id', Auth::id()))->findOrFail($gift);
        $one->update(['is_hidden' => ! $one->is_hidden]);
    }

    public function render()
    {
        $pots = Pot::where('user_id', Auth::id())->with(['service', 'currency', 'gifts' => fn ($query) => $query->whereNotNull('paid_at')->latest('paid_at')->limit(20)])->latest('id')->get();

        return view('bxcredit::together', ['pots' => $pots, 'services' => Service::where('user_id', Auth::id())->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])->where('price', '>', 0)->whereNotIn('id', $pots->pluck('service_id')->filter())->with('product')->get()]);
    }
}
