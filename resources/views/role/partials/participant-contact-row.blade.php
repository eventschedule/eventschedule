{{-- One contact on a schedule's booking details (role/participant-booking). $i is the row's key
     in the post (`__INDEX__` in the template the page copies for a new row); $folded hides a row
     past the fourth until "Show all" is pressed. Every value is somebody's own text: printed as
     an attribute, never as a text node. --}}
@php
    $contact = is_array($contact) ? $contact : [];
    $v = fn (string $key) => (string) ($contact[$key] ?? '');
    $id = 'participant-contact-'.$i;
@endphp
<fieldset class="participant-contact participant-contact-card{{ $folded ? ' is-folded' : '' }}">
    <legend class="sr-only">{{ __('messages.participant_booking_contact') }}@if (($number ?? '') !== '') {{ $number }}@endif</legend>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <x-input-label for="{{ $id }}-label" :value="__('messages.participant_booking_contact_label')" optional />
            <x-text-input id="{{ $id }}-label" name="contacts[{{ $i }}][label]" type="text" class="mt-1 block w-full" maxlength="100" list="participant-contact-labels" autocomplete="off" :value="$v('label')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.label')" />
        </div>
        <div>
            <x-input-label for="{{ $id }}-name" :value="__('messages.name')" optional />
            <x-text-input id="{{ $id }}-name" name="contacts[{{ $i }}][name]" type="text" class="mt-1 block w-full" maxlength="255" autocomplete="off" :value="$v('name')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.name')" />
        </div>
        <div>
            <x-input-label for="{{ $id }}-organisation" :value="__('messages.participant_booking_organisation')" optional />
            <x-text-input id="{{ $id }}-organisation" name="contacts[{{ $i }}][organisation]" type="text" class="mt-1 block w-full" maxlength="255" list="participant-organisations" autocomplete="off" data-contact-organisation :value="$v('organisation')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.organisation')" />
        </div>
        <div>
            <x-input-label for="{{ $id }}-email" :value="__('messages.email')" optional />
            <x-text-input id="{{ $id }}-email" name="contacts[{{ $i }}][email_address]" type="email" dir="ltr" class="mt-1 block w-full" maxlength="255" autocomplete="off" data-contact-field="email_address" :value="$v('email_address')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.email_address')" />
        </div>
        <div>
            <x-input-label for="{{ $id }}-phone" :value="__('messages.phone')" optional />
            <x-text-input id="{{ $id }}-phone" name="contacts[{{ $i }}][phone]" type="tel" dir="ltr" class="mt-1 block w-full" maxlength="100" autocomplete="off" data-contact-field="phone" :value="$v('phone')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.phone')" />
        </div>
        <div>
            <x-input-label for="{{ $id }}-website" :value="__('messages.website')" optional />
            <x-text-input id="{{ $id }}-website" name="contacts[{{ $i }}][website]" type="url" dir="ltr" class="mt-1 block w-full" maxlength="1000" placeholder="https://" autocomplete="off" data-contact-field="website" :value="$v('website')" />
            <x-input-error class="mt-1" :messages="$errors->get('contacts.'.$i.'.website')" />
        </div>
    </div>
    @if ($v('email_address') !== '' || $v('phone') !== '')
    <div class="mt-2 flex flex-wrap gap-4 text-sm">
        @if ($v('email_address') !== '')
        <x-link href="mailto:{{ $v('email_address') }}"><bdi dir="ltr" v-pre>{{ $v('email_address') }}</bdi></x-link>
        @endif
        @if ($v('phone') !== '')
        <x-link href="tel:{{ preg_replace('/[^0-9+]/', '', $v('phone')) }}"><bdi dir="ltr" v-pre>{{ $v('phone') }}</bdi></x-link>
        @endif
    </div>
    @endif
    <div class="mt-2 text-end">
        <button type="button" class="event-link is-danger" data-contact-remove>{{ __('messages.remove') }}</button>
    </div>
</fieldset>
