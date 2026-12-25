{{--
    One line for every way in, email, Google and Facebook alike, under the button: pressing on is
    the consent (the owner's decision of 2026-12-25, which retired the sign-up form's tick box).
    RegisterUser and SocialAuthController record terms_accepted_at on the account. Both documents
    are replaceable by the operator, so policy_url() resolves them, never marketing_url().
--}}
<p class="auth-split-terms" data-terms-line>
    {!! str_replace([':terms', ':privacy'], [
        '<a href="' . policy_url('terms') . '" target="_blank">' . __('messages.terms_of_service') . '</a>',
        '<a href="' . policy_url('privacy') . '" target="_blank">' . __('messages.privacy_policy') . '</a>'
    ], __('messages.by_continuing_you_accept')) !!}
</p>
