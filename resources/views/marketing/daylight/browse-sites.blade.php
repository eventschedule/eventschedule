@use('App\Services\Marketing\BrowseWall')
@use('App\View\Marketing\BrowsePage')
{{-- /browse?show=network: every listing other sites share, 24 at a time. Plain GET filters, so the
     view can be shared; `language`, not `lang`, which also sets the page's own. --}}
<section class="wrap nets" style="padding-top: 40px">
<form method="get" action="{{ $here }}" class="sites-by">
<input type="hidden" name="show" value="network">
@if ($federatedInstance !== '')<input type="hidden" name="instance" value="{{ $federatedInstance }}">@endif
<label for="federated-country" class="sr">{{ __('messages.federation_filter_all_countries') }}</label>
<select id="federated-country" name="country" data-auto-submit>
<option value="">{{ __('messages.federation_filter_all_countries') }}</option>
@foreach ($federatedCountries as $code)<option value="{{ $code }}" @selected($federatedCountry === $code)>{{ \App\Utils\CountryUtils::getName($code) ?: $code }}</option>@endforeach
</select>
<label for="federated-language" class="sr">{{ __('messages.federation_filter_all_languages') }}</label>
<select id="federated-language" name="language" data-auto-submit>
<option value="">{{ __('messages.federation_filter_all_languages') }}</option>
@foreach ($federatedLanguages as $code)<option value="{{ $code }}" @selected($federatedLanguage === $code)>{{ isset(config('app.supported_languages')[$code]) ? __('messages.'.config('app.supported_languages')[$code]) : $code }}</option>@endforeach
</select>
<noscript><button class="btn quiet sm" type="submit">{{ __('messages.filter') }}</button></noscript>
<p>@if ($federatedInstance !== '')@if ($instanceListing)From <bdi dir="ltr">{{ $instanceListing->sourceHost() }}</bdi>, {{ $federatedTotal }} {{ $federatedTotal === 1 ? 'event' : 'events' }}. @endif<a class="inline" href="{{ $networkUrl }}">Show all sites</a>@else Run your own copy of Event Schedule? <a class="inline" href="{{ $shareGuide }}">Share your events here</a>@endif</p>
</form>
@if ($tiles->isEmpty())
<p class="lead" style="margin-top: 40px">@if ($filtered){{ __('messages.federation_browse_no_results') }} <a class="inline" href="{{ $networkUrl }}">Show every site, country and language</a>@else No other sites have events on right now. <a class="inline" href="{{ $here }}">See all events</a>@endif</p>
@else
<div class="covers">@foreach ($tiles as $tile)@include('marketing.daylight.poster', ['site' => true, 'admin' => $browseAdmin, 'eager' => $loop->index < 5])@endforeach</div>
@if ($nextHash && $federatedLimit < BrowsePage::NETWORK_VIEW_CAP)
<a class="btn quiet" href="{{ request()->fullUrlWithQuery(['federated_limit' => $federatedLimit + BrowseWall::LIMIT]) }}#l-{{ $nextHash }}" style="margin-top: 32px">{{ __('messages.federation_show_more') }}</a>
@elseif ($nextHash)
<p style="margin-top: 32px">{{ $federatedTotal }} events in all. Pick a country to narrow it.</p>
@endif
@endif
</section>
