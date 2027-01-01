<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Currency;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the history: credit, points or both. */
class Move extends Model
{
    public const array KINDS = ['top_up' => 'Topped up', 'used' => 'Used for an invoice', 'bonus' => 'Bonus', 'card' => 'Gift card', 'earned' => 'Points for a payment', 'changed' => 'Points changed into credit', 'refunded' => 'Taken back after a refund', 'welcome' => 'Welcome', 'by_hand' => 'By hand', 'time' => 'More time from a code', 'size' => 'Larger product from a code', 'service' => 'Product from a code', 'pot' => 'From people who help', 'pot_back' => 'Taken back, it was refunded'];

    public const null UPDATED_AT = null;

    protected $table = 'ext_bloxent_credit_moves';

    protected $guarded = ['id'];

    protected $attributes = ['amount' => 0, 'points' => 0];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** "+ $5.00" or "- 200" points, nothing for a code without money */
    public function said(): string
    {
        if (! $this->currency_code && ! $this->points) {
            return '';
        }
        $value = $this->currency_code ? (float) $this->amount : (int) $this->points;
        $text = $this->currency_code ? (string) new \App\Classes\Price(['price' => abs($value), 'currency' => $this->currency]) : number_format(abs($value));

        return ($value < 0 ? "\u{2212}" : '+')." $text";
    }
}
