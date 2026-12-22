{{-- The sign again, over a wet floor, with a second box; then the bar that keeps the button in reach
     between the two. The page is the edge's one copy for everybody, so the bar is hidden from a
     signed-in visitor by the layout's es-auth-guest. --}}
<section class="hm-close hm-night" id="claim" data-hm-lit>
    <canvas class="hm-gl" aria-hidden="true"></canvas>
    <div class="hm-box" aria-hidden="true"><div class="hm-sign"><span>Your</span><span>Name</span></div></div>
    <div class="hm-claim" data-hm-claim>
        <h2>Leave the lights on.</h2>
        <label class="hm-vh" for="hm-name-again">What should the sign say?</label>
        <div class="hm-nb">
            <input id="hm-name-again" type="text" data-hm-name maxlength="60" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="Your studio, club or band">
            <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep><span data-hm-verb>Start free</span> {!! $hmArrow !!}</a>
        </div>
        <div class="hm-under">
            <bdi dir="ltr"><b data-hm-slug>your-name</b>{{ $home['suffix'] }}</bdi>
            <button type="button" class="hm-tl hm-save" data-hm-save>Save the picture</button>
        </div>
    </div>
</section>
<div class="hm-bar es-auth-guest" data-hm-bar>
    <b data-hm-shown>Your name</b>
    <button type="button" class="hm-cy" data-hm-cycle aria-label="Change the light"><i></i></button>
    <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep><span data-hm-verb>Start free</span> {!! $hmArrow !!}</a>
</div>
