<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A gift card on its way to somebody. Whoever has the address of its page can open it. */
class Present extends Model
{
    protected $table = 'ext_bloxent_credit_presents';

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected $casts = ['send_on' => 'date', 'sent_at' => 'datetime', 'seen_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn (self $one) => $one->token = Str::random(40));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function url(): string
    {
        return route('bxcredit.present', $this->token);
    }

    public function isDue(): bool
    {
        return $this->card_id !== null && ($this->send_on === null || $this->send_on->startOfDay()->isPast());
    }

    /** unpaid, waits, ready (nobody was written to), sent, seen, used, off */
    public function state(): string
    {
        return match (true) {
            ! $this->card => 'unpaid',
            $this->card->used > 0 => 'used',
            ! $this->card->is_active => 'off',
            $this->seen_at !== null => 'seen',
            ! $this->isDue() => 'waits',
            $this->email === null => 'ready',
            default => $this->sent_at ? 'sent' : 'waits',
        };
    }
}
