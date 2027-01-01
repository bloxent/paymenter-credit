<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;
use Paymenter\Extensions\Others\BloxentCredit\Models\Present;
use Throwable;

/** Gift cards for somebody else, with words of one's own and on the right day. */
class Presents
{
    /** Words go out in the name of the shop, so they never carry an address that leads elsewhere. */
    public const string PLAIN = '~^(?!.*(?:://|www\.|\b[a-z0-9-]+\.(?:com|net|org|io|ru|xyz|top|info|link|shop|site|online|co|me|gg)\b)).*$~isu';

    public static function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80', 'regex:'.self::PLAIN], 'from' => ['required', 'string', 'max:80', 'regex:'.self::PLAIN], 'message' => ['nullable', 'string', 'max:500', 'regex:'.self::PLAIN], 'email' => 'nullable|email:rfc|max:190', 'send_on' => 'nullable|date|after_or_equal:today|before:+1 year'];
    }

    /** Most one may give at once in this currency, 0: none at all. */
    public static function most(string $currency): float
    {
        return Wallet::$settings['presents'][$currency] ?? 0;
    }

    /** A present that is paid first. */
    public static function buy(User $user, string $currency, float $amount, array $data): Invoice
    {
        $amount = round($amount, 2);
        if ($amount < 1 || $amount > self::most($currency)) {
            throw new Refused('present_amount');
        }

        return Wallet::hold($user, function () use ($user, $currency, $amount, $data): Invoice {
            if (Invoice::where('user_id', $user->id)->where('status', Invoice::STATUS_PENDING)->whereIn('id', Present::where('user_id', $user->id)->select('invoice_id'))->count() >= 5) {
                throw new Refused('present_many');
            }
            $one = self::write($user, $currency, $amount, $data);
            $invoice = Invoice::create(['user_id' => $user->id, 'currency_code' => $currency, 'due_at' => now()->addDays(7), 'status' => Invoice::STATUS_PENDING]);
            $invoice->items()->create(['reference_type' => Present::class, 'reference_id' => $one->id, 'price' => $amount, 'quantity' => 1, 'description' => __('bxcredit::w.item_present', ['name' => $one->name])]);
            $one->update(['invoice_id' => $invoice->id]);

            return $invoice->refresh();
        });
    }

    /** A gift card that was bought already, sent on. */
    public static function send(User $user, int $id, array $data): Present
    {
        $one = Wallet::hold($user, function () use ($user, $id, $data): Present {
            $card = Card::where('user_id', $user->id)->lockForUpdate()->find($id);
            if (! $card || $card->kind !== 'credit' || $card->uses !== 1 || $card->state() !== 'good' || Present::where('card_id', $card->id)->exists()) {
                throw new Refused('present_card');
            }

            return tap(self::write($user, $card->currency_code, (float) $card->amount, $data))->update(['card_id' => $card->id]);
        });
        self::deliver($one);

        return $one;
    }

    private static function write(User $user, string $currency, float $amount, array $data): Present
    {
        $data = Validator::make($data, self::rules())->validate();

        return Present::create(['user_id' => $user->id, 'amount' => $amount, 'currency_code' => $currency, 'language' => app()->getLocale()] + collect($data)->map(fn ($value) => is_string($value) ? (trim($value) ?: null) : $value)->only(['name', 'email', 'from', 'message', 'send_on'])->all());
    }

    /** The invoice is paid: now there is a code. */
    public static function paid(Invoice $invoice): void
    {
        foreach ($invoice->items->where('reference_type', Present::class) as $item) {
            $one = Wallet::hold($invoice->user, function () use ($item, $invoice): ?Present {
                $one = Present::whereKey($item->reference_id)->where('invoice_id', $invoice->id)->whereNull('card_id')->lockForUpdate()->first();
                $one?->update(['card_id' => Card::make((float) $one->amount, $one->currency_code, ['user_id' => $invoice->user_id, 'invoice_item_id' => $item->id])->id]);

                return $one;
            });
            $one && self::deliver($one);
        }
    }

    /** Writes to the person, when it is the day. */
    public static function deliver(Present $one): bool
    {
        if (! $one->isDue() || $one->sent_at || ! $one->email || $one->tries >= 5 || $one->card->state() !== 'good') {
            return false;
        }
        // Taken by one run only.
        if (! Present::whereKey($one->id)->whereNull('sent_at')->where('tries', $one->tries)->update(['tries' => $one->tries + 1])) {
            return false;
        }
        try {
            Mail::to($one->email)->locale($one->language ?: config('app.locale'))->send(new PresentMail($one));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $one->update(['sent_at' => now()]);

        return true;
    }

    public static function due(): int
    {
        return Present::whereNotNull('card_id')->whereNotNull('email')->whereNull('sent_at')->where('tries', '<', 5)->where(fn ($query) => $query->whereNull('send_on')->orWhereDate('send_on', '<=', now()))
            ->with('card')->limit(200)->get()->filter(fn (Present $one): bool => self::deliver($one))->count();
    }
}
