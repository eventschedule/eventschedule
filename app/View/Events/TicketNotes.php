<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Graphics\EventTextGenerator;

/**
 * An event's ticket notes as a buyer reads them: the owner's markdown with its template variables
 * filled in for the occurrence, as HTML for the ticket page and the HTML mail, and as plain text for
 * the text mail. Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B); its callers build
 * it with the event (`new TicketNotes($event)`), and the model keeps no delegate for it.
 */
final class TicketNotes
{
    public function __construct(private Event $event) {}

    /**
     * Ticket notes rendered for display: the markdown HTML with template
     * variables ({event_name}, {venue}, {date}, ...) substituted for the given
     * occurrence date. Used in confirmation emails and on the guest ticket page.
     * Returns null when there are no notes. The role is resolved robustly
     * (NOT via role(), which is talent-only and can be null).
     */
    public function parsedTicketNotesHtml(?string $date = null, ?Role $role = null): ?string
    {
        if (empty($this->event->ticket_notes_html)) {
            return null;
        }

        $role = $role ?? $this->event->getRoleWithEmailSettings() ?? $this->event->roles->first();
        if (! $role) {
            return $this->event->ticket_notes_html;
        }

        return EventTextGenerator::parseInlineVariables($this->event->ticket_notes_html, $this->event, $role, [
            'date' => $date,
            'escapeHtml' => true,
        ]);
    }

    /**
     * Plain-text counterpart of parsedTicketNotesHtml() for text emails.
     */
    public function parsedTicketNotesText(?string $date = null, ?Role $role = null): ?string
    {
        if (empty($this->event->ticket_notes_html)) {
            return null;
        }

        // A paragraph, a line break or a list item is a new line in the text part too: stripped bare,
        // "Doors open at 7:30 PM.<br>Bring a photo ID." read as one run-on line.
        $html = preg_replace('#(<br\s*/?>|</p>|</li>|</h[1-6]>|</div>)#i', "$1\n", $this->event->ticket_notes_html) ?? $this->event->ticket_notes_html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);

        $role = $role ?? $this->event->getRoleWithEmailSettings() ?? $this->event->roles->first();
        if (! $role) {
            return $text;
        }

        return EventTextGenerator::parseInlineVariables($text, $this->event, $role, [
            'date' => $date,
            'escapeHtml' => false,
        ]);
    }
}
