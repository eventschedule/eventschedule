# Growth data

The growth payload is one JSON document describing the hosted install's funnel, activation,
monetization and retention. It is built by `App\Services\Growth\GrowthExportService::build()`. The same
build renders `/admin/growth`; the full document is pulled to a dev machine for analysis:

```bash
php artisan app:pull-growth                      # last_30_days funnel window
php artisan app:pull-growth --range=last_90_days # or last_7_days, all_time
php artisan app:pull-growth --local              # re-print the summary of the latest pull, no download
```

Each pull is saved as `storage/app/growth/growth-YYYY-MM-DD-His.json` and copied to
`storage/app/growth/latest.json` (the folder is gitignored), with `meta.pulled_range` added: the
`--range` it was pulled with, so the summary can compare a pull with one over the same window. The command prints about fifteen
headline numbers against the previous pull of the same schema, plus any `meta.notes` that are new.

**Never commit a pull, and never put figures from one into a committed file.** This repository is
public. Analysis belongs in conversation and in Claude's private memory, not in the repo.

How to analyse a pull (with Claude): `.claude/skills/growth-review/SKILL.md`.

## Setup

The pull calls `GET /api/internal/growth` (`App\Http\Controllers\GrowthDataController`) with a
bearer token.

1. Generate a token: `openssl rand -hex 32`.
2. Server: add `GROWTH_DATA_TOKEN` as an **encrypted, app-level** env var in the DigitalOcean
   console, then deploy. Use the console, not a spec file: a stored spec wipes the custom domains
   added since it was written.
3. Dev machine: put the same value in `.env` as `GROWTH_DATA_TOKEN`. `GROWTH_DATA_URL` defaults
   to `https://eventschedule.com`. The command sends the token only to that host or to a local one
   (`localhost`, `127.0.0.1`, `*.test`), whatever `--url` says; another host takes an edit to `.env`.

The endpoint is hosted-only. It answers 404 while the token is unset or shorter than 32 characters,
and it is throttled per real client IP (10 a minute). Only one build runs at a time. Responses are
`no-store`. Every pull is written to the audit log with the caller's IP and the build's duration
and peak memory. A rejected token is logged too, but only the first one per caller per hour, so the
public path cannot be used to fill the table. The disabled 404 and the throttle's 429 are not
logged. The command names each failure: 401, 404, 429, a redirect, a Cloudflare challenge.

`php artisan app:export-growth --range=... --path=...` builds the same payload from a shell on the
server itself.

## Privacy

The payload is pseudonymous and aggregate by construction. `GrowthDataEndpointTest` and
`GrowthExportTest` fail the build if a name, email address, IP, street address, payment
identifier, subdomain, custom domain or token appears in it.

- **Ids:** `uid` (user) and `sid` (schedule) are 12 hex characters of an HMAC keyed by `APP_KEY`.
  They are stable across pulls, so pulls can be diffed and the two row tables joined. They cannot
  be reversed without the server's key. Do not try to re-identify one.
- **No free text:** cancellation comments, names, descriptions and event titles are never exported.
- **Attribution columns** (`utm_source`, `utm_medium`, `referrer_domain`, `landing_path`) are
  visitor-controlled strings, so:
  - A value shared by fewer than 3 signups (`GrowthExportService::MIN_ATTRIBUTION_GROUP`) becomes
    `(other)`.
  - Exempt from that rule:
    - our own marketing and docs pages (the keys of `config/sitemap_lastmod.php`);
    - published blog posts (as `/blog/<slug>`);
    - known platforms, canonicalised (`google.co.uk` and the Android search app both read `google`).
  - Always replaced, whatever the count:
    - a utm or landing path containing `@` becomes `(redacted)`;
    - an IP referrer becomes `(ip)`;
    - a schedule's subdomain, its custom domain, or another host under that domain
      (`tickets.venue.com` beside `events.venue.com`) as referrer becomes `(schedule)`;
    - token-shaped path segments become `:token`.
  - Residual risk: a personal website that refers 3 or more signups appears by name.
- **Dates** on the schedule rows leave only as buckets of days (`*_ends_in`, `last_event_created`).
  Residual risk: `hero_test.daily` counts signups per day and variant, so a variant with a single
  signup in a month dates that signup row (`hero_variant`, `created_month`) to the day.
  `signup_sources` has the same residual risk: a cell of 1 dates the one signup row that carries
  those values in that month. Its values are the already-anonymized ones, never a raw string.
- **Country** (`schedules.country`): a country shared by fewer than 5 schedules reads `(other)`.
  The threshold is higher than attribution's 3 because a schedule row carries more beside it.
- **Registration links** (`schedules.external_tickets_90d`): the link is organizer-typed, so only
  its host is read and only as one name from a fixed list in the code
  (`GrowthExportService::TICKET_PLATFORMS`); any other host reads `other`. A name carried by fewer
  than 5 schedules is folded into `other_ticketing` or `other`, the same threshold as `country`,
  because a platform one country uses says where a schedule is. Contracted box offices share one
  `box_office` name for the same reason.
- **Activity** (`logins_90d`, `event_edits_90d`): exported as buckets (`0`, `1`, `2-5`, `6+`),
  never exact counts.
- **The audience** (`buyers`): computed in SQL and exported only as monthly counts. No buyer
  address leaves the database, hashed or not.

## Populations and windows

Different sections count different populations over different windows. Read this before comparing
any two numbers.

| Section | Population | Window |
|---|---|---|
| `funnel`, `funnel_trend` | Organizer cohort: verified, non-demo users with `signup_intent` null or `organizer` | `meta.range` |
| `activation`, `cohorts`, `acquisition`, `segments.by_signup_intent` | Every verified non-demo user (attendee intents included), from the `signups` rows | All time |
| `segments.by_schedule_type`, `free_pressure`, `payers_vs_free`, `retention` | Owned, non-deleted, non-demo schedules, from the `schedules` rows | All time, plus trailing windows named in the field |
| `monetization` | Owned, non-deleted, non-demo schedules and their subscriptions | Now, plus monthly history in `gmv_by_currency` |
| `traffic` | Marketing-site counters (nexus only) and verified signups | Monthly, all time |
| `claims` | OWNERLESS placeholder schedules, which every other section excludes | Monthly, last 6 months |
| `churn` | `subscription_cancellations` rows | All time, since 2026-09-28 |
| `daily` | Mixed: organizer and other signups, real schedules and events, sellers, subscriptions | Last 180 UTC days |
| `signup_sources` | The `signups` rows (verified, non-demo, not blocked; within the row cap) | Last 90 days |
| `nudge_outcomes` | Schedules sent an activation nudge | All time; outcomes 14 days after each nudge |
| `onboarding_nudges` | Organizer cohort signed up since 2026-08-10 | Since 2026-08-10 |
| `buyers` | Everyone with a paid sale on a non-demo event (money, or free RSVP) | Last 12 months |
| `reach` | Guest traffic and audience on non-demo schedules | Last 26 ISO weeks |
| `usage`, `boost`, `referrals`, `federation` | Install-wide | Recent months, as named |
| `geography` | Same as the `schedules` rows | All time |
| `hero_test` | Homepage visitors given a headline (nexus only), and EVERY account created carrying a current variant, with no verified or demo filter | Since `hero_test.reset_at`, all time when null |
| `setup_requests` | Every "Describe it" request (nexus only), with no demo filter; one person may send several | `by_month`: 12 months. `topics`: all time |

`meta.range_applies_to` lists the range-scoped sections. `meta.partial_month` names the month in
progress: every month-keyed count for it is month-to-date.

"Demo" means demo **content** (`ScheduleAccess::constrainDemoContent()`): the demo account, schedules whose
contact address is the demo's, and the showcase schedules. A real schedule on a `demo-*` subdomain is
real.

**Paying** means **billing**: a live, non-trialing Stripe subscription, the same definition as MRR
(`RecurringRevenue::billingRoleIds()`). A paid **tier** (`plan`) also covers admin grants, referral
credits, legacy `plan_expires` rows and trials, which is most paid-tier schedules.

**Sales, revenue and ticket types belong to the seller**: the schedule that created the event
(`events.creator_role_id`). Legacy events with no creator fall back to every schedule listed on them.

## Sections

- `meta` holds:
  - `generated_at`;
  - `range` (start/end of the funnel window) and `range_applies_to`;
  - `recent_months`, the 6 months that `*_recent` arrays cover, oldest first;
  - `partial_month`, `is_hosted`, `is_nexus`, `app_version`, `releases` (see below), `schema_version`;
  - `app_commit` (schema 21): the commit the serving container was built from, 12 hex characters,
    or null where the host does not set `APP_COMMIT`;
  - `row_cap` and `truncated` (whether a row table hit the cap, with the true total);
  - `notes`: caveats that travel with the data. Read them.
