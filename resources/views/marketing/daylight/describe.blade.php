{{-- "Describe it": the box at the top of the homepage, and the two other ways under it. Drawn only while
     App\Services\Setups\DescribeIt is on. $describe is App\View\Marketing\DescribeBox; what the box does
     is resources/js/pages/daylight/describe.js. With no script only "Create an account" is left. --}}
<form class="setbox needs-scripts" data-setbox novalidate>
<x-daylight.squares lit="1,3 -6,1 5,0" />
<div class="paper">
<label class="sr" for="words">What should your schedule do?</label>
<textarea id="words" name="words" rows="2" dir="auto" maxlength="{{ \App\Services\Setups\DescribeIt::MAX_WORDS }}" placeholder="What is on, when and where, and how people book or pay." data-words></textarea>
<ul class="thumbs" data-thumbs hidden></ul>
<div class="tools">
<input id="pictures" class="sr" type="file" accept="image/*" multiple data-pictures>
<label class="add" for="pictures"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"></rect><circle cx="8.700" cy="9.500" r="1.600"></circle><path d="M4 17.500l5.200-4.700 3.600 3.200 3-2.600 4.200 3.700"></path></svg><span>Add pictures</span></label>
<div class="try"><span>Try one</span><div class="tries">
@foreach ($describe['examples'] as $key => $example)
<button type="button" class="tryit" data-example="{{ $key }}">@if ($example['pictures'])<span class="stack" aria-hidden="true">@foreach ($example['pictures'] as $picture)<img src="{{ $picture }}" alt="" width="24" height="24" loading="lazy">@endforeach</span>@endif{{ $example['label'] }}</button>
@endforeach
</div></div>
<div class="helps"><span>It helps to say</span><ul>
@foreach (['what' => 'what it is', 'when' => 'when', 'where' => 'where', 'price' => 'the price'] as $key => $help)
<li data-help="{{ $key }}"><svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"></path></svg><span>{{ $help }}</span></li>
@endforeach
</ul></div>
</div>
<div class="dropped" aria-hidden="true"><b>Drop your pictures here</b><span>Logo, photos, flyers, a timetable, a price list</span></div>
</div>
<x-honeypot />
<div class="send">
<div class="to"><label class="sr" for="setup-email">Your email</label><input id="setup-email" name="email" type="email" inputmode="email" autocomplete="email" autocapitalize="none" spellcheck="false" maxlength="255" placeholder="Your email" data-email></div>
<button class="btn white" type="submit" data-send>Set it up for me<span class="beats" aria-hidden="true"><i></i><i></i><i></i></span></button>
</div>
<div data-setbox-captcha></div>
<p class="sr" role="status" data-sending></p>
<p class="still" data-still hidden>Still sending your pictures</p>
<p class="oops" role="alert" data-oops hidden></p>
<p class="small" data-small>Free, no card needed. Nothing goes public until you say so. <a href="{{ policy_url('privacy') }}#describe-it">Google's AI</a> reads what you send.</p>
<p class="small" data-small-pictures hidden>Free, no card needed. Nothing goes public until you say so. <a href="{{ policy_url('privacy') }}#describe-it">Google's AI</a> reads your words and pictures. Only add pictures you may use.</p>
</form>
<div class="doors" role="group" aria-label="Or start another way" data-doors>
<button class="door needs-scripts" type="button" data-door-flyer><b>Upload a flyer</b><span>For one event. AI reads the date, place and price.</span></button>
<a class="door" href="{{ app_url('/sign_up') }}"><b>Create an account</b><span>Set it up yourself in under 2&nbsp;minutes.</span></a>
</div>
<script type="application/json" id="describe-config" {!! nonce_attr() !!}>@json($describe['island'])</script>
