{{-- Send a photo, a video or a comment: the buttons and the form each opens, for the event or for one
     part of it ($fanPart, null for the event). The answer to what was sent stands here, in the
     form's place (event/partials/fan-answer), and a form that was refused is open again with what
     was typed in it.

     Without script the forms are simply there: the buttons that open them, and the drop area in
     front of the file field, are put away. --}}
@php
    $fanAnswer = session('fan_answer');
    $fanAnswered = is_array($fanAnswer) && ($fanAnswer['part'] ?? null) === ($fanPart ? \App\Utils\UrlUtils::encodeId($fanPart->id) : null);
    $fanRefused = $fanAnswered && ! session('message') ? $fanAnswer['kind'] : null;
@endphp
@once
<noscript><style {!! nonce_attr() !!}>
    .fan-forms [x-cloak], .fan-forms input[name="photo"] { display: block !important; }
    .fan-forms .fan-scripted { display: none !important; }
</style></noscript>
@endonce
<div class="fan-forms flex flex-wrap gap-3 {{ $fanPart ? 'mt-2' : '' }}" x-data="{ showVideo: {{ $fanRefused === 'video' ? 'true' : 'false' }}, showComment: {{ $fanRefused === 'comment' ? 'true' : 'false' }}, showPhoto: {{ $fanRefused === 'photo' ? 'true' : 'false' }}, dragging: false, photoPreview: null }">
  @if ($event->isFanPhotosEnabled() && ! $photoLimitReached)
  <button type="button" @click="showPhoto = !showPhoto; showVideo = false; showComment = false" class="fan-scripted accent-hover-btn inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-900 dark:text-white rounded-lg border">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
    {{ __('messages.add_photo') }}
  </button>
  @endif
  @if ($event->isFanVideosEnabled())
  <button type="button" @click="showVideo = !showVideo; showComment = false; showPhoto = false; showVideo && setTimeout(() => $refs.videoInput.focus(), 50)" class="fan-scripted accent-hover-btn inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-900 dark:text-white rounded-lg border">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
    {{ __('messages.add_video') }}
  </button>
  @endif
  @if ($event->isFanCommentsEnabled())
  <button type="button" @click="showComment = !showComment; showVideo = false; showPhoto = false; showComment && setTimeout(() => $refs.commentInput.focus(), 50)" class="fan-scripted accent-hover-btn inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-900 dark:text-white rounded-lg border">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg>
    {{ __('messages.add_comment') }}
  </button>
  @endif
  {{-- On its own line: the parent is a flex row of buttons, so the widget
       would otherwise be laid out as one of them. Outside the per-type @if blocks
       so it renders whenever any fan-content type is enabled. --}}
  @include('partials.fan-content-turnstile')
  @if ($fanAnswered)
  @include('event.partials.fan-answer')
  @endif
  @if ($event->isFanVideosEnabled())
  <div x-show="showVideo" x-cloak class="mt-2 w-full">
    <form method="POST" action="{{ route('event.submit_video', ['subdomain' => $role->subdomain, 'event_hash' => $event->hashedId()]) }}" class="flex flex-col gap-2">
      @csrf
      @if ($fanPart)
      <input type="hidden" name="event_part_id" value="{{ \App\Utils\UrlUtils::encodeId($fanPart->id) }}">
      @endif
      @if ($event->days_of_week && $date)
      <input type="hidden" name="event_date" value="{{ $date }}">
      @endif
      <input x-ref="videoInput" type="url" name="youtube_url" value="{{ $fanRefused === 'video' ? old('youtube_url') : '' }}" pattern="https?://(www\.)?((m\.)?youtube\.com|youtu\.be)/.+" title="{{ __('messages.invalid_youtube_url') }}" placeholder="{{ __('messages.paste_youtube_url') }}" class="w-full text-sm rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" required>
      @include('partials.fan-content-guest-fields')
      <button type="submit" class="self-start font-semibold text-sm px-4 py-2 rounded gk-fill-btn" style="background-color: var(--es-accent); color: var(--es-accent-text);">{{ __('messages.submit') }}</button>
    </form>
  </div>
  @endif
  @if ($event->isFanPhotosEnabled() && ! $photoLimitReached)
  <div x-show="showPhoto" x-cloak class="mt-2 w-full">
    <form method="POST" action="{{ route('event.submit_photo', ['subdomain' => $role->subdomain, 'event_hash' => $event->hashedId()]) }}" enctype="multipart/form-data" class="flex flex-col gap-2">
      @csrf
      @if ($fanPart)
      <input type="hidden" name="event_part_id" value="{{ \App\Utils\UrlUtils::encodeId($fanPart->id) }}">
      @endif
      @if ($event->days_of_week && $date)
      <input type="hidden" name="event_date" value="{{ $date }}">
      @endif
      <div @click="$refs.photoInput.click()"
           @dragover.prevent="dragging = true"
           @dragenter.prevent="dragging = true"
           @dragleave.prevent="dragging = false"
           @drop.prevent="dragging = false; if ($event.dataTransfer.files[0] && $event.dataTransfer.files[0].type.startsWith('image/')) { const f = $event.dataTransfer.files[0]; const dt = new DataTransfer(); dt.items.add(f); $refs.photoInput.files = dt.files; const r = new FileReader(); r.onload = e => photoPreview = e.target.result; r.readAsDataURL(f); }"
           class="fan-scripted rounded-lg border-2 border-dashed cursor-pointer transition-colors"
           :class="dragging ? '' : 'border-gray-300 dark:border-gray-600 hover:border-gray-400 dark:hover:border-gray-500'"
           :style="dragging ? 'border-color: var(--es-accent-readable)' : ''">
        <div x-show="!photoPreview" class="flex flex-col items-center justify-center py-6 text-gray-500 dark:text-gray-400">
          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mb-1" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
          <span class="text-sm hidden sm:inline">{{ __('messages.drag_photo_or_click') }}</span>
          <span class="text-sm sm:hidden">{{ __('messages.choose_from_library') }}</span>
        </div>
        <div x-show="photoPreview" class="fan-scripted relative p-2">
          <img :src="photoPreview" class="rounded-lg max-h-48 mx-auto object-cover">
          <button type="button" @click.stop="photoPreview = null; $refs.photoInput.value = ''; $refs.cameraInput.value = ''" class="absolute top-3 {{ $role->isRtl() ? 'left-3' : 'right-3' }} bg-black/60 hover:bg-black/80 text-white rounded-full w-6 h-6 flex items-center justify-center text-sm leading-none">&times;</button>
        </div>
      </div>
      <button type="button" x-show="!photoPreview" @click="$refs.cameraInput.click()"
              class="fan-scripted sm:hidden w-full inline-flex items-center justify-center gap-2 px-4 py-3 text-sm font-medium rounded-lg border-2 transition-colors"
              style="border-color: var(--es-accent-readable); color: var(--es-accent-readable)">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
        {{ __('messages.take_photo') }}
      </button>
      <input x-ref="cameraInput" type="file" accept="image/*" capture="environment" class="hidden"
             @change="if ($event.target.files[0]) { const f = $event.target.files[0]; const dt = new DataTransfer(); dt.items.add(f); $refs.photoInput.files = dt.files; const r = new FileReader(); r.onload = e => photoPreview = e.target.result; r.readAsDataURL(f); }">
      <input x-ref="photoInput" type="file" name="photo" accept="image/*" class="hidden" @change="if ($event.target.files[0]) { const r = new FileReader(); r.onload = e => photoPreview = e.target.result; r.readAsDataURL($event.target.files[0]); }">
      @include('partials.fan-content-guest-fields')
      <button x-show="photoPreview" type="submit" class="self-start font-semibold text-sm px-4 py-2 rounded gk-fill-btn" style="background-color: var(--es-accent); color: var(--es-accent-text);">{{ __('messages.upload_photo') }}</button>
    </form>
  </div>
  @endif
  @if ($event->isFanCommentsEnabled())
  <div x-show="showComment" x-cloak class="mt-2 w-full">
    <form method="POST" action="{{ route('event.submit_comment', ['subdomain' => $role->subdomain, 'event_hash' => $event->hashedId()]) }}" class="flex flex-col gap-2">
      @csrf
      @if ($fanPart)
      <input type="hidden" name="event_part_id" value="{{ \App\Utils\UrlUtils::encodeId($fanPart->id) }}">
      @endif
      @if ($event->days_of_week && $date)
      <input type="hidden" name="event_date" value="{{ $date }}">
      @endif
      <textarea x-ref="commentInput" name="comment" placeholder="{{ __('messages.write_a_comment') }}" maxlength="1000" class="w-full text-sm rounded border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" rows="2" required>{{ $fanRefused === 'comment' ? old('comment') : '' }}</textarea>
      @include('partials.fan-content-guest-fields')
      <button type="submit" class="font-semibold text-sm px-4 py-2 rounded self-start gk-fill-btn" style="background-color: var(--es-accent); color: var(--es-accent-text);">{{ __('messages.submit') }}</button>
    </form>
  </div>
  @endif
</div>
