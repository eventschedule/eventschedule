@php $graphicLang = $role->displayLanguageCode(); @endphp
<div class="min-h-screen p-8">
    <div class="max-w-7xl mx-auto">

        @if($role->profile_image_url)
            <div class="flex justify-center pb-6">
                <img src="{{ $role->profile_image_url }}" 
                        alt="{{ $role->translatedName() }}" 
                        class="w-24 h-24 rounded-lg object-cover shadow-lg">
            </div>
        @endif
     
        <!-- Events Grid -->
        <div class="grid gap-5">
            @php
                // Filter out events without flyers/images
                $displayEvents = collect($events)->filter(function($event) {
                    if (!$event->getImageUrl()) return false;
                    if ($event->starts_at > now()) return true;
                    return $event->duration >= 24 && $event->getEndDateTime()->isAfter(now());
                });
                $displayEvents = $displayEvents->take(9);
            @endphp

            @foreach($displayEvents as $index => $event)
                @php
                    $graphicName = $event->nameInLanguage($graphicLang, $role ?? null);
                    $graphicVenue = $event->getVenueDisplayName(true, $graphicLang);
                @endphp
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl dark:shadow-gray-900/50 overflow-hidden transform hover:scale-[1.02] transition-all duration-300 hover:shadow-2xl dark:hover:shadow-gray-900/70">
                    <div class="flex {{ is_rtl() ? 'flex-row' : 'flex-row-reverse' }} min-h-0">

                        <!-- Event Image Section -->
                        <div class="w-52 h-52 flex-shrink-0 relative overflow-hidden">
                            <img src="{{ $event->getImageUrl() }}" 
                                 alt="{{ $graphicName }}" 
                                 class="w-full h-full object-cover object-center">
                            <!-- Gradient Overlay -->
                            <div class="absolute inset-0 bg-gradient-to-t from-black/20 to-transparent"></div>
                        </div>

                        <!-- Event Details Section -->
                        <div class="flex-1 p-8 flex flex-col justify-between min-w-0">
                            <!-- Event Info -->
                            <div class="space-y-4">
                                <!-- Event Name -->
                                <div class="pt-1">
                                    <h3 class="text-3xl font-bold text-gray-900 dark:text-gray-100 leading-tight truncate" 
                                        title="{{ $graphicName }}"
                                        dir="{{ content_dir_for_language($graphicName, $graphicLang) }}">
                                        <x-user-text>{{ $graphicName }}</x-user-text>
                                    </h3>
                                </div>

                                <!-- Venue -->
                                <div class="pt-1 flex items-center space-x-3 {{ is_rtl() ? 'space-x-reverse' : '' }}">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center">
                                        <svg class="w-4 h-4 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                    </div>
                                    <p class="text-lg text-gray-700 dark:text-gray-300 font-medium" dir="{{ content_dir_for_language($graphicVenue, $graphicLang) }}">
                                        <x-user-text>{{ $graphicVenue }}</x-user-text>
                                    </p>
                                </div>
                                
                                <!-- Date & Time -->
                                <div class="flex items-center space-x-3 {{ is_rtl() ? 'space-x-reverse' : '' }}">
                                    <div class="w-8 h-8 bg-gray-100 dark:bg-gray-700 rounded-full flex items-center justify-center">
                                        <svg class="w-4 h-4 text-gray-600 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                    </div>
                                    <p class="text-lg text-gray-700 dark:text-gray-300 font-medium">
                                        {{ $event->localStartsAt(true) }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- QR Code Section -->
                        <div class="w-42 h-52 flex-shrink-0 p-6 bg-gray-50 dark:bg-gray-700 flex items-center justify-center">
                            @php
                                $dataUri = \App\Services\Media\QrCodeUtils::dataUri($event->getGuestUrl($role->subdomain));
                            @endphp
                            
                            <div class="text-center">
                                <img src="{{ $dataUri }}" 
                                     alt="QR Code for {{ $event->title }}" 
                                     class="w-32 h-32 mx-auto">
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @php
            // The address the schedule hands out (ScheduleUrls::handedOutCustomDomain()), the subdomain when a
            // domain it is served on is not its main address, else its own website.
            $graphicAddress = (new \App\Services\Schedules\ScheduleUrls($role))->handedOutCustomDomain()
                ?? ((new \App\Services\Schedules\ScheduleUrls($role))->servesOnCustomDomain() ? $role->getGuestUrl() : null)
                ?? $role->website;
        @endphp
        @if($graphicAddress)
            <div class="text-center pt-10">
                <div class="flex items-center justify-center gap-4">
                    <p class="text-white dark:text-gray-100 text-2xl font-bold">
                        {{ \App\Services\Links\WebAddresses::clean($graphicAddress) }}
                    </p>
                </div>
            </div>
        @endif
    </div>
</div>
