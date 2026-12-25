{{-- "Pick your link": a plain GET form, so it works before any script does. What is typed is the
     schedule's name on the sign-up page (RegisteredUserController, ?schedule=). --}}
@props(['id' => 'claim', 'label' => 'Pick your link', 'button' => 'Start for free', 'onBlue' => true])
<form {{ $attributes->class(['on-blue' => $onBlue]) }} action="{{ app_url('/sign_up') }}" method="get" data-claim-form>
    <label for="{{ $id }}" style="display: block; margin-bottom: 10px; font-size: 16px; font-weight: 600">{{ $label }}</label>
    <div class="claim">
        <div class="field"><input id="{{ $id }}" name="schedule" type="text" placeholder="your-name" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" data-claim><span class="mono">{{ \App\View\Marketing\HomePage::suffix() }}</span></div>
        <button class="btn go" type="submit">{{ $button }}</button>
    </div>
    {{ $slot }}
</form>
