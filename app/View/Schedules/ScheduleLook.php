<?php

namespace App\View\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\Schedules\ScheduleTypeLabel;
use App\Services\Storage\StoredFiles;
use Illuminate\Database\Eloquent\Collection;

/**
 * How a schedule's guest pages look: the header style, the event list's layout and animation (as
 * stored, and as a ?layout= or ?list_animation= on the address asks), whether its background is
 * configured and whether its custom CSS styles the page's own background, the colour its address bar is
 * tinted, its sponsors as a guest page shows them, its gallery, its logo wall and the labels an owner
 * may rename. LIST_ANIMATIONS and BACKGROUNDS stay on the model. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers build it with the schedule, except for customLabel() and
 * activeEventLayout(), which the guest pages read throughout and keep their delegates.
 */
final class ScheduleLook
{
    public function __construct(private Role $role) {}

    /**
     * Resolve the guest-portal header style. Two styles exist: "banner" (the large
     * card) and "compact" (the slim full-width bar). null/invalid resolves to "banner";
     * the legacy "minimal" value maps to "compact" (the same slim-row design it became).
     */
    public function headerStyle(): string
    {
        $style = $this->role->header_style === 'minimal' ? 'compact' : $this->role->header_style;

        return in_array($style, ['banner', 'compact'], true) ? $style : 'banner';
    }

    /**
     * The list animation stored on the schedule, normalised. null/invalid resolves to "none".
     */
    public function listAnimation(): string
    {
        return in_array($this->role->list_animation, Role::LIST_ANIMATIONS, true) ? $this->role->list_animation : 'none';
    }

    /**
     * The list animation to render right now. A valid ?list_animation= on the URL wins over
     * the stored setting, which is what the edit page's "See it on your schedule" link uses to
     * show an unsaved choice. Read this on guest-facing surfaces.
     */
    public function activeListAnimation(): string
    {
        return requested_list_animation() ?? $this->listAnimation();
    }

    /**
     * The event layout stored on the schedule, normalised. Two layouts exist: "calendar"
     * (the month grid) and "list". "grid" is a legacy value that survives in the column's
     * enum but was never offered in the UI and no view branches on it, so it resolves to
     * the month calendar; null/invalid does too.
     */
    public function eventLayout(): string
    {
        $layout = $this->role->event_layout === 'grid' ? 'calendar' : $this->role->event_layout;

        return in_array($layout, ['calendar', 'list'], true) ? $layout : 'calendar';
    }

    /**
     * The layout to render right now. A valid ?layout= on the URL wins over the schedule's
     * stored setting, which is what lets one site embed the same schedule twice, once as a
     * calendar and once as a list. Read this on guest-facing surfaces; read eventLayout()
     * when you want the stored setting itself.
     */
    public function activeEventLayout(): string
    {
        return requested_event_layout() ?? $this->eventLayout();
    }

    /**
     * Whether guests see this schedule's gallery: it has photos and the schedule is on a paid
     * plan. A downgraded schedule keeps its photos, hidden until it upgrades again.
     */
    public function showsGallery(): bool
    {
        if (! $this->role->exists || ! $this->role->isPro()) {
            return false;
        }

        return $this->role->relationLoaded('galleryImages')
            ? $this->role->galleryImages->isNotEmpty()
            : $this->role->galleryImages()->exists();
    }

