<?php

namespace Paymenter\Extensions\Others\BloxentCredit\Models;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one person gave to one pot. */
class Gift extends Model
{
    protected $table = 'ext_bloxent_credit_gifts';

    protected $guarded = ['id'];

    protected $attributes = ['back' => 0, 'is_hidden' => false];

    protected $casts = ['paid_at' => 'datetime', 'is_hidden' => 'boolean'];

    public function pot(): BelongsTo
    {
        return $this->belongsTo(Pot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
