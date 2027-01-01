{{-- Where somebody is sent to set this install's email up: the page in the admin portal for whoever
     runs it, the guide for anybody else (App\Services\Mail\InstallMail::setupUrl()). --}}
@if (\App\Services\Mail\InstallMail::isSetUpHere())
<x-link :href="\App\Services\Mail\InstallMail::setupUrl()" {{ $attributes }}>{{ \App\Services\Mail\InstallMail::setupLabel() }}</x-link>
@else
<x-link :href="\App\Services\Mail\InstallMail::setupUrl()" target="_blank" {{ $attributes }}>{{ \App\Services\Mail\InstallMail::setupLabel() }}</x-link>
@endif
