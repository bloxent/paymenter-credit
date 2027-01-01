<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Models\Credit;
use App\Models\InvoiceTransaction;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentCredit\Models\Move;

/**
 * Every change of credit and points goes through here, or is seen from here.
 * Whatever may happen only once carries a name; the database takes each name once.
 */
class Wallet
{
    /** @var array{points: array<string, float>, worth: array<string, float>, welcome: array<string, float>, least: int, low: int, cards: list<int>, presents: array<string, float>, pots: bool} */
    public static array $settings = ['points' => [], 'worth' => [], 'welcome' => [], 'least' => 100, 'low' => 5, 'cards' => [], 'presents' => [], 'pots' => false];

    /** Why credit changes right now, when it is us who change it. */
    private static ?array $why = null;

    /** @var array<int, int> user => invoice that was paid a moment before its credit went down */
    private static array $before = [];

    /** Runs while this person's wallet is held, so that two presses come one after the other. */
    public static function hold(User $user, Closure $do): mixed
    {
        return DB::transaction(function () use ($user, $do) {
            User::whereKey($user->id)->lockForUpdate()->first();

            return $do();
        });
    }

    /** Adds or takes credit. False when this name was used before. */
    public static function add(User $user, string $currency, float $amount, string $kind, ?string $once = null, ?int $invoice = null, ?string $note = null): bool
    {
        $amount = round($amount, 2);
        if ($amount == 0.0) {
            return false;
        }

        return self::hold($user, function () use ($user, $currency, $amount, $kind, $once, $invoice, $note): bool {
            if ($once && Move::where('once', $once)->exists()) {
                return false;
            }
            self::$why = ['kind' => $kind, 'once' => $once, 'invoice_id' => $invoice, 'note' => $note];
            try {
                $credit = $user->credits()->where('currency_code', $currency)->lockForUpdate()->first();
                if ($credit) {
                    $credit->amount = round((float) $credit->amount + $amount, 2);
                    $credit->save();
                } else {
                    $user->credits()->create(['currency_code' => $currency, 'amount' => $amount]);
                }
            } finally {
                self::$why = null;
            }

            return true;
        });
    }

    public static function points(User $user, int $points, string $kind, ?string $once = null, ?int $invoice = null, ?string $note = null): bool
    {
        if ($points === 0) {
            return false;
        }

        return self::hold($user, function () use ($user, $points, $kind, $once, $invoice, $note): bool {
            if ($once && Move::where('once', $once)->exists()) {
                return false;
            }
            Move::create(['user_id' => $user->id, 'points' => $points, 'kind' => $kind, 'once' => $once, 'invoice_id' => $invoice, 'note' => $note, 'by' => self::by($user->id)]);

            return true;
        });
    }

    /** A line in the history without money: what a code gave. */
    public static function mark(User $user, string $kind, string $once, string $note): void
    {
        Move::create(['user_id' => $user->id, 'kind' => $kind, 'once' => $once, 'note' => mb_substr($note, 0, 250), 'by' => self::by($user->id)]);
    }

    /** "$12.00" */
    public static function say(float $amount, string $currency): string
    {
        return (string) new \App\Classes\Price(['price' => $amount, 'currency' => \App\Models\Currency::find($currency)]);
    }

    public static function pointsOf(User $user): int
    {
        return (int) Move::where('user_id', $user->id)->sum('points');
    }

    /** Points into credit. @return float what was added */
    public static function change(User $user, int $points, string $currency): float
    {
        $rate = self::$settings['worth'][$currency] ?? null;
        if (! $rate) {
            throw new Refused('no_change');
        }

        return self::hold($user, function () use ($user, $points, $currency, $rate): float {
            if ($points < self::$settings['least']) {
                throw new Refused('few_points');
            }
            if ($points > self::pointsOf($user)) {
                throw new Refused('not_enough');
            }
            // Down to whole cents, and only the points these cents cost.
            $amount = floor($points / $rate * 100 + 1e-6) / 100;
            $cost = (int) ceil($amount * $rate - 1e-6);
            if ($amount <= 0) {
                throw new Refused('few_points');
            }
            self::points($user, -$cost, 'changed');
            self::add($user, $currency, $amount, 'changed');

            return $amount;
        });
    }

    /** Writes the history. Changes of others (Paymenter, the admin area, other extensions) are told apart as well as can be. */
    public static function note(Credit $credit, float $amount): void
    {
        if ($amount == 0.0) {
            return;
        }
        $by = self::by($credit->user_id);
        $why = self::$why ?? ['kind' => $by ? 'by_hand' : ($amount > 0 ? 'top_up' : 'used'), 'invoice_id' => ! $by && $amount < 0 ? (self::$before[$credit->user_id] ?? null) : null];
        unset(self::$before[$credit->user_id]);
        Move::create($why + ['user_id' => $credit->user_id, 'currency_code' => $credit->currency_code, 'amount' => $amount, 'balance' => $credit->amount, 'by' => $by]);
    }

    /** Paymenter lowers the credit and writes the payment one after the other, in either order. This brings the two together. */
    public static function usedFor(InvoiceTransaction $payment): void
    {
        if (! $payment->is_credit_transaction || ! ($user = $payment->invoice?->user_id)) {
            return;
        }
        $last = Move::where('user_id', $user)->where('kind', 'used')->where('currency_code', $payment->invoice->currency_code)->where('created_at', '>=', now()->subMinute())->latest('id')->first();
        if ($last && ! $last->invoice_id && abs((float) $last->amount + (float) $payment->amount) < 0.005) {
            $last->update(['invoice_id' => $payment->invoice_id]);
        } else {
            self::$before[$user] = $payment->invoice_id;
        }
    }

    /** Somebody else than the owner of the wallet, when it is somebody. */
    private static function by(int $user): ?int
    {
        return Auth::id() !== null && Auth::id() !== $user && Auth::user()?->role_id !== null ? Auth::id() : null;
    }
}
