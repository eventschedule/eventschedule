{{-- The links beside a schedule's name, as its page has them. --}}
<div class="hm-soc">
    @foreach (['Instagram' => 'https://instagram.com', 'Facebook' => 'https://facebook.com', 'YouTube' => 'https://youtube.com', 'TikTok' => 'https://tiktok.com'] as $hmSite => $hmLink)
        <button type="button" data-hm-social="{{ $hmSite }}" aria-label="{{ $hmSite }}" title="{{ $hmSite }}"><x-url-icon class="hm-soc-i" color="currentColor">{{ $hmLink }}</x-url-icon></button>
    @endforeach
</div>
