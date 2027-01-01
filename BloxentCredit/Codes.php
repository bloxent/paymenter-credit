<?php

namespace Paymenter\Extensions\Others\BloxentCredit;

use App\Jobs\Server\CreateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use App\Services\ServiceUpgrade\ServiceUpgradeService;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Others\BloxentCredit\Models\Card;

/** Codes that are no money: more time, a larger product, or a product for some time. */
class Codes
{
    /** The services of a person this code can be used for. */
    public static function fitting(User $user, Card $card): Collection
    {
        if (! in_array($card->kind, ['time', 'size'], true)) {
            return collect();
        }

        return Service::where('user_id', $user->id)->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])->whereNotNull('expires_at')->whereDoesntHave('cancellation')
            ->when($card->products, fn ($query, $only) => $query->whereIn('product_id', $only))->with(['product.upgrades', 'plan'])->orderBy('id')->get()
            ->filter(fn (Service $one): bool => in_array($one->plan?->type, ['recurring'], true) && ($card->kind === 'time' || self::larger($one, $card) !== null))->values();
    }

    /** What the code makes of this service, with the plan of the same length. */
    private static function larger(Service $service, Card $card): ?Product
    {
        return $service->upgradable && $service->product_id !== $card->product_id ? $service->productUpgrades()->firstWhere('id', $card->product_id) : null;
    }

    /** Does what the code promises. @return string what the history says about it */
    public static function use(User $user, Card $card, ?int $id): string
    {
        if ($card->kind === 'service') {
            return self::start($user, $card);
        }
        $fitting = self::fitting($user, $card);
        if ($fitting->isEmpty()) {
            throw new Refused('card_nothing');
        }
        if (! $id) {
            throw new Refused('card_which');
        }
        if (! $fitting->contains('id', $id)) {
            throw new Refused('card_not_this');
        }
        $service = Service::whereKey($id)->lockForUpdate()->firstOrFail();
        $card->kind === 'time' ? self::longer($service, (int) $card->days) : self::grow($service, $card);

        return $card->worth().', '.$service->label;
    }

    private static function longer(Service $service, int $days): void
    {
        $slept = $service->status === Service::STATUS_SUSPENDED;
        $service->expires_at = $service->expires_at->copy()->max(now()->startOfDay())->addDays($days);
        $service->status = Service::STATUS_ACTIVE;
        $service->save();
        if ($slept && $service->product?->server) {
            UnsuspendJob::dispatch($service)->afterCommit();
        }
    }

    private static function grow(Service $service, Card $card): void
    {
        $to = self::larger($service, $card) ?? throw new Refused('card_not_this');
        $was = $service->price;
        $upgrade = ServiceUpgrade::create(['service_id' => $service->id, 'product_id' => $to->id, 'plan_id' => $to->plan->id, 'status' => ServiceUpgrade::STATUS_PENDING]);
        // What was chosen for the smaller one and exists for the larger one stays.
        $there = $to->configOptions()->pluck('config_options.id');
        foreach ($service->configs()->whereIn('config_option_id', $there)->get() as $one) {
            $upgrade->configs()->create(['config_option_id' => $one->config_option_id, 'config_value_id' => $one->config_value_id]);
        }
        (new ServiceUpgradeService)->handle($upgrade->refresh());
        if (! $card->same_price) {
            return;
        }
        $service->refresh()->update(['price' => $was]);
        foreach ($service->invoices()->where('invoices.status', 'pending')->get() as $invoice) {
            $invoice->items()->where(['reference_type' => Service::class, 'reference_id' => $service->id])->get()->each(fn ($item) => $item->update(['price' => $was]));
        }
    }

    private static function start(User $user, Card $card): string
    {
        $product = Product::whereKey($card->product_id)->lockForUpdate()->first();
        if (! $product || ! $card->plan || $card->plan->type !== 'recurring') {
            throw new Refused('card_gone');
        }
        if ($product->stock !== null && $product->stock < 1) {
            throw new Refused('card_sold');
        }
        $product->stock !== null && $product->decrement('stock');
        $currency = $card->plan->prices()->where('currency_code', $card->currency_code)->exists() ? $card->currency_code : (string) $card->plan->prices()->value('currency_code');
        $order = Order::create(['user_id' => $user->id, 'currency_code' => $currency]);
        $service = $order->services()->create(['user_id' => $user->id, 'currency_code' => $currency, 'product_id' => $product->id, 'plan_id' => $card->plan_id, 'price' => 0, 'quantity' => 1]);
        $service->refresh();
        // What it costs for whoever goes on with it.
        $service->price = $service->calculatePrice();
        $service->status = Service::STATUS_ACTIVE;
        $service->expires_at = now()->addDays((int) $card->days);
        $service->save();
        if ($product->server) {
            CreateJob::dispatch($service)->afterCommit();
        }

        return $card->worth();
    }
}
