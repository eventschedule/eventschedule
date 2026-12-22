{{-- The box for a name once more; then the bar that keeps the button in reach between the two. The page is the edge's one copy for everybody, so the bar is hidden from a
     signed-in visitor by the layout's es-auth-guest. --}}
<section class="hm-close hm-night" id="claim">
    <div class="hm-claim" data-hm-claim>
        <h2>Leave the lights on.</h2>
        <label class="hm-vh" for="hm-name-again">Put your name up</label>
        <div class="hm-nb">
            <input id="hm-name-again" type="text" data-hm-name maxlength="60" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="Your studio, club or band">
            <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep>Start free</a>
        </div>
        <div class="hm-under">
            <bdi dir="ltr"><b data-hm-slug>your-name</b>{{ $home['suffix'] }}</bdi>
        </div>
    </div>
</section>
<div class="hm-bar es-auth-guest" data-hm-bar>
    <b data-hm-shown>Your name</b>
    <button type="button" class="hm-cy" data-hm-cycle aria-label="Change the light"><i></i></button>
    <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep>Start free</a>
</div>
