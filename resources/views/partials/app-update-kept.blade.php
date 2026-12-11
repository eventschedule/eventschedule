{{-- Both App Update pages: the .htaccess and public/.user.ini the owner had edited, which the
     update that put this version in left as they were (App\Services\Updates\OwnersFiles), until the
     next update. A warning where this version changed the file, since the owner's copy lacks that
     change; a note otherwise. A file the updater of the version before replaced and that could not
     be put back (`failed`) is a warning naming where the owner's copy is; one it put back (`put_back`)
     says it was replaced and then put back, never that it was kept as it was. Paths and the version are
     left-to-right tokens on an RTL page. --}}
@php($ltr = fn (string $text) => '<bdi dir="ltr">'.e($text).'</bdi>')
@foreach ($kept_files as $kept)
    <x-page-notice :tone="$kept['changed'] || ! empty($kept['failed']) ? 'warn' : 'info'">
        @if (! empty($kept['failed']))
            {!! __('messages.app_update_put_back_failed', ['file' => $ltr($kept['path']), 'copy' => $ltr($kept['copy'])]) !!}
        @elseif (! empty($kept['put_back']) && $kept['changed'])
            {!! __('messages.app_update_put_back_changed', ['file' => $ltr($kept['path']), 'version' => $ltr($version_installed), 'copy' => $ltr($kept['copy'])]) !!}
        @elseif (! empty($kept['put_back']))
            {!! __('messages.app_update_put_back', ['file' => $ltr($kept['path']), 'copy' => $ltr($kept['copy'])]) !!}
        @elseif ($kept['changed'])
            {!! __('messages.app_update_kept_changed', ['file' => $ltr($kept['path']), 'version' => $ltr($version_installed), 'copy' => $ltr($kept['copy'])]) !!}
        @else
            {!! __('messages.app_update_kept', ['file' => $ltr($kept['path']), 'copy' => $ltr($kept['copy'])]) !!}
        @endif
    </x-page-notice>
@endforeach
