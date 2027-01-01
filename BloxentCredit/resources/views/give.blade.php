@use('Paymenter\Extensions\Others\BloxentCredit\Wallet')
<div class="bx bx-two" style="--bx-side: 24rem">
    <div class="bx-stack">
        @if ($can || $own->isNotEmpty())
        <form class="bx-box bx-stack" wire:submit="give">
            <div><h2 class="bx-head">{{ __('bxcredit::w.give_head') }}</h2><p class="bx-quiet">{{ __('bxcredit::w.give_text') }}</p></div>
            @if ($can)
                <div class="bx-stack is-close">
                    <div class="bxc-sums" role="group" aria-label="{{ __('bxcredit::w.amount') }}">@foreach ($choices as $sum) <button type="button" wire:key="sum-{{ $sum }}" wire:click="pick('{{ $sum }}')" aria-pressed="{{ $card === '' && (float) $amount === $sum ? 'true' : 'false' }}">{{ Wallet::say($sum, $currency) }}</button> @endforeach</div>
                    @if ($card === '')
                        <div class="bx-grid" style="--bx-min: 9rem">
                            <x-form.input name="amount" type="number" step="0.01" min="1" :max="$most" :label="__('bxcredit::w.amount')" wire:model.live.debounce.400ms="amount" />
                            @if (count($currencies) > 1) <x-form.select name="currency" :label="__('bxcredit::t.currency')" wire:model.live="currency">@foreach ($currencies as $c) <option value="{{ $c }}">{{ $c }}</option> @endforeach</x-form.select> @endif
                        </div>
                    @endif
                </div>
            @endif
            @if ($own->isNotEmpty())
                <x-form.select name="card" :label="__('bxcredit::w.or_card')" wire:model.live="card"><option value="">{{ __($can ? 'bxcredit::w.new_one' : 'bxcredit::w.choose') }}</option>@foreach ($own as $one) <option value="{{ $one->id }}">{{ $one->worth() }} (&hellip;{{ $one->tail }})</option> @endforeach</x-form.select>
            @endif
            <div class="bx-grid">
                <x-form.input name="name" :label="__('bxcredit::w.for_whom')" wire:model="name" maxlength="80" required />
                <x-form.input name="from" :label="__('bxcredit::w.from')" wire:model="from" maxlength="80" required />
            </div>
            <x-form.textarea name="message" :label="__('bxcredit::w.message')" wire:model="message" maxlength="500" rows="3" />
            <div class="bx-grid">
                <x-form.input name="email" type="email" :label="__('bxcredit::w.email')" wire:model="email" maxlength="190" dir="ltr" autocomplete="off" />
                <x-form.input name="send_on" type="date" :label="__('bxcredit::w.day')" wire:model="send_on" :min="now()->toDateString()" />
            </div>
            <p class="bx-quiet">{{ __('bxcredit::w.give_how') }}</p>
            <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __($card === '' ? 'bxcredit::w.to_pay' : 'bxcredit::w.make') }}</x-button.primary></div>
        </form>
        @endif
    </div>
    <section class="bx-box bx-stack">
        <h2 class="bx-head">{{ __('bxcredit::w.your_presents') }}</h2>
        @if ($presents->isEmpty()) <p class="bx-quiet">{{ __('bxcredit::t.none') }}</p> @else
        <ul class="bx-list">@foreach ($presents as $one)
            @php $state = $one->state(); @endphp
            <li class="bx-stack is-close" wire:key="present-{{ $one->id }}">
                <div class="bx-row is-apart"><b>{{ $one->name }}</b><span>{{ Wallet::say((float) $one->amount, $one->currency_code) }}</span></div>
                <div class="bx-row is-apart"><span class="bx-state {{ ['used' => 'is-good', 'seen' => 'is-good', 'waits' => 'is-wait', 'unpaid' => 'is-wait', 'off' => 'is-bad'][$state] ?? '' }}">{{ __("bxcredit::w.present_$state", ['day' => $one->send_on?->isoFormat('LL') ?? now()->isoFormat('LL')]) }}</span>
                    @if ($state === 'unpaid' && $one->invoice?->status === 'pending') <a class="bx-link" href="{{ route('invoices.show', $one->invoice) }}" wire:navigate>{{ __('bxcredit::w.to_pay') }}</a>
                    @elseif (in_array($state, ['waits', 'ready', 'sent', 'seen'], true)) <a class="bx-link" href="{{ $one->url() }}" target="_blank" rel="noopener">{{ __('bxcredit::w.look') }}</a> @endif
                </div>
            </li>
        @endforeach</ul>
        @if ($more) <div class="bx-fit"><x-button.secondary wire:click="more">{{ __('bxcredit::t.older') }}</x-button.secondary></div> @endif
        @endif
    </section>
</div>
