<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>

<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
    <channel>
        <title>{{ htmlspecialchars($role->name, ENT_XML1, 'UTF-8') }}</title>
        <link>{{ custom_domain_url($role->getGuestUrl()) }}</link>
        <description>{{ htmlspecialchars($role->name . ' - Event Schedule', ENT_XML1, 'UTF-8') }}</description>
        <language>{{ app()->getLocale() }}</language>
        @if($items->first())
        @php
            // A dated occurrence must be rebuilt from the venue's time-of-day, exactly as the
            // iCal feed does; getStartDateTime($date) would stamp the UTC time-of-day and put
            // a recurring evening event a day early.
            $firstEvent = $items->first()['event'];
            $firstDate = $items->first()['date'];
            $firstStart = $firstDate ? $firstEvent->occurrenceStartUtc($firstDate) : $firstEvent->getStartDateTime();
        @endphp
        <lastBuildDate>{{ $firstStart->toRssString() }}</lastBuildDate>
        @endif
        <atom:link href="{{ custom_domain_url(route('feed.rss', ['subdomain' => $role->subdomain])) }}" rel="self" type="application/rss+xml" />
        @foreach($items as $item)
        @php
            $event = $item['event'];
            $date = $item['date'];
            $guestUrl = custom_domain_url($event->getGuestUrl($role->subdomain, $date));
            $description = $event->short_description ?: (strip_tags($event->description_html ?: '') ? \Illuminate\Support\Str::limit(strip_tags($event->description_html), 300) : '');
        @endphp
        <item>
            <title>{{ htmlspecialchars((new \App\Services\Events\EventUrls($event))->getTitle(), ENT_XML1, 'UTF-8') }}</title>
            <link>{{ $guestUrl }}</link>
            <guid isPermaLink="true">{{ $guestUrl }}{{ $date ? '?d=' . $date : '' }}</guid>
            @if($description)
            <description>{{ htmlspecialchars($description, ENT_XML1, 'UTF-8') }}</description>
            @endif
            @if($event->starts_at)
            <pubDate>{{ ($date ? $event->occurrenceStartUtc($date) : $event->getStartDateTime())->toRssString() }}</pubDate>
            @endif
        </item>
        @endforeach
    </channel>
</rss>
