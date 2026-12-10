{{-- Both App Update pages: the .htaccess and public/.user.ini the owner had edited, which the
     update that put this version in left as they were (App\Services\Updates\OwnersFiles), until the
     next update. A warning where this version changed the file, since the owner's copy lacks that
     change; a note otherwise. Paths and the version are left-to-right tokens on an RTL page. --}}
@php($ltr = fn (string $text) => '<bdi dir="ltr">'.e($text).'</bdi>')
@foreach ($kept_files as $kept)
    <x-page-notice :tone="$kept['changed'] ? 'warn' : 'info'">
        @if ($kept['changed'])
            {!! __('messages.app_update_kept_changed', ['file' => $ltr($kept['path']), 'version' => $ltr($version_installed), 'copy' => $ltr($kept['copy'])]) !!}
        @else
            {!! __('messages.app_update_kept', ['file' => $ltr($kept['path']), 'copy' => $ltr($kept['copy'])]) !!}
        @endif
    </x-page-notice>
@endforeach