    /**
     * Schedules shown in the guest-page logo wall banner (header_image = 'logos'):
     * non-deleted venues (talents for a venue schedule) with a profile image that
     * share at least one publicly listed event accepted on this schedule's side of
     * the event_role pivot. Owner-defined order (logo_wall_order) first, the rest
     * alphabetical; capped at 36 after ordering so manual picks survive the cap.
     */
    public function logoWallRoles(): Collection
    {
        $type = $this->role->isVenue() ? 'talent' : 'venue';

        $roles = Role::query()
            ->select([
                'roles.id', 'roles.type', 'roles.subdomain',
                'roles.name', 'roles.name_en', 'roles.translation_language_code',
                'roles.profile_image_url',
                'roles.user_id', 'roles.email_verified_at', 'roles.phone_verified_at',
            ])
            ->join('event_role as er2', 'er2.role_id', '=', 'roles.id')
            ->join('event_role as er1', 'er1.event_id', '=', 'er2.event_id')
            ->join('events', 'events.id', '=', 'er1.event_id')
            ->where('er1.role_id', $this->role->id)
            ->where('er1.is_accepted', true)
            // The other side must not have been advertised without its consent. is_accepted is
            // tri-state (null = never answered, false = declined), so a claimed schedule only
            // qualifies on an explicit true.
            //
            // The exception is a schedule with no user_id: those are placeholders this owner
            // invented while entering an event (SaveEvent attaches them at null and
            // nothing can ever promote them, because a role with no account has no member to
            // accept on its behalf). There is no third party there to consent, and excluding them
            // would empty the wall for the most common way it gets populated. An explicit false
            // still drops them.
            ->where(function ($q) {
                $q->where('er2.is_accepted', true)
                    ->orWhere(function ($q2) {
                        $q2->whereNull('er2.is_accepted')->whereNull('roles.user_id');
                    });
            })
            // Draft/internal and unlisted events must not leak booking
            // relationships onto the public wall, and neither may a password-protected one,
            // which older rows can be while listed.
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->where('events.is_cancelled', false)
            ->where(fn ($q) => EventConstraints::constrainNotPasswordProtected($q))
            ->where('roles.id', '!=', $this->role->id)
            ->where('roles.type', $type)
            ->where('roles.is_deleted', false)
            ->whereNotNull('roles.profile_image_url')
            ->where('roles.profile_image_url', '!=', '')
            ->distinct()
            ->orderBy('roles.name')
            ->get();

        // Guard against a malformed stored value (a JSON scalar would make array_flip
        // throw and 500 this public page); only a JSON array yields a usable order.
        $decoded = json_decode($this->role->logo_wall_order ?? '[]', true);
        $order = array_flip(is_array($decoded) ? $decoded : []);

        return $roles
            ->sortBy(fn ($r) => $order[$r->id] ?? PHP_INT_MAX)
            ->values()
            ->take(36);
    }

    public function hasConfiguredBackground(): bool
    {
        return match ($this->role->background) {
            'gradient' => filled($this->role->background_colors),
            'solid' => filled($this->role->background_color),
            'image' => filled($this->role->background_image) || filled($this->role->background_image_url),
            // Drawn from the schedule's colours, so there is always something to draw.
            'aurora' => true,
            default => false,
        };
    }

