@php($theme = \App\Services\Mail\EmailTheme::account())
<x-email.layout :theme="$theme" :title="$topic" :preheader="__('messages.describe_mail3_intro')">
<x-email.heading>{{ __('messages.describe_mail3_title', ['topic' => $topic]) }}</x-email.heading>

<x-email.text>{{ __('messages.describe_mail3_intro') }}</x-email.text>

@if ($few)
<x-email.text>{{ __('messages.describe_mail3_few') }}</x-email.text>
@endif

<x-email.button :href="$url" arrow>{{ __('messages.describe_mail3_button') }}</x-email.button>

<x-slot:footer>
<x-email.footer>{{ __('messages.describe_mail3_why') }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
