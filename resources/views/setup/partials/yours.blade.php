{{-- What the visitor sent, as they sent it: text, and their own pictures behind the page's secret. --}}
@if ($words !== '')
<p class="quote" dir="auto">{{ $words }}</p>
@endif
@if ($pictures)
<ul class="thumbs">
@foreach ($pictures as $picture)
    <li><img src="{{ route('setup.picture', [$secret, $picture]) }}" alt="{{ __('messages.describe_picture_alt', ['number' => $loop->iteration]) }}" width="64" height="64"></li>
@endforeach
</ul>
@endif
