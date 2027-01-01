@use('App\Classes\Price')
<div class="bx bx-page">
    @include('bxcredit::kit')
    @include('bxcredit::parts')
    <h1 class="bx-title">{{ __('bxcredit::t.wallet') }}</h1>
    @if (count($places) > 1)
        <nav class="bxc-places" aria-label="{{ __('bxcredit::t.wallet') }}">@foreach ($places as $one) <button type="button" wire:key="place-{{ $one }}" wire:click="go('{{ $one }}')" @if ($at === $one) aria-current="page" @endif>{{ __('bxcredit::w.at_'.($one ?: 'wallet')) }}</button> @endforeach</nav>
    @endif
    @if ($at === 'give') @livewire('bxcredit.give', key('give'))
    @elseif ($at === 'together') @livewire('bxcredit.together', key('together'))
    @else
    <div class="bx-two" style="--bx-side: 24rem">
        <div class="bx-stack">
            <section class="bx-box bx-row is-apart">
                <div><h2 class="bx-quiet">{{ __('bxcredit::t.balance') }}</h2>
                    @forelse ($credits as $one) <p class="bx-title">{{ $one->formattedAmount }}</p> @empty <p class="bx-title">{{ new Price(['price' => 0, 'currency' => $money]) }}</p> @endforelse
                </div>
                <a href="{{ route('account.credits') }}" wire:navigate><x-button.primary type="button" tabindex="-1">{{ __('bxcredit::t.top_up_now') }}</x-button.primary></a>
            </section>
            <section class="bx-box bx-stack is-last">
                <h2 class="bx-head">{{ __('bxcredit::t.history') }}</h2>
                @if ($moves->isEmpty()) <p class="bx-quiet">{{ __('bxcredit::t.none') }}</p> @else
                <ul class="bx-list">
                    @foreach ($moves as $one)
                        <li class="bx-row is-apart" style="flex-wrap: nowrap" wire:key="move-{{ $one->id }}">
                            <div class="min-w-0"><p>{{ __((in_array($one->kind, ['time', 'size', 'service', 'pot', 'pot_back'], true) ? 'bxcredit::w.kind_' : 'bxcredit::t.kind_').$one->kind) }}@if ($one->note && in_array($one->kind, ['time', 'size', 'service', 'pot', 'pot_back'], true)): <bdi>{{ $one->note }}</bdi>@endif@if ($one->invoice) <a class="bx-link" href="{{ route('invoices.show', $one->invoice) }}" wire:navigate><bdi>{{ $one->invoice->number ? '#'.$one->invoice->number : '#'.$one->invoice->id }}</bdi></a> @endif</p><time class="bx-quiet" datetime="{{ $one->created_at->toIso8601String() }}">{{ $one->created_at->isoFormat('LL') }}</time></div>
                            <p style="flex: none; font-weight: 600; font-variant-numeric: tabular-nums"><bdi>{{ $one->currency_code || ! $one->points ? $one->said() : __('bxcredit::t.n_points', ['n' => $one->said()]) }}</bdi></p>
                        </li>
                    @endforeach
                </ul>
                @if ($more) <div class="bx-fit"><x-button.secondary wire:click="more">{{ __('bxcredit::t.older') }}</x-button.secondary></div> @endif
                @endif
            </section>
        </div>
        <div class="bx-stack">
            <form class="bx-box bx-stack" wire:submit="redeem">
                <h2 class="bx-head">{{ __('bxcredit::t.have_card') }}</h2>
                <x-form.input name="code" :label="__('bxcredit::t.code')" wire:model="code" autocomplete="off" dir="ltr" maxlength="60" />
                @if ($asks && $fits->isNotEmpty())
                    <x-form.select name="service" :label="__('bxcredit::w.for_which')" wire:model="service"><option value="">{{ __('bxcredit::w.choose') }}</option>@foreach ($fits as $fit) <option value="{{ $fit->id }}">{{ $fit->label }} ({{ $fit->expires_at->isoFormat('LL') }})</option> @endforeach</x-form.select>
                @endif
                <div class="bx-fit"><x-button.primary type="submit" wire:loading.attr="disabled">{{ __('bxcredit::t.redeem') }}</x-button.primary></div>
            </form>
            @if ($collects || $mine)
                <form class="bx-box bx-stack" wire:submit="change">
                    <div class="bx-row is-apart"><h2 class="bx-head">{{ __('bxcredit::t.points') }}</h2><p style="font-weight: 700"><bdi>{{ number_format($mine) }}</bdi></p></div>
                    @if (! $worth) <p class="bx-quiet">{{ __('bxcredit::t.points_later') }}</p>
                    @elseif ($mine < $least) <p class="bx-quiet">{{ __('bxcredit::t.points_from', ['least' => number_format($least)]) }}</p>
                    @else
                        <x-form.input name="points" type="number" :min="$least" :max="$mine" :label="__('bxcredit::t.points_how')" wire:model="points" />
                        @if (count($worth) > 1) <x-form.select name="currency" :label="__('bxcredit::t.currency')" wire:model.live="currency">@foreach ($worth as $c => $rate) <option value="{{ $c }}">{{ $c }}</option> @endforeach</x-form.select> @endif
                        <p class="bx-quiet">{{ __('bxcredit::t.points_worth', ['points' => number_format($worth[$currency] ?? 0), 'amount' => (string) new Price(['price' => 1, 'currency' => \App\Models\Currency::find($currency)])]) }}</p>
                        <div class="bx-fit"><x-button.secondary type="submit" wire:loading.attr="disabled">{{ __('bxcredit::t.change') }}</x-button.secondary></div>
                    @endif
                </form>
            @endif
            @if ($bonuses->isNotEmpty())
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxcredit::t.bonus_head') }}</h2>
                    <ul class="bx-list">@foreach ($bonuses as $one) <li class="bx-row is-apart"><span>{{ __('bxcredit::t.bonus_from', ['amount' => (string) new Price(['price' => $one->from_amount, 'currency' => $money])]) }}</span><b><bdi>+ {{ $one->kind === 'percent' ? (float) $one->value.'%' : new Price(['price' => $one->value, 'currency' => $money]) }}</bdi></b></li> @endforeach</ul>
                </section>
            @endif
            @if ($cards->isNotEmpty())
                <section class="bx-box bx-stack"><h2 class="bx-head">{{ __('bxcredit::t.your_cards') }}</h2><p class="bx-quiet">{{ __('bxcredit::t.cards_care') }}</p>
                    <ul class="bx-list">@foreach ($cards as $one)
                        <li class="bx-stack is-close" wire:key="card-{{ $one->id }}">
                            <div class="bx-row is-apart"><b>{{ new Price(['price' => $one->amount, 'currency' => $one->currency]) }}</b><span class="bx-state {{ $one->state() === 'good' ? 'is-good' : '' }}">{{ __('bxcredit::t.state_'.$one->state()) }}</span></div>
                            <div class="bx-row is-apart"><bdi dir="ltr" style="font-variant-numeric: tabular-nums; user-select: all">{{ $open === $one->id ? $one->code : "\u{2026}".$one->tail }}</bdi><button type="button" class="bx-link" wire:click="show({{ $one->id }})">{{ __($open === $one->id ? 'bxcredit::t.hide' : 'bxcredit::t.show') }}</button></div>
                        </li>
                    @endforeach</ul>
                </section>
            @endif
        </div>
    </div>
    @endif
</div>
