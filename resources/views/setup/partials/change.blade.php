{{-- What should be different, said in words, beside the page it is about. --}}
<div class="part" id="change">
    @if ($closed)
    <h2>{{ __('messages.describe_change') }}</h2>
    <p><a class="text" href="{{ $form }}">{{ __('messages.edit_schedule') }}</a></p>
    @else
    <h2><label for="change-words">{{ __($isEmpty ? 'messages.describe_what_when' : 'messages.describe_change_title') }}</label></h2>
    @if ($state === 'live')<p>{{ __('messages.describe_change_live') }}</p>@endif
    @if ($canUndo)
    <form class="did" method="post" action="{{ route('setup.undo', $secret) }}">
        @csrf
        <p role="status" data-did="{{ __('messages.describe_changed_marked') }}">{{ __('messages.describe_changed') }}</p>
        <button class="text">{{ __('messages.describe_undo') }}</button>
    </form>
    @endif
    <form class="change" method="post" action="{{ route('setup.change', $secret) }}">
        @csrf
        <textarea id="change-words" name="change" rows="2" data-grows maxlength="1000" required dir="auto" placeholder="{{ $isEmpty ? __('messages.describe_what_when_hint') : $hint }}" @error('change') aria-invalid="true" aria-describedby="change-wrong" @enderror>{{ old('change') }}</textarea>
        @error('change')<p class="wrong" id="change-wrong" role="alert">{{ $message }}</p>@enderror
        @if ($notDone)<p class="wrong" role="status" data-not-done>{{ __('messages.describe_change_not') }}</p>@endif
        <div class="change-row"><a class="text" href="{{ $form }}">{{ __('messages.describe_change_self') }}</a><button class="btn {{ $isEmpty ? 'go' : 'quiet' }}">{{ __($isEmpty ? 'messages.describe_add_it' : 'messages.describe_change_send') }}</button></div>
    </form>
    @endif
</div>