- `funnel` is the onboarding funnel for the window.
  - `stages[]` is `{key, group, count, width, step_conv, drop_count}`. Groups:
    - `traffic`: visited, signup_view;
    - `email_code`;
    - `cohort`: account, reached_schedule, saved_schedule, reached_event, saved_event;
    - `tickets`: saved_ticket, saved_paid_ticket;
    - `plan`: hit_ticket_paywall, reached_checkout, subscribed.
  - Step conversions are never drawn across groups.
  - Also: `cohort_size`, `excluded_intents`, `first_event_conv` (signup to first event, %) and its
    `first_event_conv_change` against the previous equal window, `visitor_to_event_conv`,
    `biggest_drop` and `traffic_tracked`.
  - The previous window's cohort is older, so it has had longer to mature.
- `funnel_trend`: `labels`, `periods` (YYYY-MM-DD, ISO YYYY-Www or YYYY-MM), `granularity`,
  `visitors_basis` per period, `visitor_to_signup`, `signup_to_schedule`, `signup_to_event` (%),
  and `last_index` (the newest period, always immature).
- `activation`: `accounts`, `reached_schedule_form`, `saved_schedule`, `saved_event`.
- `cohorts[]`: the same per signup month, plus `median_days_to_first_schedule`.
- `acquisition`: `by_utm_source`, `by_utm_medium`, `by_referrer_domain`, `by_referrer_channel`,
  `by_landing_path`, `by_auth`. Each is a list of
  `{key, signups, saved_schedule, saved_event, saved_ticket, saved_paid_ticket}`, biggest first.
  The top 50 are listed and the rest fold into one `(rest)` row carrying `groups`; null is `(none)`.
- `segments`:
  - `by_signup_intent` has the shape above.
  - `by_schedule_type[]` is `{key, schedules, with_event, with_public_event, with_ticket_type,
    with_paid_ticket_type, with_paid_sale, paid_plan, billing}`. `paid_plan` is the tier;
    `billing` is who pays.
- `free_pressure`: whether free-plan limits ever bind, over free-TIER schedules.
  - `peak_month_paid_tickets` buckets the best of the last 6 months.
  - `ever_sold_paid` is from the first-ever sale.
  - Also `newsletter_emails_this_month` (month-to-date), `appointment_types` and `photos` buckets.
- `payers_vs_free`: `paid` (billing) vs `free` (everyone else, comps included), each
  `{schedules, features{flag: %}, averages{metric: mean}}`.
- `monetization` holds:
  - `plan_counts` (tiers);
  - `by_plan_source`, the paid tiers by where they came from: `stripe` (billing), `stripe_trial`,
    `trial`, `legacy`, `admin`, `referral`;
  - `by_plan_term`, `subscription_status`;
  - `mrr`, `arr` and `arpu` (platform currency, recognised prices only);
  - `billing_subscriptions`, `trialing_subscriptions`, `unrecognized_price_subscriptions`;
  - `list_prices`;
  - `median_days_to_upgrade`, over everyone who ever subscribed, churned included;
  - `gmv_by_currency[]` (`{currency, month, amount, sales}`): ticket money organizers took, not
    ours, demo excluded;
  - `ticket_trials` (`{started, running, sold_during, converted, expired_unconverted,
    started_from}`): the card-free selling trial, which is not a plan. Retired on 2026-10-20:
    nothing starts one after that date, so these figures are history from then on.
- `churn`: `cancelled`, `transferred`, `resumed`, `with_reason`, `by_reason`, `by_source`,
  `by_month`.
- `nudges`: per activation-nudge key, `{total, last_7_days, last_sent_at}`.
- `owner_digests`: per ISO week (owner-local), `{owners, schedules}`.
- `retention[]`: per schedule-creation month, `{month, schedules, with_event, active_recently,
  visited_recently, paid}`.
  - `active_recently` means an event created, or a paid ticket sold, in the last 90 days.
  - `paid` means billing.
- `traffic[]` (per month) holds:
  - `month` and `visitors_basis`;
  - `visitors`, `page_views`, `docs_visitors`, `docs_page_views`, `commercial_visitors`,
    `pricing_visitors`, `pricing_views`;
  - `signup_views`, `signup_code_requests`, `signup_code_verified`, `signup_code_invalid`;
  - `signup_google_starts` (schema 27): visitors who pressed "Continue with Google" on the sign-up
    page (not on /login), one per day, with the code counters' bot filters. Beside the code
    counters, not below them: Google skips the code. `signup_views` minus this and
    `signup_code_requests` is roughly the people who left the page without trying either way
    (roughly, because one person can do both). Null before 2026-11-12;
  - `guest_submit_views`, `guest_submit_code_requests`, `guest_submit_submissions`: the public
    "Submit your event" page (`event.guest_submit`, the request form of venue and curator
    schedules). One visitor per day each, with the sign-up counters' bot filters.
    `submissions / views` is the page's conversion. `code_requests` is not a stage every submitter
    passes: only a new account on hosted is asked for a code, so `submissions` can exceed it. The
    accounts made there are `signup_intent = request`, not organizers;
  - `booking_request_views`, `booking_request_submissions`: the public booking request page
    (`event.booking_request`: every talent schedule's request form, and a venue's or curator's
    that chose it). One visitor per day each, with the same bot filters. `submissions / views` is
    the page's conversion. An account is optional there, so it has no code stage of its own, and a
    code asked for from it is left out of `guest_submit_code_requests`. Null before 2026-10-06;
  - `gp_event_visitors`, `gp_list_taps`, `gp_form_opens`, `gp_checkout_starts`,
    `gp_checkouts_done`, `gp_follows`, `gp_calendar_adds`: what visitors do on guest pages, across
    every schedule (`App\Services\Analytics\GuestFunnel`). One visitor per day each, with the sign-up counters'
    bot filters. Left out at every stage: a schedule's own team and admins while signed in, demo
    schedules, and embeds. What each one is:
    - `gp_event_visitors`: was shown an event page. Past the password prompt, and not somebody a
      direct-registration link sent straight elsewhere. Every event page counts, with or without
      anything to buy on it. From 2026-11-18 that includes an event opened inside a calendar
      embedded on the organizer's own website (the Embed dialog's "Show it on your website"), the
      one embed counted: before, the same click opened the event's page in a new tab, which counted.
    - `gp_list_taps`: went from a schedule's list, its month grid or its video carousel into an
      event, in the same tab or a new one.
    - `gp_form_opens`: opened a ticket or sign-up form that could lead to an order. Not a waitlist,
      and not a list of tickets none of which can be bought.
    - `gp_checkout_starts`: sent a form and an order was created (tickets, a sign-up, or a cart).
    - `gp_checkouts_done`: an order got to its end in the browser. The sale is paid, or it was
      paid a moment ago and its confirmation is on its way (the card checkout, Payfast, a PayPal
      capture under review), or it is the kind paid later by the owner's instructions or an
      invoice, where placing the order is the end. A return from a payment page that captured
      nothing is not one.
    - `gp_follows`: followed a schedule, or put a new name on its mailing list. Not a follow made
      on the way to a booking request.
    - `gp_calendar_adds`: used Add to calendar on an event page.

    **They are one path only loosely. Read them with these in hand:**
    - `gp_form_opens / gp_event_visitors` has every event page under it, including the many with
      nothing to buy. It moves with the mix of events as much as with the page.
    - `gp_checkout_starts` can EXCEED `gp_form_opens`: a cart is sent from the schedule page with
      no form opened, and the three stages counted in the browser (`gp_list_taps`,
      `gp_form_opens`, `gp_calendar_adds`) arrive by a beacon and miss a visitor whose browser
      blocks it, while the other four are counted on the server and miss nobody.
    - `gp_checkouts_done / gp_checkout_starts` is the cleanest of the three, both counted on the
      server. It still loses the buyer who pays and closes the tab before coming back, and
      every order of an event sold through an Invoice Ninja payment link: that buyer is sent to
      Invoice Ninja's own purchase page and its return does not pass through here, so those
      starts never have an end.
    - "Visitor" is an address and a browser. Phones on one venue's wifi, or behind one carrier,
      are one visitor, and that thins the first stage more than the last, so the ratios read a
      little high.
    - A month is a sum of days: someone who comes on three days counts three times.
    - They are this install's guests, not prospects for a plan: never divide them by the
      marketing counters above.
    - The browser-side three can be raised by anyone willing to load a page and post (the beacon
      takes a day token the page hands out, its own budget per address, and same-origin posts
      only, which stops the casual and not the determined), and go quiet without a sign if the
      edge starts challenging `POST /api/guest-count`. A step in them with no step in the four
      server-side ones is the beacon, not the guests.

    Null before 2026-10-07, the day the columns were added. They start counting at the deploy
    that carries them: if that is later, the days between read as zero and are not;
  - `verified_signups`.

  A null is "not tracked yet", never zero.
