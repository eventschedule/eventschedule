{{-- The step after sending: is this your email? What it is drawn from is App\View\Setups\SetupPage.
     Opening it confirms nothing, also from the mail's button, which only fills the code in. --}}
<x-setup.layout :title="__('messages.describe_confirm_tab')">
<div class="wrap two">
    <div class="one-thing">
        <h1>{{ __('messages.describe_confirm_title') }}</h1>
        <form method="POST" action="{{ route('setup.confirm', $secret) }}" id="setup-start">
            @csrf
            @if ($isTheirs)
            <p class="lead">{!! __('messages.describe_confirm_lead_signed_in', ['email' => '<b><bdi>'.e($email).'</bdi></b>']) !!}</p>
            <div class="coderow alone"><button class="btn go" type="submit">{{ __('messages.describe_confirm_start') }}</button></div>
            @else
            <p class="lead">{!! __('messages.describe_confirm_lead', ['email' => '<b><bdi>'.e($email).'</bdi></b>']) !!}</p>
            <label class="lab" for="code">{{ __('messages.describe_confirm_code') }}</label>
            <div class="coderow" dir="ltr">
                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="000 000" required data-code @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                <button class="btn go" type="submit">{{ __('messages.describe_confirm_start') }}</button>
            </div>
            @endif
            @foreach ($errors->get('code') as $message)
            <p class="wrong" role="alert" id="code-error">{{ $message }}</p>
            @endforeach
            @unless ($isTheirs)<p class="news">{{ __('messages.describe_confirm_account') }}</p>@endunless
            <p class="fine">{!! __('messages.describe_confirm_terms', [
                'terms' => '<a class="inline" target="_blank" rel="noopener" href="'.e(policy_url('terms')).'">'.e(__('messages.terms_of_service')).'</a>',
                'privacy' => '<a class="inline" target="_blank" rel="noopener" href="'.e(policy_url('privacy')).'">'.e(__('messages.privacy_policy')).'</a>',
            ]) !!}</p>
        </form>
        @unless ($isTheirs)
        <div class="no-code">
            <b>{{ __('messages.describe_confirm_no_code') }}</b>
            @if (session('setup_sent'))
            <p class="said" role="status">{{ __('messages.describe_confirm_sent') }}</p>
            @else
            <form method="POST" action="{{ route('setup.again', $secret) }}">@csrf<button class="text" type="submit">{{ __('messages.describe_confirm_again') }}</button></form>
            @endif
            <details class="other" @if ($errors->has('email')) open @endif>
                <summary class="text">{{ __('messages.describe_confirm_other') }}</summary>
                <form method="POST" action="{{ route('setup.again', $secret) }}">
                    @csrf
                    <label class="lab" for="email">{{ __('messages.describe_confirm_other_label') }}</label>
                    <div class="otherrow">
                        <input id="email" name="email" type="email" inputmode="email" autocomplete="email" maxlength="255" required value="{{ old('email') }}" dir="ltr">
                        <button class="btn quiet" type="submit">{{ __('messages.describe_confirm_other_send') }}</button>
                    </div>
                    @foreach ($errors->get('email') as $message)
                    <p class="wrong" role="alert">{{ $message }}</p>
                    @endforeach
                </form>
            </details>
            <a class="text" href="{{ route('setup.sign_in', $secret) }}">{{ __('messages.describe_confirm_sign_in') }}</a>
        </div>
        @endunless
    </div>
    <div class="letter">
        @if ($showsSent)
        <h2 class="lab">{{ __('messages.describe_yours') }}</h2>
        @include('setup.partials.yours')
        @endif
        <div @class(['more', 'is-first' => ! $showsSent])>
            <label class="lab" for="else">{{ __('messages.describe_more_any') }}</label>
            <textarea id="else" name="else" form="setup-start" rows="2" maxlength="1000" dir="auto" placeholder="{{ __('messages.describe_more_any_hint') }}">{{ old('else') }}</textarea>
        </div>
    </div>
</div>
</x-setup.layout>
