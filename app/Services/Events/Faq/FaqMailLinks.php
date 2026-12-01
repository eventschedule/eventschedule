<?php

namespace App\Services\Events\Faq;

use App\Models\Event;
use App\Models\EventFaq;
use App\Models\Role;
use App\Models\Sale;

/**
 * The FAQ's links in a ticket mail and on the ticket page: "Read the FAQ" and, in the reminder,
 * the first questions each linked to its answer. Built here once for the mail class, from the
 * event and the sale's schedule, date and language, never from the sale's id: the owner's preview
 * renders an unsaved sale. Null when the event has no answered question, so the mail says nothing.
 */
final class FaqMailLinks
{
    /**
     * @return array{url: string, items: list<array{question: string, url: string}>}|null
     */
    public static function for(Sale $sale, Event $event, ?Role $role, ?string $lang, int $questions = 0): ?array
    {
        if ($event->isAppointment()) {
            return null;
        }

        $faqs = $event->faqs()->answered()->limit(max(1, $questions))->get();
        if ($faqs->isEmpty()) {
            return null;
        }

        $subdomain = $sale->subdomain ?: $role?->subdomain;
        $base = Sale::withLanguage($event->getGuestUrl($subdomain, $sale->event_date ?: null, true), $lang);
        $target = $event->getTranslationLanguageCode();

        return [
            'url' => $base.'#gp-faq',
            'items' => $questions > 0 ? $faqs->map(fn (EventFaq $faq) => [
                'question' => $faq->questionInLanguage((string) $lang, $target),
                'url' => $base.'#'.$faq->elementId(),
            ])->values()->all() : [],
        ];
    }
}
