<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** "Top up 20 or more and get 10% on top." */
class Bonus extends Model
{
    protected $table = 'ext_bloxent_credit_bonuses';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'percent'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'first_only' => 'boolean', 'is_active' => 'boolean'];

    public function scopeNow(Builder $query): void
    {
        $query->where('is_active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** What this person can get now. @return Collection<int, self> */
    public static function open(User $user, string $currency): Collection
    {
        $had = Move::where('user_id', $user->id)->where('kind', 'bonus')->exists();

        return self::now()->where('currency_code', $currency)->when($had, fn ($q) => $q->where('first_only', false))->orderBy('from_amount')->get();
    }

    /** One bonus for each payment: the one worth most. */
    public static function best(User $user, string $currency, float $paid): ?self
    {
        return self::open($user, $currency)->filter(fn (self $one): bool => $paid >= (float) $one->from_amount)->sortByDesc(fn (self $one): float => $one->gives($paid))->first();
    }

    public function gives(float $paid): float
    {
        $amount = $this->kind === 'percent' ? $paid * (float) $this->value / 100 : (float) $this->value;

        return round($this->most ? min($amount, (float) $this->most) : $amount, 2);
    }
}
