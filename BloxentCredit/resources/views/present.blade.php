@php $state = $one->card->state(); @endphp
<div class="bx bx-page">
    @include('bxcredit::kit')
    @include('bxcredit::parts')
    <section class="bx-box bx-stack bxc-card" style="margin-top: 2rem">
        <div><p class="bx-quiet">{{ __('bxcredit::w.present_from', ['from' => $one->from]) }}</p><h1 class="bx-title">{{ __('bxcredit::w.present_for', ['name' => $one->name]) }}</h1></div>
        @if ($one->message) <p class="bxc-says">{{ $one->message }}</p> @endif
        <div class="bx-in bx-stack is-close">
            <p class="bx-title">{{ $one->card->worth() }}</p><p class="bx-quiet">{{ __('bxcredit::w.present_shop', ['shop' => config('app.name')]) }}</p>
            @if ($state !== 'good') <p class="bx-state">{{ __('bxcredit::t.state_'.$state) }}</p>
            @elseif ($open) <p class="bxc-code" dir="ltr">{{ $one->card->code }}</p>
            @endif
        </div>
        @if ($state === 'good')
            <div class="bx-row">
                @if ($open) <a href="{{ route('bxcredit.wallet', ['present' => $one->token]) }}"><x-button.primary type="button" tabindex="-1">{{ __('bxcredit::t.redeem') }}</x-button.primary></a>
                @else <x-button.primary type="button" wire:click="show" wire:loading.attr="disabled">{{ __('bxcredit::w.open_it') }}</x-button.primary> @endif
            </div>
            <p class="bx-quiet">{{ __($open ? 'bxcredit::w.present_how' : 'bxcredit::w.present_care') }}@if ($one->card->expires_at) {{ __('bxcredit::w.present_until', ['day' => $one->card->expires_at->isoFormat('LL')]) }}@endif</p>
        @endif
    </section>
</div>
