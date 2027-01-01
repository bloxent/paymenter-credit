@php $align = app()->getLocale() === 'ar' ? 'direction: rtl; text-align: right' : 'text-align: left'; @endphp
<x-mail.layout>
<div style="{{ $align }}">
<h1>{{ __('bxcredit::w.present_for', ['name' => $one->name]) }}</h1>
<p>{{ __('bxcredit::w.mail_text', ['from' => $one->from, 'amount' => $one->card->worth(), 'shop' => config('app.name')]) }}</p>
@if ($one->message)
<p style="white-space: pre-line; font-size: 17px"><em>{{ $one->message }}</em></p>
@endif
<div class="action"><a class="button button-blue" href="{{ $one->url() }}">{{ __('bxcredit::w.open_it') }}</a></div>
<p style="font-size: 13px">{{ __('bxcredit::w.present_care') }}</p>
</div>
</x-mail.layout>
