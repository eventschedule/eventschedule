{{-- Brings the answer to what somebody sent (event/partials/fan-answer) into view and reads it out,
     once whatever else draws the page has drawn it. --}}
@if (request()->attributes->get('fanAnswerShown'))
<script {!! nonce_attr() !!}>
document.addEventListener('DOMContentLoaded', function () {
    var answer = document.getElementById(@json(\App\Services\Events\FanContentLanding::ANSWER));
    if (! answer) return;
    answer.scrollIntoView({ block: 'center' });
    answer.focus({ preventScroll: true });
});
</script>
@endif
