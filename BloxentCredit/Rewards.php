<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Enums\InvoiceTransactionStatus;
use App\Helpers\NotificationHelper;
use App\Models\Credit;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentCredit\Models\Bonus;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;

/** What people get for paying, and what goes back with a refund. */
class Rewards
{
    public static function paid(Invoice $invoice): void
    {
        $invoice = $invoice->fresh(['items', 'user', 'transactions']);
        if (! $invoice?->user || $invoice->status !== Invoice::STATUS_PAID) {
            return;
        }
        $up = $invoice->items->where('reference_type', Credit::class)->sum(fn ($item): float => (float) $item->price * $item->quantity);
        if ($up > 0 && ($bonus = Bonus::best($invoice->user, $invoice->currency_code, $up))) {
            Wallet::add($invoice->user, $invoice->currency_code, $bonus->gives($up), 'bonus', "bonus:$invoice->id", $invoice->id, "#$bonus->id");
        }
        $rate = Wallet::$settings['points'][$invoice->currency_code] ?? 0;
        Wallet::points($invoice->user, (int) floor(self::money($invoice) * $rate + 1e-6), 'earned', "earned:$invoice->id", $invoice->id);
        self::cards($invoice);
        Presents::paid($invoice);
        Pots::paid($invoice);
    }

    /** What came in as real money and stayed. */
    private static function money(Invoice $invoice, bool $kept = false): float
    {
        return (float) $invoice->transactions->filter(fn (InvoiceTransaction $one): bool => ! $one->is_credit_transaction && $one->status === InvoiceTransactionStatus::Succeeded)
            ->sum(fn (InvoiceTransaction $one): float => (float) $one->amount - ($kept ? (float) $one->refunded_amount : 0));
    }

    /** A code for every gift card that was paid. */
    private static function cards(Invoice $invoice): void
    {
        foreach ($invoice->items->where('reference_type', Service::class) as $item) {
            $service = $item->reference;
            if (! $service || ! in_array((int) $service->product_id, Wallet::$settings['cards'], true) || (float) $item->price <= 0) {
                continue;
            }
            $new = Wallet::hold($invoice->user, function () use ($invoice, $item): int {
                $made = Card::where('invoice_item_id', $item->id)->count();
                for ($i = $made; $i < min(100, (int) $item->quantity); $i++) {
                    Card::make((float) $item->price, $invoice->currency_code, ['user_id' => $invoice->user_id, 'invoice_item_id' => $item->id]);
                }

                return max(0, min(100, (int) $item->quantity) - $made);
            });
            if ($new) {
                NotificationHelper::sendNotification('bxcredit_card', ['count' => $new], $invoice->user);
            }
        }
    }

    /** With the money go the points and the bonus it brought, and codes nobody used yet. */
    public static function refunded(InvoiceTransaction $payment): void
    {
        if ($payment->is_credit_transaction || (float) $payment->refunded_amount <= 0) {
            return;
        }
        $invoice = $payment->invoice()->with(['user', 'transactions', 'items'])->first();
        $paid = $invoice ? self::money($invoice) : 0;
        if (! $invoice?->user || $paid <= 0) {
            return;
        }
        $gone = min(1, max(0, 1 - self::money($invoice, true) / $paid));
        Wallet::hold($invoice->user, function () use ($invoice, $gone): void {
            $moves = fn (string $kind) => Move::where('invoice_id', $invoice->id)->where('user_id', $invoice->user_id)->where('kind', $kind);
            $points = (int) ceil($moves('earned')->sum('points') * $gone - 1e-6) + (int) $moves('refunded')->sum('points');
            Wallet::points($invoice->user, -max(0, $points), 'refunded', null, $invoice->id);
            $bonus = round((float) $moves('bonus')->sum('amount') * $gone + (float) $moves('refunded')->sum('amount'), 2);
            // Never below zero: what was spent already is gone.
            $there = (float) ($invoice->user->credits()->where('currency_code', $invoice->currency_code)->lockForUpdate()->value('amount') ?? 0);
            Wallet::add($invoice->user, $invoice->currency_code, -min($there, max(0, $bonus)), 'refunded', null, $invoice->id);
            if ($gone > 0.999) {
                // Gift cards and presents alike: both were made for an item of this invoice.
                Card::whereIn('invoice_item_id', $invoice->items->pluck('id'))->where('used', 0)->update(['is_active' => false]);
            }
        });
        Pots::refunded($invoice, $gone);
    }

    public static function welcome(User $user): void
    {
        if (! Wallet::$settings['welcome'] || ! $user->email_verified_at || $user->role_id !== null) {
            return;
        }
        // Only new people: not everybody who ever changes a name after this was turned on.
        if ($user->created_at?->lt(now()->subDays(7)) || (! $user->wasRecentlyCreated && ! $user->wasChanged('email_verified_at'))) {
            return;
        }
        foreach (Wallet::$settings['welcome'] as $currency => $amount) {
            Wallet::add($user, $currency, $amount, 'welcome', "welcome:$user->id");
            break;
        }
    }

    /** Tells people whose credit will not pay what comes next. Once for every end of a service. */
    public static function warn(): int
    {
        $days = Wallet::$settings['low'];
        if ($days <= 0 || ! config('settings.credits_enabled') || ! config('settings.credits_auto_use', true)) {
            return 0;
        }
        $sent = 0;
        Service::where('status', Service::STATUS_ACTIVE)->whereNotNull('expires_at')->whereBetween('expires_at', [now(), now()->addDays($days)])->where('price', '>', 0)->whereNull('billing_agreement_id')
            ->whereIn('user_id', Move::where('kind', 'used')->select('user_id'))->whereDoesntHave('cancellation')->with('user.credits')->get()
            ->groupBy(fn (Service $one): string => "$one->user_id:$one->currency_code")->each(function ($services) use (&$sent): void {
                $first = $services->sortBy('expires_at')->first();
                $needs = $services->sum(fn (Service $one): float => (float) $one->price * $one->quantity);
                $has = (float) ($first->user->credits->firstWhere('currency_code', $first->currency_code)?->amount ?? 0);
                if (! $first->user || $has >= $needs || ! DB::table('ext_bloxent_credit_warned')->insertOrIgnore(['service_id' => $first->id, 'ends' => $first->expires_at->toDateString()])) {
                    return;
                }
                $say = fn (float $amount): string => (string) new \App\Classes\Price(['price' => $amount, 'currency' => $first->currency]);
                NotificationHelper::sendNotification('bxcredit_low', ['has' => $say($has), 'needs' => $say($needs), 'day' => $first->expires_at->isoFormat('LL')], $first->user);
                $sent++;
            });

        return $sent;
    }
}
