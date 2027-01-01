{{-- Said once, on the page a buyer lands on when Stripe could not vouch for their return
     (PaymentReturns::flashConfirming()): $page is the event, or the schedule whose gift card it was.
     The same words whatever became of the sale, and no more than this. --}}
@if (\App\Http\Sessions\PaymentReturns::isConfirming($page))
<p data-payment-confirming role="status" class="gk-note gk-note-ok" style="margin: 0 0 1.25rem">{{ __('messages.'.(\App\Services\Mail\InstallMail::sends() ? '' : 'no_mail_').($page instanceof \App\Models\Event ? 'payment_confirming_ticket' : 'payment_confirming_card')) }}</p>
@endif