- `event_form`: what events made by hand are saved with, by the month they were created. It is the
  read on the 2026-10 event form redesign, which moved an event's location and its ticket choice
  onto the first tab.
  - `by_month{month}` is `{first, later}`, each `{events, with_location, with_signup, with_flyer}`.
    - Population: non-demo events with no `import_source`, so typed into the form, by
      `events.created_at`. `first` is an event that is the first its account ever made; `later` is
      every other.
    - `with_location`: a venue schedule is attached, or the event has an online link.
    - `with_signup`: tickets or registration is on, or the event links to tickets elsewhere.
    - `with_flyer`: the event has a flyer image.
  - `new_venues{month}` is `{created, with_email}`: venue schedules made that month that a
    hand-made event is at, and how many carry an email address. The venue's email moved behind a
    link in the redesign, so this is where a drop would show.
  - **It is the state when pulled, not when first saved.** An event given a venue a week later
    counts as having one, so the newest month keeps filling in. Compare a month with the same
    month in an earlier pull, or months that are both at least a few weeks old.
  - **Months before `events.import_source` existed (it shipped in 2026-10) count imports too:** an
    older import reads as made by hand. Use them as a loose baseline, not as the form's own rate.
  - Use the SHARES (`with_location / events`), never the counts: the population changes with
    signups.
  - What the form asks, for reading the shares: location is the Event tab's second section, on
    the first screen; sign-up is chosen on the Tickets tab (three tiles), whose name in the
    sidebar reads "No tickets" under it until something is chosen. The save bar no longer points
    to either (it did, with "Add location" and "Add tickets", for the first days of 2026-10).
- `claims`: `unclaimed_total`, `unclaimed_with_event`, `claimable_with_contact`,
  `auto_created{month}`, `claimed{month}` (null before 2026-09).
  - `claimable_with_contact` is the placeholders the claim page will hand to somebody
    (`Role::scopeClaimable()`: ownerless, and no verified email or phone stamp) that also carry an
    email or a phone number, which the "Claim this page" button and the invitation both need. It is
    the pool still open, a stock: a claimed placeholder leaves it. `unclaimed_total` is wider, and
    includes placeholders nobody can be invited to.
  - An invitation is narrower still. It is sent only when the organizer ticks the box on the event
    form, and only for a venue or talent that has not unsubscribed.
  - `claimed` is a floor. Two paths take ownership without writing the `schedule.claim` audit row
    it counts: signing up or in from an SMS invitation link (`AccountClaims::claimRolesByPhone()`), and the
    "I manage this venue" box on an import, which needs no contact on the placeholder at all.
  - `auto_created` counts placeholders that are STILL ownerless, so a claimed one leaves its month.
- `meta.releases`: `[{version, commit, first_seen_at}]`, when each version first ran here. It is
  stamped by the scheduler heartbeat (`App\Services\Growth\ReleaseHistory`), so it is empty before 2026-10-01.
  Use it to date a change in `daily` to its release.
  - The version moves only at an "Update version" commit, so until schema 21 a deploy under the
    same version never showed here. From schema 21, where the host sets `APP_COMMIT` (the hosted
    app spec: `${_self.COMMIT_HASH}`), a new commit is a new entry too, and `commit` names it.
    Entries from before carry no `commit`. The entries are written by the scheduler heartbeat, so
    it is the WORKER's `APP_COMMIT` that dates deploys (`meta.app_commit` is the web container's).
    A container that does not know its commit records none, and at a version change records the
    version alone. A commit already recorded under the same version is not recorded again, so the
    old and new containers ticking side by side during a deploy add one entry, and a rollback to
    an earlier commit of the same version adds none.
  - Without a commit, the pull's `schema_version` still bounds the deploy: only the commits where
    `GrowthExportService::SCHEMA_VERSION` held that number can have built it.
- `daily` (columnar, one row per UTC day) holds:
  - `signups_organizer`, `signups_other`;
  - `first_schedule`, `first_event` (users reaching each for the first time);
  - `events_created`, and `events_imported` (schema 12): the ones an import or a calendar pull
    made, a subset of it;
  - per selling schedule, firsts: `first_ticket_type`, `first_paid_ticket_type`, `first_paid_sale`;
  - `paid_orders`, `stripe_connected` (Stripe Connect onboarding completed), `paywall_views`
    (first view per user), `trial_starts`;
  - `subscriptions_started` (not declined), `subscriptions_ended`, `cancellations`;
  - `first_event_tried` (schema 33): users who pressed Save on their first event's form for the
    first time that day, refused or not. Zero before the release that added it.
- `signup_sources` (columnar, schema 26): signups per day and per source, so a rise in `daily`
  can be traced to what caused it. Columns `date`, `signup_intent`, `referrer_channel`,
  `referrer_domain`, `utm_source`, `landing_path`, `signups`: one row per day and combination,
  biggest first within a day. The values are exactly those of the `signups` rows after
  anonymization (`(other)`, `(redacted)` and the rest), and the date is the account's
  `created_at` day, the same clock as `daily`.
  - A day with no row had no signups in the rows; a row-capped pull can miss the oldest days.
- `nudge_outcomes`: per activation-nudge key, `{sent, matured, acted_event, acted_ticket_type,
  acted_stripe_connected, acted_paid_sale, acted_subscribed}`. `acted_subscribed` is from schema 25.
  - `acted_*` counts matured nudges (14+ days old) whose schedule did that within 14 days.
  - There is no holdout group: compare keys and periods, never read a rate as the nudge's effect.
- `onboarding_nudges[]`: `{stage, users, saved_schedule}`. The stage is how many pre-schedule
  onboarding emails the user was sent (0-3); emails stop once a schedule exists.
  - The cadence changed on 2026-10-02, from 1h / 24h / 72h after signup to 1h / 48h / 168h, so a
    signup that activates on day 1 or 2 now counts at stage 1 rather than stage 2. Compare
    cohorts on either side of that date, never one stage's rate across it.
- `dismissed_steps`: per dashboard next step (`tickets`, `payments`, `first_event`, ...),
  `{total, by_month}`. Each one is an owner explicitly saying "not for me".
- `buyers[]` (per month) holds:
  - `paid_orders`, `buyers`, `new_buyers` (first purchase on the platform), `returning_buyers`;
  - `rsvps`, `rsvp_people`;
  - `new_attendees` (first paid or free registration);
  - `attendees_who_became_organizers`: by the month they first attended, those whose account
    later created a real schedule. This is the viral loop.
- `reach` (columnar, one row per ISO week) holds:
  - `page_views`, plus `views_direct`, `views_search`, `views_social`, `views_email`, `views_other`;
  - `followers_added`, `subscribers_added`, `interests_added`;
  - `event_page_views`, `event_page_sales`.
  - **`page_views`, the `views_*` channels and `event_page_views` changed meaning on 2026-12-28.**
    From that day a guest page's view counts when a browser has had the page open for five seconds
    or somebody touched it (`GuestViewBeacon`); before it, when the page was sent, scrapers posing
    as browsers included. Never read a week before against a week after. `gp_event_visitors` is still counted as the page is sent.
- `usage`: `{operation: {month: {count, schedules}}}` from `usage_daily`. For example,
  `gemini_parse_event` is AI import and `gcal_sync` is Google Calendar sync. `schedules` counts
  distinct schedules; install-level operations count toward `count` only.
- `blog`: the blog, a post a row, as `{columns, rows}`. Columns: `path` (`/blog/<slug>`, the same
  string `acquisition.by_landing_path` uses for a post), `section` (the post's section key, for
  example `selling-tickets` or `by-event` for an audience post), `source` (`daily`, `audience` or
  `admin` for a post the 2026-10 writer made, `before` for one from before it), `published` (month),
  `words`, `views` and `noindex`. Empty off the nexus.
  - **`views` changed meaning on 2026-10-08.** A view is counted on the request, and from that day
    only for a request that passes the marketing pages' bot filters. Before it every crawler's
    fetch counted, so an older post's total is mostly crawls. Compare posts by views gained since,
    not by the total.
  - Join a post to the sign-ups it brought through `signups.landing_path` = `path`.
