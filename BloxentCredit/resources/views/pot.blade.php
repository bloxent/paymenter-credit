@use('Paymenter\Extensions\Others\BloxentCredit\Wallet')
<div class="bx bx-page">
    @include('bxcredit::kit')
    @include('bxcredit::parts')
    <div><h1 class="bx-title">{{ $one->title }}</h1>
    @if ($one->user_id) <p class="bx-quiet">{{ __('bxcredit::w.pot_of', ['name' => $one->user->first_name ?: __('bxcredit::w.somebody'), 'what' => $one->service?->product?->name]) }}</p> @endif</div>
    @unless ($one->isOpen()) <p class="bx-box bx-state is-wait">{{ __($one->is_blocked ? 'bxcredit::w.pot_blocked' : 'bxcredit::w.pot_off') }}</p> @endunless
    <div class="bx-two" style="--bx-side: 24rem">
        <div class="bx-stack">
            <section class="bx-box bx-stack">
                <div class="bx-row is-apart"><p class="bx-title">{{ Wallet::say($got, $one->currency_code) }}</p><p class="bx-quiet">{{ trans_choice('bxcredit::w.people', $people, ['count' => $people]) }}</p></div>
                @if ((float) $one->goal > 0)
                    <div class="bx-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $one->part() }}" aria-label="{{ __('bxcredit::w.goal') }}"><i style="--part: {{ $one->part() }}%"></i></div>
                    <p class="bx-quiet">{{ __($one->monthly ? 'bxcredit::w.of_month' : 'bxcredit::w.of', ['part' => $one->part(), 'goal' => Wallet::say((float) $one->goal, $one->currency_code)]) }}@if ($one->ends_at) {{ __('bxcredit::w.until', ['day' => $one->ends_at->isoFormat('LL')]) }}@endif</p>
                @endif
                @if ($one->text) <p class="bxc-says bx-text">{{ $one->text }}</p> @endif
            </section>
            <section class="bx-box bx-stack is-last">
                <h2 class="bx-head">{{ __('bxcredit::w.who') }}</h2>
                @if ($gifts->isEmpty()) <p class="bx-quiet">{{ __('bxcredit::w.first') }}</p> @else
                <ul class="bx-list">@foreach ($gifts as $gift)
                    <li class="bx-stack is-close" wire:key="gift-{{ $gift->id }}">
                        <div class="bx-row is-apart"><b>{{ $gift->is_hidden ? __('bxcredit::w.somebody') : ($gift->name ?: __('bxcredit::w.somebody')) }}</b><span>{{ Wallet::say((float) $gift->amount - (float) $gift->back, $one->currency_code) }}</span></div>
                        @if ($gift->message && ! $gift->is_hidden) <p class="bxc-says">{{ $gift->message }}</p> @endif
                        <time class="bx-quiet" datetime="{{ $gift->paid_at->toIso8601String() }}">{{ $gift->paid_at->diffForHumans() }}</time>
                    </li>
                @endforeach</ul>
                @if ($more) <div class="bx-fit"><x-button.secondary wire:click="more">{{ __('bxcredit::t.older') }}</x-button.secondary></div> @endif
                @endif
            </section>
        </div>
        @if ($one->isOpen() && ($one->user_id === null || $one->user_id !== auth()->id()))
        <form class="bx-box bx-stack" wire:submit="give">
            <h2 class="bx-head">{{ __('bxcredit::w.help') }}</h2>
            <div class="bxc-sums" role="group" aria-label="{{ __('bxcredit::w.amount') }}">@foreach ($one->choices() as $sum) <button type="button" wire:key="sum-{{ $sum }}" wire:click="pick('{{ $sum }}')" aria-pressed="{{ (float) $amount === $sum ? 'true' : 'false' }}">{{ Wallet::say($sum, $one->currency_code) }}</button> @endforeach</div>
            <x-form.input name="amount" type="number" step="0.01" min="1" :label="__('bxcredit::w.amount').' ('.$one->currency_code.')'" wire:model.live.debounce.400ms="amount" />
            <label class="bx-row"><input type="checkbox" wire:model.live="quiet"> <span>{{ __('bxcredit::w.quiet') }}</span></label>
            @unless ($quiet) <x-form.input name="name" :label="__('bxcredit::w.your_name')" wire:model="name" maxlength="80" /> @endunless
            <x-form.textarea name="message" :label="__('bxcredit::w.message')" wire:model="message" maxlength="300" rows="3" />
            <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxcredit::w.to_pay') }}</x-button.primary></div>
            <p class="bx-quiet">{{ __($one->user_id ? 'bxcredit::w.pot_care' : 'bxcredit::w.pot_shop') }}@guest {{ __('bxcredit::w.pot_guest') }}@endguest</p>
        </form>
        @endif
    </div>
</div>
