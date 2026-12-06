{{-- A release waiting for this selfhost install, for whoever may install it
     (App\View\Dashboard\DashboardPage::appUpdate()): where an admin lands, which is not /admin.
     Informational, not a problem: the page it links has the button, or says how this install is
     updated (a git checkout, a Docker image) or what stands in the way. It can be
     hidden until the next version (a POST, AppUpdateService::hideCardFor()); the App Update pages
     and the System tab's badge still say it. Versions are left-to-right tokens in any language. --}}
@php($ltrVersion = fn (string $version) => '<bdi dir="ltr">'.e($version).'</bdi>')
<x-page-notice tone="info">
    <p class="font-semibold">{!! __('messages.app_update_is_available', ['version' => $ltrVersion($appUpdate['version'])]) !!}</p>
    <p>
        {!! __($appUpdate['one_click'] ? 'messages.app_update_card_body' : 'messages.app_update_card_body_how', ['installed' => $ltrVersion($appUpdate['installed'])]) !!}
        <x-link :href="$appUpdate['notes']" target="_blank">{!! __('messages.app_update_whats_new', ['version' => $ltrVersion($appUpdate['version'])]) !!}</x-link>
    </p>
    <x-slot name="action">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <form method="POST" action="{{ route('home.app_update_hide') }}">
                @csrf
                <input type="hidden" name="version" value="{{ $appUpdate['version'] }}">
                <button type="submit" class="ap-text-action">{{ __('messages.app_update_card_dismiss') }}</button>
            </form>
            <x-link :href="$appUpdate['url']">{{ __('messages.app_update_card_action') }}</x-link>
        </div>
    </x-slot>
</x-page-notice>
