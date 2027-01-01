<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Helpers\NotificationHelper;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentCredit\Models\Gift;
use Paymenter\Extensions\Others\BloxentCredit\Models\Pot;

/** Paying together. What is given for the server of a customer becomes their credit, never money. */
class Pots
{
    /** @return array{0: float, 1: float} */
    public static function limits(): array
    {
        return [max(1, (float) config('settings.credits_minimum_deposit', 1)), max(1, (float) (config('settings.credits_maximum_deposit') ?: 1000))];
    }

    public static function give(User $user, Pot $pot, float $amount, ?string $name, ?string $message): Invoice
    {
        $amount = round($amount, 2);
        [$least, $most] = self::limits();
        if (! $pot->isOpen()) {
            throw new Refused('pot_closed');
        }
        if ($pot->user_id === $user->id) {
            throw new Refused('pot_yours');
        }
        if ($amount < $least || $amount > $most) {
            throw new Refused('pot_amount');
        }
        $data = Validator::make(['name' => trim((string) $name) ?: null, 'message' => trim((string) $message) ?: null], ['name' => ['nullable', 'string', 'max:80', 'regex:'.Presents::PLAIN], 'message' => ['nullable', 'string', 'max:300', 'regex:'.Presents::PLAIN]])->validate();

        return Wallet::hold($user, function () use ($user, $pot, $amount, $data): Invoice {
            // Somebody who thinks again pays one invoice, not two.
            $there = Gift::where(['pot_id' => $pot->id, 'user_id' => $user->id])->whereNull('paid_at')->latest('id')->first();
            $invoice = $there?->invoice;
            if ($invoice?->status === Invoice::STATUS_PENDING && ! $invoice->transactions()->exists()) {
                $there->update($data + ['amount' => $amount]);
                $invoice->items()->where(['reference_type' => Gift::class, 'reference_id' => $there->id])->first()?->update(['price' => $amount]);

                return $invoice->refresh();
            }
            $one = Gift::create($data + ['pot_id' => $pot->id, 'user_id' => $user->id, 'amount' => $amount]);
            $invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $pot->currency_code, 'due_at' => now()->addDays(7), 'status' => Invoice::STATUS_PENDING]);
            $invoice->items()->create(['reference_type' => Gift::class, 'reference_id' => $one->id, 'price' => $amount, 'quantity' => 1, 'description' => Str::limit(__('bxcredit::w.item_pot', ['title' => $pot->title]), 190)]);
            $one->update(['invoice_id' => $invoice->id]);

            return $invoice->refresh();
        });
    }

    public static function paid(Invoice $invoice): void
    {
        foreach ($invoice->items->where('reference_type', Gift::class) as $item) {
            // Counts what was paid, whatever the page said before.
            if (! Gift::whereKey($item->reference_id)->where('invoice_id', $invoice->id)->whereNull('paid_at')->update(['paid_at' => now(), 'amount' => $item->price])) {
                continue;
            }
            $one = Gift::with('pot.user')->find($item->reference_id);
            if ($owner = $one->pot->user) {
                $name = $one->name ?: __('bxcredit::w.somebody');
                if (Wallet::add($owner, $invoice->currency_code, (float) $one->amount, 'pot', "pot:$one->id", null, $name)) {
                    NotificationHelper::sendNotification('bxcredit_pot', ['name' => $name, 'amount' => Wallet::say((float) $one->amount, $invoice->currency_code), 'title' => $one->pot->title], $owner);
                }
            }
        }
    }

    /** @param  float  $gone  the part of the payment that went back, 0 to 1 */
    public static function refunded(Invoice $invoice, float $gone): void
    {
        foreach ($invoice->items->where('reference_type', Gift::class) as $item) {
            $one = Gift::with('pot.user')->find($item->reference_id);
            if (! $one?->paid_at) {
                continue;
            }
            $take = function () use ($one, $gone, $invoice): void {
                $one = Gift::whereKey($one->id)->lockForUpdate()->with('pot.user')->first();
                $now = round((float) $one->amount * $gone, 2);
                $new = round($now - (float) $one->back, 2);
                if ($new <= 0) {
                    return;
                }
                $one->update(['back' => $now]);
                if ($owner = $one->pot->user) {
                    // Never below zero: what was spent already is gone.
                    $there = (float) ($owner->credits()->where('currency_code', $invoice->currency_code)->lockForUpdate()->value('amount') ?? 0);
                    Wallet::add($owner, $invoice->currency_code, -min($there, $new), 'pot_back', null, null, $one->name ?: __('bxcredit::w.somebody'));
                }
            };
            $one->pot->user ? Wallet::hold($one->pot->user, $take) : Wallet::hold($invoice->user, $take);
        }
    }

    /** A page for the server of a customer. One for each. */
    public static function open(User $user, int $service): Pot
    {
        if (! Wallet::$settings['pots']) {
            throw new Refused('pot_closed');
        }

        return Wallet::hold($user, function () use ($user, $service): Pot {
            $one = Service::where('user_id', $user->id)->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])->where('price', '>', 0)->find($service) ?? throw new Refused('pot_closed');

            // A service that came from somebody else leaves their page with them.
            Pot::where('service_id', $one->id)->where('user_id', '!=', $user->id)->update(['service_id' => null]);

            return Pot::where('service_id', $one->id)->first() ?? Pot::create(['user_id' => $user->id, 'service_id' => $one->id, 'title' => Str::limit($one->label, 110, ''), 'slug' => Str::lower(Str::random(10)), 'currency_code' => $one->currency_code, 'goal' => round((float) $one->price * $one->quantity, 2), 'monthly' => $one->plan?->billing_unit === 'month' && (int) $one->plan->billing_period === 1]);
        });
    }
}
