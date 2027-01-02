{{-- A request we do not take, and one that could not be made: the same page and the same words
     whatever the reason, because a reason is a hint to whoever was trying something. --}}
<x-setup.layout :title="__('messages.describe_other_title')">
<div class="wrap narrow">
    <h1>{{ __('messages.describe_other_title') }}</h1>
    <p class="lead">{{ __('messages.describe_other_lead') }}</p>
    @include('setup.partials.other-ways', ['class' => 'acts'])
    @if ($isTheirs && $words !== '')
    {{-- Theirs alone: what we did not take is shown to nobody who was only sent the link. --}}
    <div class="letter wrote">
        <h2 class="lab">{{ __('messages.describe_wrote') }}</h2>
        <p class="quote" dir="auto" data-wrote>{{ $words }}</p>
        <button class="text" type="button" data-copy-wrote data-copied="{{ __('messages.describe_copied') }}">{{ __('messages.copy') }}</button>
    </div>
    @endif
    <p class="fine">{!! __('messages.describe_other_help', ['link' => '<a class="inline" href="mailto:'.e(config('app.support_email')).'">'.e(__('messages.describe_other_write')).'</a>']) !!}</p>
</div>
</x-setup.layout>
