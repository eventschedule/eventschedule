@php($theme = \App\Services\Mail\EmailTheme::account())
<x-email.layout :theme="$theme" :title="__('messages.describe_mail2_other_subject')" :preheader="__('messages.describe_other_lead')">
<x-email.heading>{{ __('messages.describe_mail2_other_subject') }}</x-email.heading>

<x-email.text>{{ __('messages.describe_other_lead') }}</x-email.text>

<x-email.button :href="$start" arrow>{{ __('messages.describe_other_start') }}</x-email.button>

<x-email.text><x-email.link :href="$flyer">{{ __('messages.describe_other_flyer') }}</x-email.link></x-email.text>

<x-slot:footer>
<x-email.footer>{{ __('messages.describe_mail2_why') }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