- `marketing_pages` (schema 28): which marketing pages lose visitors, and whether they leave before
  the end or after reading, from the per-page beacon (`MarketingPageDaily`,
  `partials/marketing-page-stats`). Nexus only (empty elsewhere). Counted from `tracked_from`
  (2026-11-12); nothing before it was measured.
  - `since`: the first day of the 90-day window `rows` covers (today included, UTC days).
  - `columns`/`rows`: one row per page and device over those 90 days, most visitors first.
    - `page` is the marketing ROUTE NAME (`marketing.index`, `marketing.pricing`,
      `marketing.for_venues`, `marketing.docs.tickets`, ...), never a path. The blog is three
      rows at most: `blog.index`, `blog.category` and `blog.show`, which is every post together
      (per post, see `blog`).
    - `group` is the page's family, read from its path: `home`, `pricing`, `features`, `for` (the
      for-* pages), `compare` (alternatives, replacements, `/compare`, switch-from), `examples`,
      `docs` (the user guide), `docs_selfhost` (selfhost, SaaS-operator and developer docs),
      `selfhost` (`/selfhost`, `/open-source`, `/saas`), `blog`, `other`.
    - `device`: `phone` when the viewport was under 640 CSS pixels wide when the page opened,
      `desktop` otherwise (tablets in landscape and laptops alike).
    - `visitors`: visitors who opened the page; `reached_end`: visitors whose screen reached the
      page's last section (the `#claim` finale where the page has one, the footer otherwise; on a
      page shorter than the screen that is on arrival); `signup_clicks`: visitors who clicked any
      link to `/sign_up` on the page (header, hero, finale, anywhere).
    - Each is one per visitor (daily IP+UA hash) per page per UTC day, with the visit beacon's
      filters (bots, signed-in users, requests that do not look like a browser), so
      `reached_end / visitors` and `signup_clicks / visitors` are per-visitor rates. A visitor who
      returns another day counts again. Someone who reads three pages counts on each, so summing
      `visitors` over pages is NOT the site's visitor count (that is `traffic[].visitors`).
    - The three are sent separately, so a blocked or lost beacon can leave a click without a
      view; read a rate over enough visitors, not a single row.
  - `monthly`: the same counts per `month` (UTC `YYYY-MM`, the `meta.recent_months`), `group` and
    `device`, as `{columns, rows}`. The month in progress is month-to-date.
- `geography[]`: `{country, schedules, with_event, with_paid_sale, billing}`, over the
  k-anonymised `schedules.country`.
