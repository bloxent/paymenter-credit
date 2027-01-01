@use('Paymenter\Extensions\Others\BloxentCredit\Wallet')
<div class="bx">
    <section class="bx-box bx-stack">
        <div><h2 class="bx-head">{{ __('bxcredit::w.together_head') }}</h2><p class="bx-quiet bx-text">{{ __('bxcredit::w.together_text') }}</p></div>
        @if ($services->isNotEmpty())
            <form class="bx-row" style="align-items: end" wire:submit="open">
                <div style="flex: 1 1 16rem; max-width: 26rem"><x-form.select name="service" :label="__('bxcredit::w.for_which')" wire:model="service"><option value="">{{ __('bxcredit::w.choose') }}</option>@foreach ($services as $one) <option value="{{ $one->id }}">{{ $one->label }}</option> @endforeach</x-form.select></div>
                <x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxcredit::w.make_page') }}</x-button.primary>
            </form>
        @elseif ($pots->isEmpty()) <p>{{ __('bxcredit::w.no_service') }}</p> @endif
    </section>
    @foreach ($pots as $one)
        <section class="bx-box bx-stack" wire:key="pot-{{ $one->id }}">
            @if ($edit === $one->id)
                <form class="bx-stack" wire:submit="save">
                    <x-form.input name="title" :label="__('bxcredit::w.title')" wire:model="title" maxlength="120" required />
                    <x-form.textarea name="text" :label="__('bxcredit::w.text')" wire:model="text" maxlength="2000" rows="4" />
                    <div style="max-width: 16rem"><x-form.input name="goal" type="number" step="0.01" min="1" :label="__('bxcredit::w.goal').' ('.$one->currency_code.')'" wire:model="goal" /></div>
                    <label class="bx-row"><input type="checkbox" wire:model="monthly"> <span>{{ __('bxcredit::w.monthly') }}</span></label>
                    <div class="bx-row"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxcredit::w.save') }}</x-button.primary><button type="button" class="bx-link" wire:click="shut">{{ __('bxcredit::w.cancel') }}</button></div>
                </form>
            @else
                <div class="bx-row is-apart"><h2 class="bx-head">{{ $one->title }}</h2><span class="bx-state {{ $one->isOpen() ? 'is-good' : 'is-wait' }}">{{ __($one->is_blocked ? 'bxcredit::w.pot_blocked' : ($one->isOpen() ? 'bxcredit::w.pot_on' : 'bxcredit::w.pot_off')) }}</span></div>
                <p><b>{{ Wallet::say($one->collected(), $one->currency_code) }}</b>@if ((float) $one->goal > 0) <span class="bx-quiet">{{ __($one->monthly ? 'bxcredit::w.of_month' : 'bxcredit::w.of', ['part' => $one->part(), 'goal' => Wallet::say((float) $one->goal, $one->currency_code)]) }}</span>@endif</p>
                <div class="bx-row">
                    <span x-data="{ done: false }"><button type="button" class="bx-link" x-on:click="navigator.clipboard.writeText(@js($one->url())).then(() => { done = true; setTimeout(() => done = false, 2000) })" x-text="done ? @js(__('bxcredit::w.copied')) : @js(__('bxcredit::w.copy'))">{{ __('bxcredit::w.copy') }}</button></span>
                    <a class="bx-link" href="{{ $one->url() }}">{{ __('bxcredit::w.look') }}</a>
                    <button type="button" class="bx-link" wire:click="change({{ $one->id }})">{{ __('bxcredit::w.change') }}</button>
                    @unless ($one->is_blocked) <button type="button" class="bx-link" wire:click="turn({{ $one->id }})">{{ __($one->is_on ? 'bxcredit::w.close' : 'bxcredit::w.reopen') }}</button> @endunless
                </div>
                @if ($one->gifts->isNotEmpty())
                    <ul class="bx-list">@foreach ($one->gifts as $gift)
                        <li class="bx-row is-apart" wire:key="got-{{ $gift->id }}"><div class="min-w-0"><p><b>{{ $gift->name ?: __('bxcredit::w.somebody') }}</b> {{ Wallet::say((float) $gift->amount - (float) $gift->back, $one->currency_code) }}</p>@if ($gift->message) <p class="bx-quiet bxc-says">{{ $gift->message }}</p> @endif</div>
                        @if ($gift->message || $gift->name) <button type="button" class="bx-link" wire:click="conceal({{ $gift->id }})">{{ __($gift->is_hidden ? 'bxcredit::w.show_again' : 'bxcredit::w.hide') }}</button> @endif</li>
                    @endforeach</ul>
                @endif
            @endif
        </section>
    @endforeach
</div>
