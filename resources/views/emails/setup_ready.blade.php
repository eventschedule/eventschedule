@php($theme = \App\Services\Mail\EmailTheme::owner($role))
<x-email.layout :theme="$theme" :title="$title" :preheader="__('messages.describe_mail2_preheader')">
@if ($photo)
<x-slot:hero><!--[if !mso]><!--><img src="{{ $photo }}" width="598" alt="" style="display: block; width: 100%; max-width: 598px; height: auto; border: 0; border-radius: 15px 15px 0 0;"><!--<![endif]--></x-slot:hero>
@endif
<x-email.heading>{{ $title }}</x-email.heading>

<x-email.text>{{ __('messages.describe_mail2_intro') }}</x-email.text>

@if ($rows)
<x-email.section :label="__('messages.upcoming_events')" />
<x-email.list :items="$rows" />
@endif

<x-email.button :href="$url" arrow>{{ __('messages.describe_mail2_button') }}</x-email.button>

@if ($check)
<x-email.section :label="__('messages.describe_check_title')" />
<x-email.list :items="$check" />
@endif

@if ($leftOut !== '')
<x-email.text>{{ __('messages.describe_mail2_left_out', ['list' => $leftOut]) }}</x-email.text>
@endif

<x-email.text>{{ __('messages.describe_mail2_change') }}</x-email.text>

<x-slot:footer>
<x-email.footer>{{ __('messages.describe_mail2_why') }}</x-email.footer>
</x-slot:footer>
</x-email.layout>
