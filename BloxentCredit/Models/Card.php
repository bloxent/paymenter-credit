<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Paymenter\Extensions\Others\BloxentCredit\Codes;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

/** A gift card. The code is money: it lies encrypted, and is found by a fingerprint only this shop can make. */
class Card extends Model
{
    public const array KINDS = ['credit' => 'Credit', 'time' => 'More time for a service', 'size' => 'A larger product', 'service' => 'A product for some time'];

    // Without letters and numbers that look alike.
    private const string SIGNS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    protected $table = 'ext_bloxent_credit_cards';

    protected $guarded = ['id'];

    protected $hidden = ['code', 'print'];

    protected $attributes = ['kind' => 'credit', 'uses' => 1, 'used' => 0, 'is_active' => true];

    protected $casts = ['code' => 'encrypted', 'expires_at' => 'datetime', 'is_active' => 'boolean', 'products' => 'array', 'same_price' => 'boolean', 'days' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public static function make(float $amount, string $currency, array $with = []): self
    {
        $code = '';
        for ($i = 0; $i < 16; $i++) {
            $code .= self::SIGNS[random_int(0, strlen(self::SIGNS) - 1)];
        }

        return self::create($with + ['code' => implode('-', str_split($code, 4)), 'print' => self::print($code), 'tail' => substr($code, -4), 'amount' => round($amount, 2), 'currency_code' => $currency]);
    }

    public static function print(string $code): string
    {
        // Written by hand, O is 0 and I is 1 at most: neither exists here, so only spaces and hyphens are forgiven.
        return hash_hmac('sha256', (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($code)), (string) config('app.key'));
    }

    /** The card behind a code, when this person may use it. */
    public static function look(User $user, string $code, bool $hold = false): self
    {
        $card = self::where('print', self::print($code))->when($hold, fn ($query) => $query->lockForUpdate())->first();
        // One answer for "wrong" and "turned off": nobody learns which codes exist.
        if (! $card || ! $card->is_active) {
            throw new Refused('card_unknown');
        }
        if ($card->expires_at?->isPast()) {
            throw new Refused('card_old');
        }
        if (Move::where('once', "card:$card->id:$user->id")->exists()) {
            throw new Refused('card_yours');
        }
        if ($card->used >= $card->uses) {
            throw new Refused('card_used');
        }

        return $card;
    }

    /** @param  ?int  $service  which service it is for, when the code needs one */
    public static function redeem(User $user, string $code, ?int $service = null): self
    {
        return Wallet::hold($user, function () use ($user, $code, $service): self {
            $card = self::look($user, $code, true);
            $once = "card:$card->id:$user->id";
            if ($card->kind !== 'credit') {
                $card->increment('used');
                Wallet::mark($user, $card->kind, $once, Codes::use($user, $card, $service));

                return $card;
            }
            $most = (float) config('settings.credits_maximum_credit');
            $has = (float) ($user->credits()->where('currency_code', $card->currency_code)->lockForUpdate()->value('amount') ?? 0);
            if ($most > 0 && $has + (float) $card->amount > $most) {
                throw new Refused('card_full');
            }
            $card->increment('used');
            Wallet::add($user, $card->currency_code, (float) $card->amount, 'card', $once, null, "\u{2026}$card->tail");

            return $card;
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** "$25.00", "30 days", "Large" or "Large, 30 days" */
    public function worth(): string
    {
        $days = trans_choice('bxcredit::w.days', (int) $this->days, ['count' => (int) $this->days]);

        return match ($this->kind) {
            'time' => $days,
            'size' => (string) $this->product?->name,
            'service' => $this->product?->name.', '.$days,
            default => Wallet::say((float) $this->amount, $this->currency_code),
        };
    }

    public function state(): string
    {
        return ! $this->is_active ? 'off' : ($this->used >= $this->uses ? 'used' : ($this->expires_at?->isPast() ? 'old' : 'good'));
    }
}
