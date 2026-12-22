{{-- The product node ({site}/#software) is emitted once by the layout: SeoUtils::softwareApplication(). --}}
<x-seo.webpage
    :name="__('marketing.home_title')"
    :description="__('marketing.home_description')"
    audience="Event organizers, venues, performers and community curators"
    keywords="event calendar, event ticketing, sell tickets online, zero platform fees, event management software, eventbrite alternative"
    :mentions="['Eventbrite', 'Luma', 'TicketLeap']"
/>
<x-seo.faq-schema :items="$faqs" />
@php
    $eventListItems = [];
    foreach ($discoverEvents as $discoverEvent) {
        if ($eventItemUrl = $discoverEvent->getGuestUrl()) {
            $eventListItems[] = ['@type' => 'ListItem', 'position' => count($eventListItems) + 1, 'url' => $eventItemUrl, 'name' => $discoverEvent->name];
        }
    }
@endphp
@if ($eventListItems)
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {!! \App\Services\Marketing\SeoUtils::jsonLd([
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'name' => 'Upcoming events on Event Schedule',
        'url' => url('/'),
        'itemListElement' => $eventListItems,
    ]) !!}
    </script>
@endif
