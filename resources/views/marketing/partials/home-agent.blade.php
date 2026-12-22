{{-- Custom, beside Bold and Calm: the page as an AI agent designs it, through Custom CSS. The brief is
     the one the guide gives (schedule-styling#ai-agent), and each wish dresses the page in the frame
     (home-skin-styles) with nothing Custom CSS on a real page could not do. --}}
<div class="hm-agent" data-hm-agent hidden>
    <div>
        <h3>Have your AI design it.</h3>
        <p>Copy the brief, give it to your AI, and paste what it writes into your page. Part of Pro, {{ $home['pro'] }} a month. You start in Calm and add the design after. <a class="hm-tl" href="{{ marketing_url('/docs/schedule-styling#ai-agent') }}">How it works</a></p>
    </div>
    <div class="hm-agent-box">
        <p>Make my page look like</p>
        <div class="hm-wishes" role="group" aria-label="What should it look like?">
            @foreach ($home['wishes'] as $hmSkin => $hmWish)
            <button type="button" data-hm-skin="{{ $hmSkin }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $hmWish }}</button>
            @endforeach
        </div>
        <button type="button" class="hm-btn" data-hm-brief>Copy the brief</button>
    </div>
</div>
