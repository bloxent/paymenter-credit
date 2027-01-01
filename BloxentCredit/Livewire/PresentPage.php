<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;

/** The page behind the address in the letter. */
class PresentPage extends Component
{
    #[Locked]
    public int $id;

    #[Locked]
    public bool $open = false;

    public function mount(string $token): void
    {
        $one = Present::with('card')->firstWhere('token', $token);
        // Before the day only the giver sees it.
        abort_unless($one?->card && ($one->isDue() || Auth::id() !== null && Auth::id() === $one->user_id), 404);
        $this->id = $one->id;
    }

    public function show(): void
    {
        $one = Present::find($this->id);
        $this->open = true;
        if ($one && ! $one->seen_at && Auth::id() !== $one->user_id) {
            $one->update(['seen_at' => now()]);
        }
    }

    public function render()
    {
        return view('bxcredit::present', ['one' => Present::with('card')->findOrFail($this->id)])->layoutData(['title' => __('bxcredit::w.present')]);
    }
}
