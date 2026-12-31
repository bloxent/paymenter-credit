<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Currency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Paymenter\Extensions\Others\BloxentCredit\Refused;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

/** A gift card. The code is money: it lies encrypted, and is found by a fingerprint only this shop can make. */
class Card extends Model
{
    // Without letters and numbers that look alike.
    private const string SIGNS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    protected $table = 'ext_bloxent_credit_cards';

    protected $guarded = ['id'];

    protected $hidden = ['code', 'print'];

    protected $attributes = ['uses' => 1, 'used' => 0, 'is_active' => true];

    protected $casts = ['code' => 'encrypted', 'expires_at' => 'datetime', 'is_active' => 'boolean'];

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

    public static function redeem(User $user, string $code): self
    {
        return Wallet::hold($user, function () use ($user, $code): self {
            $card = self::where('print', self::print($code))->lockForUpdate()->first();
            // One answer for "wrong" and "turned off": nobody learns which codes exist.
            if (! $card || ! $card->is_active) {
                throw new Refused('card_unknown');
            }
            if ($card->expires_at?->isPast()) {
                throw new Refused('card_old');
            }
            $once = "card:$card->id:$user->id";
            if (Move::where('once', $once)->exists()) {
                throw new Refused('card_yours');
            }
            if ($card->used >= $card->uses) {
                throw new Refused('card_used');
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

    public function state(): string
    {
        return ! $this->is_active ? 'off' : ($this->used >= $this->uses ? 'used' : ($this->expires_at?->isPast() ? 'old' : 'good'));
    }
}