    /**
     * Whether the owner's custom CSS styles the page's own background, on `html`, `body` or
     * `:root`, as marketing/custom-css told Pro owners to do before the background was drawn on
     * a layer of its own (partials/guest-background). Such a page keeps the old rule on `body`
     * for a gradient or a picture, so the owner's override still lands; Aurora draws its layer
     * whatever the CSS says, and the Style tab says so.
     *
     * Only for a schedule whose custom CSS is printed at all (the same gate as layouts/app-guest).
     */
    public function customCssStylesPageBackground(): bool
    {
        $css = (string) $this->role->custom_css;

        if ($css === '' || ! $this->role->isPro()) {
            return false;
        }

        // One pass over the text, a character at a time, so it is linear whatever it is given
        // (the first version was one pattern that backtracked for seconds on a long selector
        // list, on every view of the page). Strings and url() are read past whole, so a brace or
        // a "/*" inside one is not taken for CSS; a comment is dropped, one left open running to
        // the end as in a browser. Each block is opened under its selector, nested rules (&)
        // resolved against their parent, and every declaration is asked whether it sets a
        // background while its rule names the page.
        $length = strlen($css);
        $stack = [];
        $buffer = '';
        $i = 0;

        while ($i < $length) {
            $c = $css[$i];

            if ($c === '/' && ($css[$i + 1] ?? '') === '*') {
                $end = strpos($css, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;

                continue;
            }

            if ($c === '"' || $c === "'") {
                $j = $i + 1;
                while ($j < $length && $css[$j] !== $c) {
                    $j += $css[$j] === '\\' ? 2 : 1;
                }
                $buffer .= '""';
                $i = $j + 1;

                continue;
            }

            if (($c === 'u' || $c === 'U') && strncasecmp(substr($css, $i, 4), 'url(', 4) === 0) {
                $close = strpos($css, ')', $i + 4);
                $buffer .= 'url()';
                $i = $close === false ? $length : $close + 1;

                continue;
            }

            if ($c === '{') {
                $selector = trim($buffer);
                $parent = end($stack) ?: null;
                if ($parent !== null && $parent[0] !== '@' && $selector !== '' && $selector[0] !== '@') {
                    // A nested rule: & is its parent, and no & means somewhere inside it.
                    $selector = str_contains($selector, '&') ? str_replace('&', $parent, $selector) : $parent.' '.$selector;
                }
                $stack[] = $selector;
                $buffer = '';
            } elseif ($c === ';' || $c === '}') {
                $rule = end($stack);
                if (is_string($rule) && $rule !== '' && $rule[0] !== '@'
                    && preg_match('~^\s*(?:-(?:webkit|moz)-)?background(?:-[a-z]+)*\s*:~i', $buffer) === 1
                    && self::selectsThePage($rule)) {
                    return true;
                }
                $buffer = '';
                if ($c === '}') {
                    array_pop($stack);
                }
            } else {
                $buffer .= $c;
            }

            $i++;
        }

        return false;
    }

    /**
     * Whether a selector list names the page itself: one of its selectors ENDS on html, body or
     * :root (html body, .dark body, body.x). "body .card" styles a card, and ".body" a class.
     * Split on the commas between selectors only, never those inside :not() or :is().
     */
    private static function selectsThePage(string $selectors): bool
    {
        $depth = 0;
        $start = 0;
        $list = [];
        for ($i = 0, $n = strlen($selectors); $i < $n; $i++) {
            $c = $selectors[$i];
            $depth += $c === '(' ? 1 : ($c === ')' ? -1 : 0);
            if ($c === ',' && $depth <= 0) {
                $list[] = substr($selectors, $start, $i - $start);
                $start = $i + 1;
            }
        }
        $list[] = substr($selectors, $start);

        foreach ($list as $selector) {
            $parts = preg_split('#[\s>+~]+#', trim($selector), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $last = end($parts);
            if (is_string($last) && preg_match('~^(?:html|body|:root)(?![\w-])~i', $last) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The colour a browser may tint its own chrome with on this schedule's pages, or null.
     *
     * One value for the two consumers that have to agree: AppController::scheduleManifest() puts
     * it in the manifest as theme_color, and partials/web-app-manifest.blade.php emits the
     * matching <meta name="theme-color">. Null means "say nothing", never a default. The meta tag
     * used to fall back to #4E81FA while the manifest omitted the field in exactly that case, so a
     * schedule that had cleared its accent got OUR brand blue in its address bar: the same leak
     * the manifest split was written to close, surviving in the tag next to it.
     *
     * Not the same question as the page's own accent, which does default - show-guest.blade.php
     * falls back for buttons. A default button colour is UI; a tinted address bar reads as identity.
     *
     * accent_color is NOT NULL with a '#007bff' default, so a cleared accent is stored as an empty
     * string; the accessor reads that, and anything else that is not a hex colour, as null.
     */
    public function manifestThemeColor(): ?string
    {
        return $this->role->accent_color ?: null;
    }

    /**
     * The schedule's sponsors as a guest page shows them: none while the owner has the section
     * switched off (roles.show_sponsors). The stored list is untouched, so switching it back on
     * shows them again. The schedule form, a newsletter's sponsors block and getSponsorLogos()
     * itself keep reading the whole list.
     *
     * `=== false`, as the subscribe panel reads its own switch: only an explicit off hides them,
     * so a model that never loaded the column still shows its sponsors.
     */
    public function shownSponsorLogos(): array
    {
        return $this->role->show_sponsors === false ? [] : $this->getSponsorLogos();
    }

    public function getSponsorLogos(): array
    {
        if (! $this->role->sponsor_logos) {
            return [];
        }

        $sponsors = json_decode($this->role->sponsor_logos, true);

        if (! is_array($sponsors)) {
            return [];
        }

        $useTranslation = showing_translation($this->role);

        foreach ($sponsors as &$sponsor) {
            if (! empty($sponsor['logo'])) {
                $filename = $sponsor['logo'];

                $sponsor['logo_url'] = StoredFiles::url($filename);
            } else {
                $sponsor['logo_url'] = '';
            }

            if ($useTranslation && ! empty($sponsor['name_en'])) {
                $sponsor['display_name'] = $sponsor['name_en'];
            } else {
                $sponsor['display_name'] = $sponsor['name'] ?? '';
            }
        }

        return $sponsors;
    }

    public static function getCustomizableLabels(): array
    {
        return [
            'about' => 'About',
            'add_comment' => 'Add Comment',
            'add_photo' => 'Add Photo',
            'add_to_calendar' => 'Add to Calendar',
            'add_video' => 'Add Video',
            'agenda' => 'Agenda',
            'back_to_schedule' => 'Back to schedule',
            'book_a_time' => 'Book a Time',
            'buy_tickets' => 'Buy Tickets',
            'category' => 'Category',
            'clear_filters' => 'Clear Filters',
            // The button on a row of the schedule's list when it leads to the event page alone.
            'details' => 'Details',
            'done' => 'Done',
            // The KEY stays as it is even though the value no longer reads like it: it indexes
            // stored roles.custom_labels JSON, so renaming it would silently drop every owner's
            // override. The copy changed because SendEventAnnouncements sends a DIGEST floored at
            // usage.audience_announcement_min_hours, not one email per event.
            'email_me_new_events' => 'Keep me posted',
            'events' => 'Events',
            // The heading over an event page's questions and answers (event/partials/faq-section).
            'faq' => 'FAQ',
            'filters' => 'Filter Events',
            'follow' => 'Follow',
            'free_entry' => 'Free entry',
            // The organizer's photo gallery (GalleryImage), on the event page and the schedule
            // page. Not photo_gallery, which titles the page of fan photos.
            'gallery' => 'Gallery',
            'get_tickets' => 'Get Tickets',
            // The heading over the people an event names. It was the type's name, "Talent",
            // until the standard schedule became an "Event schedule" (ScheduleTypeLabel).
            'lineup' => 'Lineup',
            'load_more' => 'Load More',
            'no_scheduled_events' => 'No scheduled events',
            'online' => 'Online',
            'our_sponsors' => 'Our Sponsors',
            'past_events' => 'Past Events',
            'photo_gallery' => 'Photo Gallery',
            'read_more' => 'Read more',
            'register' => 'Register',
            'request_to_book' => 'Request to Book',
            'schedule' => 'Schedule',
            // The hint inside the search box of the filter panel, so an owner can say what the
            // search finds ("Search by artist name") rather than the generic wording.
            'search_events' => 'Search events...',
            'share' => 'Share',
            'show_all' => 'Show All',
            'show_less' => 'Show less',
            'show_more' => 'Show more',
            'show_past_events' => 'Show Past Events',
            'submit_event' => 'Submit Event',
            // The button on a row of the list when the event has tickets with a price, and the
            // heading over an event page's tickets.
            'tickets' => 'Tickets',
            // The heading over the schedule's list (role/partials/headers/tools).
            'upcoming_events' => 'Upcoming events',
            'venue' => 'Venue',
            'view_full_schedule' => 'View Full Schedule',
        ];
    }

    public function customLabel(string $key): string
    {
        $labels = $this->role->custom_labels ?? [];

        if (isset($labels[$key])) {
            if (! empty($labels[$key]['value_en']) && (showing_translation($this->role))) {
                return $labels[$key]['value_en'];
            }

            if (! empty($labels[$key]['value'])) {
                return $labels[$key]['value'];
            }
        }

        return $key === 'lineup' ? ScheduleTypeLabel::lineup() : __('messages.'.$key);
    }

    public function translatedSponsorSectionTitle()
    {
        return $this->customLabel('our_sponsors');
    }

    /**
     * Background for the sponsors panel on guest pages.
     *
     * Returns null for the default translucent card, 'transparent' to let the schedule's
     * own background show through, or a #rrggbb colour. Anything else is treated as null
     * so a bad stored value can never break the panel.
     */
    public function sponsorBackground(): ?string
    {
        $value = $this->role->sponsor_background_color;

        if ($value === 'transparent') {
            return 'transparent';
        }

        if (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return $value;
        }

        return null;
    }
}
