{{-- Why an order or a sign-up was refused, at the top of the form it came back to, which is where
     the page opens. The layout toasts the same words: that toast stands down when the refusal is
     this form's own ($formRefused, event/show-guest) and the form is open, or a phone said it twice
     at once, and the sign-up form a second time under its last field. A cart's refusal leaves the
     form closed, and keeps its toast.

     v-pre: this is inside the form's Vue mount, and a refusal can name an event
     (TicketCheckoutController::refuseCartLeg()), where a mustache would be compiled. --}}
@if (session('error'))
@php
    if ($formRefused ?? false) {
        request()->attributes->set('pageFlashShown', array_merge(request()->attributes->get('pageFlashShown', []), ['error']));
    }
@endphp
<div v-pre role="alert" class="gk-note gk-note-bad mb-6">{{ session('error') }}</div>
@endif