- `boost`:
  - `net_markup[]` (`{month, currency, net_markup}`) is our revenue from paid promotions, net of
    refunds;
  - `campaigns[]` is `{month, campaigns, schedules}`, every channel, partner boosts included;
  - `partner_fees[]` (`{month, currency, fee}`) is the 20% fee boost partners paid on the actual
    spend of their own ad accounts, by the month the spend was in (a statement's period), paid
    statements only.
- `referrals`: `by_status`, `created_by_month`.
- `federation`: the selfhost installs that registered for federation, which is only a floor on
  selfhost installs. Fields: `by_status`, `active_30d`, `by_version`, `registered_by_month`.
- `setup_requests`: "Describe it", the box on the homepage where people write what they need and the
  schedule is set up for them. Null off the nexus; empty lists while nobody has used it.
  - `by_month`: one row a month and `door` (which way in: `words` is the box), counted by the day the
    request was sent: `sent`, `confirmed` (the address was confirmed, which is when an account exists),
    `ready` (a schedule was made, the live ones included), `live` (the owner put it live), and how many stand at `held`
    (waiting for the operator), `refused` or `failed` now.
  - `topics`: what they asked for that the app does not do, one row a `topic` (our own keys,
    `SetupKeys::TOPICS`; `other` is the rest): `requests` (each request counts once a topic),
    `requests_30d`, and `want_mail`, how many ticked "mail me when it is there". It outlives the words,
    which are deleted.
  - Judge the box on `live` here and on all organizer signups in `daily`, not on `sent`: a request can
    be an account that would have been made the ordinary way.
- `hero_test`: the homepage headline A/B test (`App\Services\Marketing\HeroExperiment`), as the `/admin/growth`
  card shows it. Null off the nexus, and null if the test could not be evaluated.
  - `phase` is where the test stands:
    - `baseline`: one headline only (from 2026-10-22; `home_describe` while "Describe it" is switched
      on, when the other homepage's key is absent here until it is off again), so nothing is being tested. It takes all
      the traffic, never becomes a candidate or a winner, and its `p_best` and `p_best_clicks`
      are 1 by definition; its counts are the baseline the next round is measured against;
    - `clicks`: learning, the traffic split still follows sign-up clicks;
    - `signups`: enough signups have come in to decide on them alone;
    - `candidate`: one variant is leading and waiting out its hold;
    - `winner`: locked, and every visitor now sees it;
    - `fixed` (schema 29): a page round is running. Two homepages under one headline, split
      evenly, and nothing in the code ends it;
    - `ended` (schema 29): a person ended a page round on one page. Every visitor gets that page,
      the other is no longer printed, and the page kept is still counted.
  - `split` (schema 29): `even` for a page round, `adaptive` for a round of headlines, whose
    split moves toward the leader.
  - From 2026-12-25 everybody gets one homepage, `home_daylight`, a baseline: the redesign of that
    day, counted from then and not comparable with the pages before it. It ended by hand, two or three
    days in and before its first look, the page round of 2026-12-22: `pair_lights` (that day's page)
    and `pair_classic` (the page `home_today` was, words and all). `home_lights` and
    `lights_sell`, some hours of that day each, and `home_today` and `home_new`, the page round before
    it, stay in `signups.hero_variant` for the accounts that carry them; never compare the
    arms of two rounds, which are of different weeks.
  - `rows` has one entry per CURRENT variant, largest `share` first (a page round keeps the order
    the variants are written in, the control first):
    - `key`, `headline`, `subtitle`, and `is_default` for the control;
    - `page` (schema 29): `new` for today's homepage, `full` for the one before 2026-12-22. A round
      of headlines is `new` throughout (`full` in a pull from before 2026-12-22);
    - `saved_schedule`, `saved_event` (schema 29): of the accounts counted in `signups`, how many
      own a schedule (deleted ones included) and how many made an event. Counted over exactly
      the accounts `signups` counts, so each sits inside it; these are not the verified,
      non-demo users of the `signups` rows;
    - `schedule_rate` (schema 29): `saved_schedule` per visitor, null with no visitors;
    - `share`: the fraction of new visitors being given it now. Every variant keeps at least 0.05
      until a winner is locked, and one with under 300 visitors gets at least an even share;
    - `visitors`: people given that headline, counted once per visitor per day per variant, bots
      and signed-in users excluded;
    - `clicks`: their first click on any sign-up link on the homepage, counted the same way;
    - `signups`: accounts created carrying the variant, on the sign-up link or in the
      attribution cookie;
    - `click_rate`, `signup_rate`: per visitor, null with no visitors;
    - `p_best`: the probability it is the best variant on signups; `p_best_clicks`: on clicks.
  - `click_share`: how far the split still follows clicks rather than signups. It falls from 1 to
    0 as signups reach 60 across all variants.
  - `candidate` (`{key, date}`): the signup leader and the day it took the lead. It needs `p_best`
    of 0.95, 25 signups and 800 visitors, with every variant past 300 visitors, and is dropped if
    it loses the lead or falls under 0.90.
  - `lock_date`: the day the candidate becomes the winner if it holds, 7 days after it took the
    lead.
  - `winner` (`{key, date}`): the locked variant and the day it locked.
  - `reset_at`: the day the counts were last started over from `/admin/growth`, or null.
  - A page round's own fields (schema 29), null or empty for a round of headlines:
    - `p_new_better`: the chance the new page brings more signups per visitor than the old one.
      Drawn from a seed made of the counts, so the same counts always read the same figure;
    - `started_at`: the first day a current variant was counted since `reset_at`;
    - `looks`: the three dates, 4, 7 and 10 weeks after `started_at`, on which the round is meant
      to be read, and `next_look`, the first of them not yet past. At the first two, 97% either
      way with 400 visitors a page ends it; the last ends it whatever it says, and under 95% the
      answer is "no difference large enough to see". Empty once the round has ended;
    - `ended`: the key of the variant a person ended the round on, or null while it runs.
  - Reading a page round:
    - **Decide on `signups` per visitor at a look date, not on a day between.** Read every day,
      a 95% line is crossed by chance far more often than one time in twenty.
    - **`clicks` are not comparable between the two pages:** they have different numbers of
      sign-up buttons.
    - **A visitor is one browser on one day,** and a visitor without analytics consent is given
      a page afresh on each view and in each new tab, so some people count in both arms. That
      pulls the two arms toward each other.
    - **A page that sends more visitors on to other pages has its `signups` understated more,**
      because a signup made from another page is credited only with marketing consent. The two
      pages both link out to features; the old one is longer and has more such links, so its arm is
      the one understated.
    - **`marketing_pages` is not split by arm.** Its `reached_end` and `signup_clicks` for the
      homepage move while a page round runs, because half the visitors get a page of another
      length.
  - `daily` (schema 21): `[{date, variant, visitors, clicks, signups}]` since `reset_at`, one entry
    per day and current variant that had anything. The same rows and cut as `rows`, so a variant's
    days sum to its totals, give or take what arrived in the up to 10 minutes `rows` may be cached.
    Use it to split the test at a change to the page under the headline.
  - Reading it:
    - **Join `signups.hero_variant` to `schedules` on `uid` to judge a variant on the sellers it
      produced**, not on signups alone.
    - **The two signup counts will not match.** `rows[].signups` is every account since
      `reset_at`; the `signups` rows are verified, non-demo users, all time, and carry only
      `created_month`.
    - **Retired variants are absent here** but still appear in `signups.hero_variant`, which is
      the raw column.
    - **The rates are not bounded.** Visitors and clicks are deduplicated beacons, and a signup
      is credited from the variant on its sign-up link or in the attribution cookie, neither
      of which needs a counted click, so `signups` can exceed `clicks`.
    - **`p_best` moves between pulls on the same counts.** It is a 4000-draw simulation, and the
      section is cached for up to 10 minutes.
    - **How a signup reaches a variant changed twice**, in two releases committed on 2026-10-04.
      - Schema 9 and 10 pulls taken after the consent release: the attribution cookie only,
        which is written only with marketing consent. The beacons need none, so a visitor who
        did not allow it counts in `visitors` and `clicks` and never in `signups`.
      - From schema 11: the homepage also puts the variant on its sign-up and sign-in links,
        which stores nothing in the browser and needs no consent. A visitor who clicks through
        and signs up in that visit counts whatever they answered.
      - Still not counted without marketing consent: a visitor who signs up from another page
        or on a later visit, a browser that sends no `Referer` (the link is only accepted with
        the marketing site as the referrer, since a link can be copied), a visitor who signs up
        from inside the demo (leaving it ends the session), and a code email's continue link
        opened on another device. `signup_rate` understates every variant alike by that much.
      - Never counted, whatever the consent: a stub account (a follower or an invitee) made
        before `reset_at` that then finishes signing up. Its `hero_variant` is stored, but the
        count goes by the day the account was created.
      - With both carriers present the cookie is used: when they differ it is the headline
        the visitor saw last.
      - Without analytics consent the headline is picked afresh on each page view, so one
        person can count as a visitor of several variants.
      - Compare variants with each other, never a rate here with a funnel number, and never
        across either release. `reset_at` says when the current counts began.


## Row tables

Both are columnar: read `columns[]`, then `rows[][]`. They are newest first and capped at
`meta.row_cap`.

### `signups` (one row per verified, non-demo user)

| Column | Meaning |
|---|---|
| `uid` | Pseudonymous user id; joins `schedules.uid` |
| `created_month` | Signup month |
| `signup_intent` | Why they signed up: null or `organizer` for organizers, else an attendee intent (`follow`, `ticket`, ...) |
| `utm_source`, `utm_medium` | First-touch UTMs, lowercased; see Privacy |
| `referrer_domain` | First-touch referrer host, or a canonical platform name or placeholder; see Privacy |
| `referrer_channel` | `search`, `ai`, `social`, `community`, `email`, `messaging`, `calendar` (an invite), `auth` (back from Google sign-in, real referrer lost), `own` (our own domain), `schedule`, `other`; null = no referrer. For any host `/admin/realtime` classifies, the channel is its (`RealtimeTracker::hostChannel()`), so the two never disagree: reddit and discord are `social` there and here |
| `landing_path` | First page seen, lowercased, leading slash. Tenant pages record their PATH only, so a schedule homepage reads `/` like ours |
| `auth` | `google`, `facebook`, `email`, `other` |
| `reached_schedule_form` | Opened the new-schedule form, or saved a schedule. From 2026-10-02 the onboarding email's button opens the form for anyone who had picked a type, so this rises for email clicks that are not new progress: judge onboarding on `saved_schedule` per organizer signup, not on the form-to-save step |
| `saved_schedule` | Ever saved a non-demo schedule (deleted ones count) |
| `saved_event` | Has an event with `events.user_id` = them (includes imported and guest-submitted ones) |
| `saved_ticket`, `saved_paid_ticket` | Has a live, non-add-on ticket type on one of their events; a priced one |
| `schedules_count` | Live (non-deleted) schedules |
| `days_to_first_schedule` | Signup to first schedule, days |
| `hero_variant` | The homepage headline variant they saw before signing up (our own key), or null |
| `referred` | Signed up through a referral link |
| `logins_90d` | Sign-ins in the last 90 days, bucketed `0`/`1`/`2-5`/`6+`. A lower bound: a remember-me session writes no row |
| `event_edits_90d` | Events they created or edited in the last 90 days, bucketed; system edits (imports, syncs) excluded |
| `setup_guide` | How far through the setup guide they got (schema 13): `started`, `live` (their schedule went live with the guide watching), `shared` (copied the schedule's address), `embedded` (copied the embed code), `finished`. The furthest one reached. Null for anyone who never had a guide: everyone who signed up before it shipped, and anyone whose first schedule was not saved through the wizard (guest-submit, a claim, the API, a restore, a transfer) |
| `setup_guide_hidden` | They hid the guide and have not brought it back. False when `setup_guide` is null |
| `arrival_intent` | Why they came to sign up, from the link they pressed (schema 27, from 2026-11-12): `sell` (a ticketing or selling page: /features/ticketing, /compare and the alternative pages, the payment, fee and import pages, the homepage's Tickets beat, the fee calculator), `pro` / `enterprise` (that plan's button on /pricing), `guest_page` (the "Create your own" card on a schedule's public page), `example` (the "This is an example schedule" bar on a demo schedule's own pages, `?ref=example`, from 2026-11-12). Null for every other door and for everyone who signed up before it. Rides the link, so it needs no consent and is not lost to the edge cache |
| `tried_first_event` | Pressed Save on their first event's form at least once (schema 33), whether the browser or the server then refused it or the event was saved. `saved_schedule` and not `saved_event` with this true is "tried and gave up"; with it false, "left without trying". Hosted only, false for every account before the release that added it and for an event made by any other door (an import, the API, a guest submission) |
| `suggestions_off` | They turned suggestions off for the whole account (schema 13) and have not turned them back on: no setup guide, no next steps on the dashboard, no "List on the network" prompt. It says nothing about email: from 2026-10-06 the reminder emails follow "Email updates" alone (for the one day before that, this switch held them too). Independent of `setup_guide_hidden`, and possible for an account that never had a guide |

### `schedules` (one row per owned, non-deleted, non-demo schedule)

| Column | Meaning |
|---|---|
| `sid`, `uid` | Pseudonymous schedule id, and its owner's `uid` |
| `created_month`, `type` | Creation month; `talent`, `venue` or `curator` |
| `plan`, `plan_source` | Tier (`free`, `pro`, `enterprise`) and where a paid tier came from (null = Stripe or legacy) |
| `billing` | Has a live, non-trialing subscription right now (paying) |
| `ever_subscribed` | Ever had a subscription that got past checkout (not `incomplete`) |
| `events_total`, `events_public` | Events it created or accepted; the public, published ones |
| `events_recent_90d` | Of those, created in the last 90 days |
| `ticket_types`, `paid_ticket_types` | Live non-add-on ticket types on events it created; the priced ones |
| `paid_tickets_total`, `paid_tickets_90d` | Paid tickets sold, all time and last 90 days (no RSVPs, imports, add-ons, appointments) |
| `paid_tickets_recent` | Paid tickets per month for `meta.recent_months` |
| `first_paid_sale_month` | Month of its first paid sale; null = never sold |
| `gmv_currency`, `gmv_recent` | Its single sale currency and money taken per recent month; null if none or several currencies |
| `gmv_recent_by_currency` | `{currency: [per recent month]}`, for any number of currencies |
| `views_90d` | Guest-page views, last 90 days (embeds are not counted). Both counting rules mixed until 2027-03-28: see `page_views` under `reach`, and do not read `interests_90d` against it before then |
| `followers`, `subscribers` | Followers with an account; confirmed email subscribers without one |
| `interests_90d`, `interests_total` | Confirmed "notify me" addresses on its events, last 90 days and all time |
| `appointment_types`, `photos` | Non-deleted appointment types; event photos |
| `newsletter_emails_this_month` | Newsletter emails sent, month-to-date |
| `features` | Settings switched on: `gcal` (a Google sync direction is set; before schema 12 it read a column nothing wrote), `mscal`, `caldav`, `custom_domain` (working, not failed or pending), `custom_css`, `custom_fields`, `banner`, `feedback`, `carpool`, `gift_cards` (enabled), `accept_requests` (on for nearly everyone by default), `sponsors`, `own_smtp`, `event_interest`, `no_subscribe_panel`, `stay22`, `federation`, `announce_events`, `fan_content`; on the owner's account: `api_key`, `webhooks`; and features actually used: `passes`, `seating`, `promo_codes`, `waitlist`, `sub_schedules`, `newsletter_sent`, `gift_cards_sold`, `gallery`, `boost`, `ai_import`, `team` (anyone but the owner has access), `participants` (an event it created, not an appointment, names another schedule as a participant who has not declined; from schema 31), `participant_bookings` (keeps booking details on the Participants tab; from schema 31), `faq` (an event it created has an answered FAQ question; from schema 32) |
| `days_to_upgrade` | Creation to first real subscription, days; null = never |
| `country` | ISO country code, or `(other)` when fewer than 5 schedules share it |
| `gateways` | Payment gateways on the owner's account: `stripe` (Connect onboarding completed), `paypal`, `payfast`, `razorpay`, `invoiceninja`, `payment_url` (a payment link the owner pasted in). Empty means the owner cannot take money online, the same test as the event form's "connect a gateway" notice and the `no_gateway` nudge (`payment_gateways()->connectedFor()`); cash is never listed |
| `stripe_connected_month` | Month the owner completed Stripe Connect (the only gateway that records when) |
| `dismissed_steps` | Dashboard next steps dismissed for this schedule (`tickets`, `payments`, ...) |
| `events_by_source` | Of its listed events: `created` by it, from `other_schedules`, `guest` submissions, linked to a `google` entry by the owner's sync (in either direction), synced from `caldav`, `auto_sourced` (curator rules). These overlap; they do not sum to `events_total`. From schema 12 also `imported` and one `imported_{source}` per import source. See below |
| `external_tickets_90d` | Events it lists with a registration link instead of our tickets or RSVP: `{events, priced, self_serve, box_office, platforms}`, or null when it has none. See below |
| `sub_status` | Status of its newest Stripe subscription that got past checkout: `active`, `trialing`, `past_due`, `canceled`, `unpaid`, `paused` (`other` for anything else); null = none (schema 21) |
| `trial_ends_in` | That subscription's trial end, as a bucket of days (see below), while it is trialing; else null |
| `cancel_pending` | Cancelled and not over yet. With `sub_status` `active` or `past_due` it is paid to the end of the period, so still counted in `billing` and MRR until then; with `trialing` it is a cancelled trial, which pays nothing and will not convert |
| `cancel_reason` | The reason key given when that subscription was cancelled (`SubscriptionCancellation::REASONS`, `none` when none was given); never the comment; null when not cancelled, or cancelled with no cancellation row (none was kept before 2026-09-28) |
| `period_ends_in` | When a pending cancellation takes effect, as a bucket; null unless `cancel_pending` |
| `plan_ends_in` | When a paid tier that no live subscription pays for ends (an admin grant, a referral credit, a legacy `plan_expires`, a generic trial; the later of a running trial and the plan's expiry), as a bucket; null for a subscription or the free plan. Paid selling on events that were not grandfathered stops with it, and nobody is reminded |
| `ticket_trial_ends_in` | The card-free selling trial's end, as a bucket (`ended` once over); null = never had one |
| `upcoming_ticketed_events` | Events it created with tickets switched on, published, not cancelled, with a date in the next 60 days (`GrowthExportService::UPCOMING_DAYS`). A series counts once (`Event::constrainToOccurrencesSince()`, the sitemap's window), from its first date until it ends, so a monthly series, or one held up only by added dates, can count while its next date is further off |
| `upcoming_paid_events` | Of those, the ones with a live priced ticket type |
| `upcoming_paid_blocked` | Of those, the ones a guest cannot pay for: the schedule's plan cannot sell paid tickets and the event was never grandfathered (the two questions `Event::canSellPaidTickets()` asks). An old event with no `creator_role_id` is credited to every schedule on it and judged by each one's plan, where the event page asks only the schedule that owns it, so a free schedule on a Pro schedule's old event can read blocked here |
| `upcoming_orders` | Orders, paid or unpaid, for dates still to come on those events (no imports). Free registrations count: an RSVP or a $0 ticket is stored as a paid order, so this is interest, not money (`unpaid_orders_30d` leaves them out) |
| `unpaid_orders_30d` | `{unpaid, expired}`: orders placed in the last 30 days that were never paid. `unpaid` is still waiting (cash or a payment link, until the organizer marks it paid); `expired` was released after its hold, which includes every checkout abandoned online. No free registrations or imports |
| `last_event_created` | Days since it last created an event by hand or through an import a person ran, as a bucket: `0-7`, `8-30`, `31-90`, `91+`; null = never. Feeds and calendar syncs (`feed`, `google`, `microsoft`, `caldav`) are left out, because they add events with nobody there; the import page's own Google read goes with them |
| `gsync_direction`, `gsync_calendar` | The owner's Google sync: `to`, `from` or `both`, and `chosen` (a calendar picked) or `primary` (none picked, so it reads the token account's primary calendar); both null with no sync |
| `max_events_one_day_90d`, `max_day_source` | Most events it created on one day in the last 90 days, and where most of that day's came from: an import source (`google`, `feed`, `ics`, ...) or `hand`. 0 and null when it created none. An event made before the import source was recorded (schema 12, 2026-10-04) reads `hand` whatever made it |

A bucket of days ahead (`*_ends_in`) is `0-3`, `4-7`, `8-14`, `15-30`, `31+`, or `ended` once the
date has passed. Dates leave only as buckets: an exact date beside the rest of a pseudonymous row
narrows down whose it is.

#### Reading the `imported` buckets of `events_by_source`

`imported` counts the events a schedule **created through an import**, and `imported_{source}`
splits it by which one. They are a subset of `created`, credited to the schedule that did the
importing and not to a venue or talent the event is also listed on.

| Bucket | The event came from |
|---|---|
| `imported_ai` | text or a flyer read by the model on the import page |
| `imported_ics` | a calendar feed pasted as a link |
| `imported_page` | a web page's own event data |
| `imported_page_ai` | a web page whose text the model read |
| `imported_eventbrite` | the Eventbrite import |
| `imported_google`, `imported_microsoft`, `imported_caldav` | a calendar: a standing sync's pull, or a one-time import from it |
| `imported_feed` | a feed: an address the schedule keeps reading, about once an hour (since schema 17) |

- **They start at the release that added `events.import_source`.** Nothing recorded how an earlier
  event was made, so every older import reads as made by hand. A schedule with `imported` 0 and a
  long history did not necessarily type its events in.
- **`google` is not `imported_google`.** `google` counts events linked to a Google entry, which
  includes every event pushed out to Google. `imported_google` counts events that came in from it.
- **Count owners, not schedules.** A calendar pull creates a venue schedule for each location it
  meets, owned by the same account. Asking "how many organizers have a full calendar" per schedule
  gets a share that falls as importing works. Group by `uid` and take each owner's fullest
  schedule, as the pull summary's "Organizers with 5+ events" row does.

#### Reading `external_tickets_90d`

Most live schedules have no ticket type of ours. This says which of them send people somewhere
else, and to what kind of place.

- **Counted:** published events the schedule created in the last 90 days, with our tickets and
  RSVP both off, whose registration link the event page shows as a link.
- **`self_serve`:** the events whose link is a platform an organizer signs up to and sells through
  alone: `eventbrite`, `ticket_tailor`, `luma`, `humanitix`, `payment_link`, and the smaller ones
  under `other_ticketing`.
- **`box_office`:** the events whose link is a system a venue or promoter contracts with, such as
  Ticketmaster, AXS or Dice. A link there is nearly always somebody else's sale. They share one
  `box_office` name.
- **`priced`:** the events with a price above zero, typed or read by AI import. It is the admission
  price, set beside any kind of link, so it does not say the tickets are sold there.
- **`platforms`:** `{name: {events, priced}}`. A name is one of the above, or `meetup`, `facebook`,
  `form`, `event_schedule` (a page on this install) or `other`. The host is never exported, and a
  name fewer than 5 schedules carry is folded into `other_ticketing` or `other`. The four counts
  beside it are never folded.

`self_serve` is a ceiling on the sellers who could sell here instead, never a count of them:

- The link says where tickets are sold, not who sells them. A talent's link is often its venue's
  or promoter's page, so read it by schedule type.
- One event is enough to count. Read it against `events_recent_90d`, and prefer schedules with two
  or more.
- A schedule is not a person. Count distinct `uid`.
- An owner whose `signups.signup_intent` is `request` got their schedule by submitting an event to
  someone else's. Leave them out.

Left out on purpose:

- anonymous guest submissions (the link is the submitter's);
- every event of a schedule that imports events on a timer, because an imported event keeps the
  page it was read from as its link;
- drafts;
- an event with our tickets on that the plan blocks from selling, though its page falls back to
  the link;
- anything created more than 90 days ago, a long-running recurring series included.

Also not seen: an Eventbrite import that brought ticket types becomes in-app tickets, and an event
created over the API or WhatsApp cannot carry a price.

## Caveats that outlast any one pull

- **Visitor counts were rebased on 2026-09-07**, when counting moved to a JS beacon on edge-cached
  pages. They fell about 4x across that line, and whether that is bots removed or the beacon
  under-counting is not established. Never compare visit counts across `visitors_basis` values;
  check Cloudflare's numbers before trusting one.
- **A first touch on an edge-cached marketing page needs marketing consent, from the release
  committed on 2026-10-04.** The first-touch cookie is written only once a visitor allows marketing cookies, and
  no answer counts as no. It is the only carrier off an edge-cached marketing page, so a visitor
  who did not allow it and first touched one signs up with `landing_path` `/sign_up` or `/login`
  and no UTM or referrer. `hero_variant` is the exception from schema 11: the homepage puts it on
  the sign-up link, which needs no consent (see `hero_test`). A first touch on a page that
  has a session is still recorded without consent: a schedule's page, `/sign_up` reached straight
  from another site, or the few marketing pages that are not cached (contact, search, `?lang=`). The stored values stay with the signup, so every pull keeps full
  attribution for signups made before that release. Compare marketing-page channels and landing
  pages as shares of attributed signups, never as counts across it.
- **History lost before 2026-10-01.** `audit_logs` was pruned at 90 days, so anything read from it
  is missing before roughly early July 2026: checkout `source`, trial `started_from`, claims. The
  growth-relevant actions are kept forever from this release on (`PruneAuditLogs::KEEP_ACTIONS`).
- **Pruned rows shrink history, from 2026-10-04.** `app:prune-personal-data` deletes interest-list
  and waitlist rows 30 days after their event, and unconfirmed sign-ups after 30 days, so
  `interests_added` for past weeks and the `waitlist` used-feature flag fall between pulls as those
  rows go. Compare them only within one pull.
- **Synced events arrive as drafts, from the release committed on 2026-10-18.** A standing
  Google, Outlook or CalDAV sync that a schedule turns on from then on brings its events in as
  drafts until the owner publishes them (syncs already reading keep publishing), and private,
  declined, cancelled and out-of-office entries are no longer read in at all. Counts of public
  events, of events made by a sync, and anything keyed on `published_at` drop for new syncs
  across that line; compare them within one side of it.
- **Tiny numbers.** Conversions, sellers and cancellations are small counts. At one a month, a month
  with none and a month with two are both ordinary; never read a single month's change in a small
  count as an effect.
- **Schema changes move definitions.** Compare pulls only within one `schema_version`, or read the
  changelog below first.

## Changelog (`meta.schema_version`)

- **35** (2027-01-01)
  - **`setup_requests` is new:** the "Describe it" requests by month and door, and the topics they ask for.
  - **`hero_test` can hold `home_describe`:** the homepage with the box at its top, a baseline of its own
    while the switch is on. Its `clicks` count sending the box as well as a sign-up link. An account
    made by confirming a request carries the key in `signups.hero_variant`, on any device.

- **34** (2026-12-28)
  - **Guest-page views changed meaning:** `reach` (`page_views`, `views_*`, `event_page_views`) and
    a schedule row's `views_90d` count a view when a browser has had the page open for five seconds
    or somebody touched it, instead of when the page was sent. Not comparable with earlier weeks,
    and `views_90d` mixes both rules for 90 days.

- **33** (2026-12-02)
  - **`signups` gains `tried_first_event`, and `daily` gains `first_event_tried`:** whether a
    person pressed Save on their first event's form (`users.first_event_tried_at`, stamped once by
    a beacon from the form). Beside `saved_event` it tells "left the first-event form without
    trying" from "tried, was refused, and gave up". False and zero before the release that added it,
    so only cohorts after that deploy can be read with it.

- **32** (2026-12-02)
  - **`features` gains `faq`:** an event the schedule created has at least one answered FAQ
    question (the FAQ row of the event form). Absent before schema 32, so a schedule that had
    one already reads as adopting it from this pull on, not as new.

- **31** (2026-11-28)
  - **`features` gains `participants` and `participant_bookings`:** whether a schedule names
    other schedules as participants on events it created, and whether it keeps booking details
    about any of them (the Participants tab, issue #142). Read together they say how many of the
    schedules that book people use the tab, by type.

- **30** (2026-11-23)
  - **The setup guide has a social accounts step:** after "Add more events" (and before a
    non-seller's tickets), answered by any one of Facebook, Instagram, LinkedIn or X on the
    schedule. A guide started before this needs one more step to reach `setup_guide = finished`;
    one that had already finished stays finished.
  - **`dismissed_steps` gains `social`:** the dashboard's "Add your socials" row, offered to a
    schedule with upcoming dates and none of the four, including in the slot of a tickets row
    that was dismissed or answered "No tickets needed".

- **29** (2026-11-18)
  - **`hero_test` can hold a page round:** two homepages, each a variant with its `page`
    (`full`, today's, or `new`). New on the section: `split`, `ended`, `p_new_better`,
    `started_at`, `looks`, `next_look`, and the phases `fixed` and `ended`. New on each row:
    `page`, `saved_schedule`, `saved_event`, `schedule_rate`. A page round's rows are not sorted
    by share.
  - **The variant keys changed.** From 2026-11-18 the round is `home_today` (today's page, the
    words `promote_sell` had) against `home_new` (the new homepage, "Fill the room. Keep the
    money."), new keys, so that nobody is carried into either arm. `promote_sell` is retired and
    stays in `signups.hero_variant` for the accounts that carry it.

- **28** (2026-11-12)
  - **New section `marketing_pages`:** per marketing page and device (phone or desktop), the
    visitors who opened it, reached its end and clicked a sign-up link, over the last 90 days,
    and per page family by month. Counted from 2026-11-12.
  - **`signups.arrival_intent` gains `example`:** the "This is an example schedule" bar on a demo
    schedule's own pages (`?ref=example`). Same column, one more value.
- **27** (2026-11-12)
  - **`signups.arrival_intent`:** why an organizer came to sign up, from the link they pressed
    (`sell`, `pro`, `enterprise`, `guest_page`, or null). Appended as the last column.
  - **`traffic[].signup_google_starts`:** visitors who pressed "Continue with Google" on the
    sign-up page. Null before 2026-11-12.
- **26** (2026-11-07)
  - **New section `signup_sources`:** signups per day by intent, referrer channel, referrer
    domain, utm source and landing path, for the last 90 days. The signup rows still carry only
    a month.
- **25** (2026-10-31)
  - **Two selling nudges and one outcome.** `nudges` and `nudge_outcomes` can carry `paid_blocked`
    (a free schedule with an upcoming paid event its plan cannot sell) and `no_orders_soon` (a
    one-off paid event within 10 days, a gateway connected, not one order), and every key's
    outcome row gains `acted_subscribed`: a subscription started on that schedule within 14 days.
    The Stripe trial-ending email also names the trial's paid event when it has no gateway or no
    orders (not a nudge, so not counted here).
- **24** (2026-10-31)
  - **Blocked accounts are left out** of every count of people and of what they made: the funnel,
    `signups` and `schedules` rows, `traffic[].verified_signups`, `daily`, and every section built
    on schedules or subscriptions. A block is nearly always spam, and October 2026's wave read as
    the funnel's best month (10 of that month's schedule-savers had already been blocked by the
    2026-10-31 pull, and 12 to 13 sign-ups a day on 10/26 and 10/27 against about 5). Counts drop
    for a month whenever more of its accounts are blocked, so a later pull can read an old month
    lower; across this version, read October 2026's top of funnel as an upper bound. The visit and
    `signup_*` counters in `traffic[]` count visitors, not accounts, and are unchanged; so is MRR.
- **23** (2026-10-22)
  - **`schedules.gateways` can hold `payment_url`**, an owner taking money through a pasted
    payment link. Before this such an owner read as having no gateway while selling (one billing
    curator in the 2026-10-22 pull). Do not count "no gateway" across this version.
- **22** (2026-10-22)
  - **`hero_test.phase` can be `baseline`**: the homepage runs one headline, which is counted the
    same way and never locks. Nothing else changed shape.
- **21** (2026-10-18)
  - **Additive: nothing earlier changed meaning.** So a review can answer from the pull what it
    used to ask of the server.
  - **Deploy identity:** `meta.app_commit`, and a `commit` on each new `meta.releases` entry,
    where the host sets `APP_COMMIT`. A new commit under the same version is a new entry.
  - **Subscription state on the schedule rows:** `sub_status`, `trial_ends_in`, `cancel_pending`,
    `cancel_reason`, `period_ends_in`, `plan_ends_in`, `ticket_trial_ends_in`.
  - **Selling state:** `upcoming_ticketed_events`, `upcoming_paid_events`,
    `upcoming_paid_blocked`, `upcoming_orders`, `unpaid_orders_30d`, `last_event_created`.
  - **Sync state:** `gsync_direction`, `gsync_calendar`, `max_events_one_day_90d`,
    `max_day_source`.
  - **`hero_test.daily`**, the headline test by day.
- **20** (2026-10-15)
  - **`boost.partner_fees`**: the monthly fee boost partners pay on actual spend in their own
    ad accounts. Their campaigns are also counted in `boost.campaigns`, and never in
    `net_markup` (they carry no markup). Nothing else changed shape.
- **19** (2026-10-15)
  - **`gateways` can hold `razorpay`**, for an owner who has connected Razorpay keys. Nothing else
    changed shape.
- **18** (2026-10-08)
  - **New section `blog`**: a row a published post, with its `path`, `section`, `source`,
    `published` month, `words`, `views` and `noindex`. Until now the blog reached this file only
    as a landing path on a sign-up; nothing said which posts are read.
  - **`views` on the blog stops counting crawlers from this date** (see `blog`). Nothing else
    changed shape.
- **17** (2026-10-08)
  - **New in `events_by_source`:** `imported_feed`, events made by a feed (an address a schedule
    keeps reading about once an hour). `imported` includes them, and so does
    `daily.events_imported`. Zero for every schedule until feeds ship; the bucket is there first
    so that no later pull changes shape.
  - **Read it differently from the other sources.** Every other import happens with a person on
    the import page. A feed's events arrive with nobody at the keyboard, a hundred in one read, so
    `imported_feed` measures what a schedule is connected to, not what its organizer did that day.
    Compare `imported` across this version only with `imported_feed` taken out.
- **16** (2026-10-07)
  - **Seven new `traffic[]` counters** for the guest pages, across every schedule:
    `gp_event_visitors`, `gp_list_taps`, `gp_form_opens`, `gp_checkout_starts`,
    `gp_checkouts_done`, `gp_follows`, `gp_calendar_adds`. They are the "before" picture for the
    guest page redesign and what it is read against afterwards. Null before 2026-10-07; there is
    no earlier baseline, and the first month is a partial one. Nothing else changed shape.
- **15** (2026-10-06)
  - **Three new `traffic[]` counters:** `guest_submit_views`, `guest_submit_code_requests`,
    `guest_submit_submissions`, for the public "Submit your event" page, which was rebuilt the same
    day and had never been counted. Null before 2026-10-06; there is no earlier baseline. Nothing
    else changed shape.
  - **Two more:** `booking_request_views`, `booking_request_submissions`, for the public booking
    request page (every talent schedule's request form), rebuilt the same day. Null before
    2026-10-06.
  - **`suggestions_off` no longer holds an activation nudge** (a change of meaning, not of
    shape). Turning suggestions off hides the setup guide and the dashboard's next steps; the
    emails follow "Email updates" and their own unsubscribe link. So the note under 13 about
    nudges reaching fewer people is true of 2026-10-05 only, as far as that switch goes. An
    answer still holds a nudge: a dismissed step, and "No tickets needed" for the ticket nudges.
- **14** (2026-10-05)
  - **New `event_form` section:** hand-made events by created month, first event against later
    ones, with a location, with a way to sign up, with a flyer; and new venues with an email. It
    exists to read the event form redesign (the essentials on the first tab, the rest behind tabs
    with summaries). The section ships in the same release as the redesign, so no pull from before
    it carries it: the baseline is the months before the deploy, read from the first pull after
    it. Nothing else changed shape or meaning.
- **13** (2026-10-05)
  - **New `signups` columns:** `setup_guide`, `setup_guide_hidden` and `suggestions_off`. The
    setup guide replaced the three-circle step band on a new organizer's first screens; it
    starts when a first own schedule is saved through the wizard. Use `setup_guide IS NOT NULL`
    as the cohort of people who had it: `created_month` cannot separate them, because it did
    not start on the 1st. `suggestions_off` is the account-wide switch that shipped with it.
  - **Activation nudges reach fewer people.** An owner with `suggestions_off` gets none of the
    nudges that ask for something (every key but `first_sale`; undone the next day, see 15), and
    one who answered "No tickets
    needed" in the guide gets neither ticket nudge for that schedule. Neither writes a
    `dismissed_steps` row.
  - **`next_step_tickets` is offered to fewer schedules.** A free schedule that already takes
    registrations is no longer told to add them, which is the rule its email always had.
  - **`dismissed_steps` can read lower for that cohort.** While a guide is showing, the dashboard
    hides the Next steps rows the guide is asking for itself, so those rows are neither shown nor
    dismissed until the guide ends.
  - Everything else compares with schema 12.
- **12** (2026-10-04)
  - **New in `events_by_source`:** `imported` and one `imported_{source}` per import source
    (`ai`, `ics`, `page`, `page_ai`, `eventbrite`, `google`, `microsoft`, `caldav`). Zero for every
    event made before this release.
  - **New `daily` column:** `events_imported`.
  - **Two meanings changed.** `events_by_source.google` and `features.gcal` read columns nothing
    had written since April 2026 (the ids moved to `calendar_syncs` and the owner's pivot), so both
    were frozen in every earlier pull. `google` is now events linked to a Google entry by the
    owner's sync; `gcal` is a Google sync direction being set. Do not compare either across this
    version.
  - Everything else compares with schema 11.
- **11** (2026-10-04)
  - **A meaning changed; no field was added or removed.** `hero_test.rows[].signups` (and so
    `signup_rate`, `p_best` and `click_share`) and the `signups.hero_variant` column: a headline
    variant now reaches sign-up on the link as well as in the consented cookie, so both count
    visitors that a schema 9 or 10 pull taken after the consent release could not. See
    `hero_test`, "Reading it".
  - Everything else compares with schema 10.
- **10** (2026-10-04)
  - **Additive.** Nothing in schema 9 changed meaning, so a schema 9 pull compares with a
    schema 10 one on every field they share.
  - **New schedule column:** `external_tickets_90d`.
  - **New field:** `claims.claimable_with_contact`.
- **9** (2026-10-01)
  - **New sections:** `daily`, `nudge_outcomes`, `onboarding_nudges`, `dismissed_steps`,
    `buyers`, `reach`, `usage`, `geography`, `boost`, `referrals`, `federation`, `hero_test`, and
    `meta.releases`.
  - **New signup columns:** `hero_variant`, `referred`, `logins_90d`, `event_edits_90d`.
  - **New schedule columns:** `country`, `gateways`, `stripe_connected_month`, `dismissed_steps`,
    `events_by_source`.
  - **`features` changes:**
    - it gains settings flags and the used-feature flags;
    - `custom_domain` now means a working one.
- **8** (2026-10-01)
  - **Payload changes:**
    - pulled with `app:pull-growth` instead of downloaded;
    - attribution anonymised (see Privacy), plus `referrer_channel` and `acquisition.by_referrer_channel`;
    - ids widened to 12 characters, so they do not match earlier pulls;
    - rollups end in `(rest)`;
    - new fields: `schedules.billing`, `ever_subscribed` and `paid_tickets_90d`,
      `segments.by_schedule_type[].billing`, `meta.partial_month` and `range_applies_to`,
      `funnel_trend.periods`, `granularity` and `visitors_basis`;
    - weekly trend keys are ISO weeks.
  - **Definitions corrected:**
    - paying means billing (`payers_vs_free`, `retention.paid`);
    - sales, revenue and ticket types are credited to the seller;
    - event counts only include created or accepted events, and `events_recent_90d` uses `created_at`;
    - `active_recently` uses a real 90-day sales window;
    - `ever_sold_paid` means ever;
    - ticket types exclude add-ons;
    - `days_to_upgrade` ignores declined checkouts;
    - `median_days_to_upgrade` includes churned subscribers;
    - `by_plan_source` no longer labels every null source `stripe`;
    - `subscription_status` excludes demo and deleted schedules;
    - demo exclusion is by content.
- **7**
  - `mrr` from `RecurringRevenue`, the dashboard's ARR definition: trials excluded, unrecognised
    prices at zero.
- **6**
  - `gmv_recent_by_currency`.
  - `gmv_by_currency` excludes the hourly re-seeded demo sales. Discard USD figures from any
    earlier pull.
- **3**
  - The `claims` section.

## Changing the payload

1. Bump `GrowthExportService::SCHEMA_VERSION` whenever a field's shape **or meaning** changes.
2. Update this file: the section or column, and a changelog entry. `GrowthDataDictionaryTest`
   fails the build if a top-level key, a row column or the current version is missing here.
3. Add a `meta.notes` line when the change alters how an existing number must be read.
4. Keep the Privacy guarantees: anything visitor-controlled or person-shaped goes through the same
   group-size rule or is aggregated, and `GrowthDataEndpointTest`'s sentinel list grows with it.
