@php($theme = \App\Services\Mail\EmailTheme::account())
{{-- Nothing of what was sent is in here: nobody has shown this address to be theirs (App\Mail\SetupCode). --}}
<x-email.layout :theme="$theme" :title="__('messages.describe_mail1_title')" :preheader="($code ? $code.' - ' : '').__('messages.describe_mail1_title')">
<x-email.heading>{{ __('messages.describe_mail1_title') }}</x-email.heading>

<x-email.text>{{ $code ? __('messages.describe_mail1_intro') : __('messages.describe_mail1_intro_sign_in') }}</x-email.text>

@if ($code)
<x-email.highlight :value="$code" :caption="__('messages.signup_code_expires_short')" large :group="3" ltr />
@endif

<x-email.button :href="$url" arrow>{{ $code ? __('messages.describe_mail1_button') : __('messages.describe_mail1_button_sign_in') }}</x-email.button>

<x-email.text>{{ __('messages.describe_mail1_then') }}</x-email.text>

<x-slot:footer>
<x-email.footer>{{ __('messages.describe_mail1_not_you') }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
