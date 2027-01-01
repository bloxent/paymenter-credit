<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Currency;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentCredit\Wallet;

/** A page where people pay together: for the shop, or for the server of a customer. */
class Pot extends Model
{
    protected $table = 'ext_bloxent_credit_pots';

    protected $guarded = ['id'];

    protected $attributes = ['is_on' => true, 'is_blocked' => false, 'monthly' => false, 'in_menu' => false];

    protected $casts = ['amounts' => 'array', 'ends_at' => 'datetime', 'is_on' => 'boolean', 'is_blocked' => 'boolean', 'monthly' => 'boolean', 'in_menu' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $one): void {
            $one->slug = Str::lower(Str::slug((string) $one->slug)) ?: Str::lower(Str::slug((string) $one->title) ?: 'help').'-'.Str::lower(Str::random(5));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function gifts(): HasMany
    {
        return $this->hasMany(Gift::class);
    }

    /** People can give now. */
    public function isOpen(): bool
    {
        return $this->is_on && ! $this->is_blocked && ! $this->ends_at?->isPast() && ($this->user_id === null || Wallet::$settings['pots'] && $this->service && $this->service->user_id === $this->user_id && $this->service->status !== Service::STATUS_CANCELLED);
    }

    /** What came together, this month or at all. */
    public function collected(): float
    {
        return round((float) $this->gifts()->whereNotNull('paid_at')->when($this->monthly, fn ($query) => $query->where('paid_at', '>=', now()->startOfMonth()))->selectRaw('sum(amount - back) as n')->value('n'), 2);
    }

    /** 0 to 100 */
    public function part(): int
    {
        return (float) $this->goal > 0 ? (int) min(100, floor($this->collected() / (float) $this->goal * 100 + 1e-6)) : 0;
    }

    /** @return list<float> */
    public function choices(): array
    {
        $own = array_values(array_filter(array_map(fn ($one): float => round((float) (is_array($one) ? reset($one) : $one), 2), (array) $this->amounts), fn (float $one): bool => $one > 0));

        return array_slice($own ?: [5.0, 10.0, 25.0], 0, 6);
    }

    public function url(): string
    {
        return route('bxcredit.pot', $this->slug);
    }
}
