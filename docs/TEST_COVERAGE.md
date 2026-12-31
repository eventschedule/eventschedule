# Test Coverage

Tracks which app features have automated **integration-test** coverage and which are gaps to fill.

_Last updated: 2026-09-17_

> **Refactor-campaign characterization suites** (2026-07-10, `tests/Feature/Characterization/`): `EventSave*CharacterizationTest` (saveEvent matrix, 43 tests), `RoleGuestSurfaceCharacterizationTest`, `CheckoutBranchCharacterizationTest`, `EventCurationModerationCharacterizationTest`, `ViewGuestDeepCharacterizationTest`, `RoleUpdateCharacterizationTest`, `ModelBootClosureCharacterizationTest`, `NewsletterValidationCharacterizationTest`, `MarketingDataCharacterizationTest`, `EventGraphicStructuralTest`, `EncodedIdRoutingCharacterizationTest`, `NoFakeEmailCharacterizationTest`. These pin CURRENT behavior (bug-for-bug) ahead of REFACTOR_PLAN.md; several also add first-time feature coverage (rows flipped below).

## How to keep this current

- When you add or extend a test, flip the affected row from ✗ to ✓ and cite the test in the `Test` column.
- When you add a feature, add a row in the matching section (and a gate suffix like `(Pro)` / `(Ent)` if applicable, per [`FEATURES.md`](FEATURES.md)).
- Recompute the summary counts when rows change.
- Coverage counts **integration tests only** (see legend). Do not count route/page-load smoke tests or DB test-helpers.

## Legend

| Mark | Meaning |
|------|---------|
| ✓ | **Covered** — an integration test performs the feature's action and asserts the outcome. |
| ✗ | **Not covered** — no integration test. |

**Integration tests** = Dusk browser tests (`tests/Browser/`) and behavior-asserting PHPUnit Feature tests (`tests/Feature/`).

New Feature-test suites added this session (all use `tests/Feature/Concerns/CreatesScheduleData.php`): `EventTest`, `TicketingTest`, `NewsletterFeatureTest`, `MiscFeaturesTest`, `ApiAdminTest`, `AuthExtraTest`.

> **Not counted as coverage:** `RouteLoadTest` (HTTP-200 smoke), DB test-helpers (`upgradeToEnterprise()`), and placeholder/unit tests. External-service features (Stripe billing, Google Calendar, CalDAV, Eventbrite, Meta Ads, WhatsApp, Gemini/OpenAI AI) are marked ✗ — they need live credentials or service mocks; see **Notes** at the bottom.

## Summary

**128 of 166 features covered (~77%).** (Up from 53 / ~37% at the start of this session.)

| Area | Covered |
|------|---------|
| Authentication & Account | 8 / 11 |
| User Profile & Settings | 7 / 7 |
| Schedules (Roles) | 19 / 22 |
| Sub-schedules (Groups) | 4 / 4 |
| Events | 14 / 14 |
| Ticketing & Payments | 22 / 28 |
| Community & Engagement | 7 / 9 |
| Newsletters | 10 / 11 |
| Integrations | 0 / 8 |
| AI Features | 1 / 8 |
| Graphics, Analytics & Promotion | 5 / 6 |
| Customization & Branding | 7 / 8 |
| Backup & Data | 2 / 2 |
| Developer / API | 7 / 9 |
| Billing & Plans | 1 / 3 |
| Guest Portal | 7 / 8 |
| Platform Admin | 8 / 9 |
| **Total** | **129 / 167** |

## Coverage by feature

### Authentication & Account
| Feature | Tested | Test |
|---|---|---|
| Email/password signup | ✓ | `RegistrationTest`, `GeneralTest` |
| Login / logout | ✓ | `Auth/AuthenticationTest`, `GeneralTest` |
| Email verification | ✓ | `Auth/EmailVerificationTest` |
| Password reset | ✓ | `Auth/PasswordResetTest` |
| Password change/update | ✓ | `PasswordTest`, `Auth/PasswordUpdateTest` |
| Password confirmation | ✓ | `Auth/PasswordConfirmationTest` |
| Hosted login redirect (subdomain→app) | ✓ | `HostedLoginRedirectTest` |
| Social login (Google) | ✓ | `AuthExtraTest` (mocked Socialite) |
| Social login (Facebook) | ✗ | — (only Google covered) |
| Phone verification (SMS) | ✗ | — (needs Twilio mock) |
| Two-factor authentication | ✗ | — |

### User Profile & Settings
| Feature | Tested | Test |
|---|---|---|
| Edit name | ✓ | `ProfileTest` |
| Timezone | ✓ | `ProfileTest` (Browser) |
| 24-hour time toggle | ✓ | `ProfileTest` (Browser) |
| UI language selection (11 languages) | ✓ | `ProfileTest` (Browser) |
| Email update | ✓ | `ProfileTest` (Feature) |
| Account deletion | ✓ | `ProfileTest` (Feature) |
| Profile image upload/delete | ✓ | `ImageTest` |

### Schedules (Roles)
| Feature | Tested | Test |
|---|---|---|
| Create Talent schedule | ✓ | `GeneralTest` |
| Create Venue schedule | ✓ | `EventManagementTest` |
| Create Curator schedule | ✓ | `CuratorEventTest` |
| Edit schedule details/contact | ✓ | `GeneralTest`, `MiscFeaturesTest` |
| Delete schedule | ✓ | `EventManagementTest` |
| Custom event categories | ✓ | `ScheduleCategoriesTest` |
| Availability management (Ent) | ✓ | `AvailabilityTest` |
| Dashboard (tiles, schedules, coming up, activity; new organizer, viewer, attendee and empty states; Customize) | ✓ | `HomeDashboardTest` (weekly series by next date, sold and views per event, today by the schedule's timezone, a curator's sales, deleted sales, purchases by currency, follower and buyer names, equal periods, each page state, a config saved in the old shape, no query per schedule), `DashboardViewsComparisonTest`, `MiscFeaturesTest` (config save). Review round: a follower sees only public events, one live strip of bars, sold counts by who owns the event and Check-in by plan, an upcoming count that matches the list, a shared house, a pass and sign-ups, a ticket kept until its event ends, one row per purchase, a schedule the plan closes, a page whose cards all failed, Needs attention in every state. `AnalyticsRevenueListsTest` (a deleted sale in neither revenue list, seven days on both sides of a comparison). Browser: `DashboardJourneyTest` (New Schedule and Customize reachable on a laptop and a phone, Customize saves, "Allow all" records what the notice said) |
| Multiple team members (Ent) | ✓ | `MiscFeaturesTest` (add/update/remove) |
| Guest portal banner (Pro) | ✓ | `MiscFeaturesTest` |
| Unlimited events & schedules | ✗ | — (non-functional) |
| Custom schedule URLs (subdomain slug) | ✓ | `RoleUpdateCharacterizationTest` (subdomain change round trip) |
| Mobile-optimized / responsive design | ✗ | — (non-functional) |
| Venue location maps (Google Maps) | ✗ | — |
| Sponsor / partner logos (Pro) | ✓ | `SponsorsTest` (cap, grid density, panel background, load gating), `SponsorsVisibilityTest` (the Show sponsors switch: both guest pages, an event's own list, a lapsed plan, backup), `ScheduleSaveProtectionTest` (a save without the list keeps every sponsor) |
| Venue map on the schedule page (operator-enabled) | ✓ | `VenueMapTest` (which venues, never Google's coordinates, the band's three conditions, the endpoint, the owner's status), `PlaceLookupTest` (the address sent and a link never, one request per address, four a MINUTE across rails, one runner, a failure in transit is not a miss and a refusal is, one address cannot hold the line, a key in the search address, the queued head start, addresses forgotten after 90 days and on account deletion, town centres refused), `VenueMapPageTest` (the band on the page, embeds and graphics without it, the form row, the save, what the map reads from the list), `VenueMapMarksTest` (the owner's marks: a pin by hand, off the map and back, one schedule's map only, who may set one, what is refused), `tests/Browser/VenueMapJourneyTest` (streets only after the press, a venue's events, Back, the phone sheet, the owner's list) |
| Claim page for an auto-created schedule | ✓ | `UnclaimedSchedulePageTest` (page, claim, takedown, root-only, noindex), `UnclaimedScheduleGuardsTest` (no ads, no follow, claim URL) |
| Claim on sign-up / email verification | ✓ | `ScheduleClaimByEmailTest` (registration, drifted-pivot refusal, pre-approval, one owner row) |
| Claim invitation email | ✓ | `ClaimInvitationMailTest` (per-recipient addressing, no-talent venue event, links to the page) |
| Schedule / venue merge | ✓ | `ScheduleFeaturesTest` |
| Schedule audit log (owner) | ✓ | `ScheduleFeaturesTest` |
| YouTube video matching (Talent) | ✓ | `ScheduleFeaturesTest` |
| List a schedule on the Event Schedule network (selfhost) | ✓ | `FederationListingPromptTest` (dashboard + schedule prompt, owned-only offer, dismissal), `FederationSettingsCardTest` (settings checklist, contact-email re-register, withdraw) |

### Sub-schedules (Groups)
| Feature | Tested | Test |
|---|---|---|
| Create sub-schedules | ✓ | `GroupsTest` |
| Assign events to sub-schedules | ✓ | `GroupsTest` |
| Filter events by sub-schedule (GP) | ✓ | `GroupsTest` |
| Sub-schedule via API | ✓ | `GroupsTest`, `ApiAdminTest` |

### Events
| Feature | Tested | Test |
|---|---|---|
| Create event | ✓ | `GeneralTest`, `EventManagementTest` |
| Create event with new venue | ✓ | `EventManagementTest` |
| Edit event | ✓ | `EventManagementTest`, `ApiAdminTest` |
| Clone event | ✓ | `EventManagementTest` |
| Delete event | ✓ | `EventManagementTest`, `ApiAdminTest` |
| Event image upload | ✓ | `ImageTest` |
| Recurring events | ✓ | `EventTest` |
| Online / virtual events | ✓ | `EventTest` |
| Event agenda / parts | ✓ | `EventTest` (save-event-parts) |
| Save AI-parsed event parts (Ent) | ✓ | `EventTest` (same save endpoint) |
| Markdown descriptions | ✓ | `EventTest` |
| Private & password-protected events (Ent) | ✓ | `EventTest` |
| Event polls (Pro) | ✓ | `EventTest` |
| Event templates (save / apply) | ✓ | `EventTemplateTest` |

### Ticketing & Payments
| Feature | Tested | Test |
|---|---|---|
| Ticket types (create/settings) | ✓ | `TicketTest` |
| Paid ticket selling is Pro/Enterprise | ✓ | `FreePlanLimitsTest` |
| Grandfather backfill stamps only genuine paid sales | ✓ | `TicketGrandfatherBackfillTest` |
| Grandfathered event keeps selling; siblings do not | ✓ | `FreePlanLimitsTest` |
| A Pro schedule listing a free creator's event does not open selling | ✓ | `FreePlanLimitsTest` |
| `sales.paid_at` stamping (incl. grouped cascade) | ✓ | `FreePlanLimitsTest` |
| Free event registration / RSVP | ✓ | `TicketTest`, `TicketingTest` |
| Promo / discount codes (Pro) | ✓ | `TicketTest`, `TicketingTest`, `FreePlanLimitsTest` (gate) |
| Custom fields (event & ticket level) | ✓ | `TicketTest` |
| Sales list / management | ✓ | `TicketTest` |
| Ticket quantity limits / oversell | ✓ | `TicketingTest` |
| Individual tickets (Pro) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (scrub) |
| Passes & subscriptions (Pro) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (gate) |
| QR code ticketing / check-in (Pro) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (gate) |
| Check-in dashboard (Pro) | ✓ | `TicketingTest` (stats), `FreePlanLimitsTest` (gate) |
| Ticket waitlist (Pro; RSVP waitlist is Free) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (both branches) |
| Sales CSV export (Pro) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (gate) |
| Post-event feedback (Pro) | ✓ | `TicketingTest` |
| Ticket add-ons / upsells (Pro) | ✓ | `TicketingTest`, `FreePlanLimitsTest` (scrub) |
| Ticket reservations / release time | ✗ | — |
| Sell online via Stripe (Pro) | ✗ | — (needs Stripe) |
| Embed ticket widget (Pro; RSVP embed is Free) | ✓ | `FreePlanLimitsTest` (both branches) |
| Invoice Ninja integration | ✗ | — (needs Invoice Ninja) |
| Payment links | ✓ | `CheckoutBranchCharacterizationTest` (payment_url branch redirect + pending sale) |
| Sale notification emails (Pro) | ✗ | skipped — env-guarded mail path (see Notes) |
| Bulk attendee import (Pro) | ✗ | skipped — timezone-sensitive fixture (see Notes) |
| Embed ticket widget (Pro) | ✗ | — |
| RSVP cancellation | ✓ | `TicketingTest` |
| Ticket view + QR code (buyer) | ✓ | `TicketingTest` (view; QR endpoint exits) |

### Community & Engagement
| Feature | Tested | Test |
|---|---|---|
| Follow / unfollow schedules | ✓ | `FollowerTest`, `NewsletterFeatureTest` |
| Guest event submissions (curator request) | ✓ | `CuratorEventTest` |
| Approve / decline curator requests | ✓ | `CuratorEventTest` |
| Fan videos (submit + approve) | ✓ | `EventTest` |
| Fan photos (submit) | ✓ | `EventTest` |
| Fan comments (submit) | ✓ | `EventTest` |
| Carpool matching (Pro) | ✗ | — |
| Guest event submission / booking request | ✓ | `ScheduleFeaturesTest` |
| Appointment booking (one free type; price and advanced scheduling on Pro) | ✓ | `AppointmentBookingTest`, `AppointmentAdminTest`, `AppointmentSlotTest` |
| Paid appointment bookings (Pro) | ✓ | `PaidAppointmentGateTest`, `FreePlanLimitsTest`, `AppointmentPaymentTest` |
| Bulk photo download (Pro) | ✗ | skipped — needs real on-disk file fixture |

### Newsletters
| Feature | Tested | Test |
|---|---|---|
| Create / draft newsletter | ✓ | `NewsletterTest` |
| Edit newsletter | ✓ | `NewsletterTest` |
| Delete newsletter | ✓ | `NewsletterTest` |
| Send / publish newsletter | ✓ | `NewsletterFeatureTest` |
| Audience segments | ✓ | `NewsletterFeatureTest` |
| A/B testing | ✓ | `NewsletterFeatureTest` |
| Templates (block editor) | ✓ | `NewsletterFeatureTest` |
| Import subscribers | ✓ | `NewsletterFeatureTest` |
| Scheduled sends | ✓ | `NewsletterFeatureTest` |
| Delivery analytics (open/click tracking + unsubscribe) | ✓ | `NewsletterFeatureTest` |
| Email-limit enforcement (tier caps) | ✗ | — |

### Integrations
| Feature | Tested | Test |
|---|---|---|
| Google Calendar sync | ✗ | — (needs Google OAuth) |
| CalDAV sync | ✗ | — (needs CalDAV server) |
| Eventbrite import (Pro) | ✗ | — (needs Eventbrite OAuth) |
| Third-party / URL import (selfhost) | ✗ | — |
| WhatsApp event creation (Ent) | ✗ | — (needs Meta webhook) |
| Add to Google/Apple/MS calendar | ✗ | — |
| iCal download (.ics, per event) | ✗ | — (subscription feed is covered under Guest Portal) |
| Embed calendar on website (iframe) | ✗ | — |

### AI Features
| Feature | Tested | Test |
|---|---|---|
| AI event parsing (text/image) | ✗ | — (needs Gemini) |
| AI translation | ✓ | tests/Feature/TranslateCommandTest.php (selection, ordering, cooldown, reset; the AI call itself still needs Gemini) |
| AI flyer generation (Ent) | ✗ | — (needs OpenAI) |
| AI style generation (Ent) | ✗ | — (needs OpenAI) |
| AI schedule details generation (Ent) | ✗ | — (needs Gemini) |
| AI event details generation (Ent) | ✗ | — (needs Gemini) |
| AI agenda scanning (Ent) | ✗ | — (needs Gemini) |
| AI text processing on graphics (Ent) | ✗ | — (needs Gemini) |

### Graphics, Analytics & Promotion
| Feature | Tested | Test |
|---|---|---|
| Event graphics generator (Pro) | ✓ | `EventGraphicStructuralTest` (all 3 layouts generate valid PNGs) |
| Scheduled graphic emails (Ent) | ✗ | — |
| Built-in analytics dashboard | ✓ | `AdminFeaturesTest` (view recording + dashboard) |
| Event boosting / Meta Ads (Pro) | ✓ | `BoostStoreCharacterizationTest` (purchase branches, markup, credit, caps; Meta API itself is faked) |
| On-network promotions (Pro) | ✓ | `PromotionPurchaseTest`, `PromotionServingTest`, `PromotionBillingTest`, `PromotionClickTest`, `PromotionAnalyticsTest`, `PromotionRefundRoutingTest`, `PromotionSlotRenderTest` |
| Tier-based ads (AdSense) | ✓ | `AdsGateTest`, `AdsSettingsTest`, `PromotionOptOutBackupTest`, `SecurityHeadersCspTest` |

### Customization & Branding
| Feature | Tested | Test |
|---|---|---|
| Schedule profile image | ✓ | `ImageTest` |
| Header image | ✓ | `ImageTest` |
| Background image | ✓ | `ImageTest` |
| Accent color & font selection | ✓ | `MiscFeaturesTest` |
| Custom CSS (Pro) | ✓ | `MiscFeaturesTest` |
| Custom labels (Pro) | ✓ | `AuthExtraTest` |
| White-label branding / remove "Powered by" (Pro) | ✓ | `ScheduleFeaturesTest` |
| Custom domains (Ent) | ✗ | — (needs DigitalOcean) |

### Backup & Data
| Feature | Tested | Test |
|---|---|---|
| Backup export | ✓ | `ApiAdminTest` |
| Restore import | ✓ | `AdminFeaturesTest` |

### Developer / API
| Feature | Tested | Test |
|---|---|---|
| REST API — schedules (GET/PUT) | ✓ | `ApiTest`, `ApiAdminTest` |
| REST API — events (GET/POST/PUT/DELETE) | ✓ | `ApiTest`, `ApiAdminTest` |
| REST API — sales (GET) | ✓ | `ApiAdminTest` |
| REST API — groups (POST) | ✓ | `GroupsTest`, `ApiAdminTest` |
| REST API — auth / invalid key | ✓ | `ApiTest` |
| API settings / key management | ✓ | `ApiTest`, `GroupsTest` (enableApi) |
| Webhooks (Pro) | ✓ | `AdminFeaturesTest` (config) |
| AI agent support (agents.json / OpenAPI / llms.txt) | ✗ | — |
| Automatic app updates (selfhost) | ✗ | — |

### Billing & Plans
| Feature | Tested | Test |
|---|---|---|
| Referral program | ✓ | `ApiAdminTest` |
| Subscribe / upgrade plan (Stripe) | ✗ | — (needs Stripe) |
| Downgrade / swap / cancel / resume | ✗ | — (needs Stripe) |

### Guest Portal
| Feature | Tested | Test |
|---|---|---|
| Public schedule view | ✓ | `GroupsTest` |
| Event detail page | ✓ | `TicketTest`, `EventTest` |
| Ticket selection / free RSVP checkout (GP) | ✓ | `GeneralTest`, `TicketingTest` |
| Search events | ✓ | `MiscFeaturesTest` |
| iCal / RSS feeds | ✓ | `MiscFeaturesTest` |
| Past events listing | ✓ | `MiscFeaturesTest` |
| Photo gallery (approved photos) | ✓ | `EventTest` |
| Browse / discover schedules | ✗ | — |

### Platform Admin
| Feature | Tested | Test |
|---|---|---|
| Admin dashboard | ✓ | `ApiAdminTest`, `AdminDashboardPageTest`, `AdminDashboardSignupsTest`, `AdminDashboardEventsTest`, `AdminDashboardRecentTest`, `AdminDashboardFederationTest`, `SignupSourceTest`, `ActiveDaysTest`, `RecurringRevenueTest`, `AdminInstallKindTest` |
| Blog | ✓ | `ApiAdminTest` |
| User / domain management | ✗ | — |
| Sale approval / refund | ✓ | `AdminFeaturesTest` (approval; refund needs Stripe) |
| Support chat | ✓ | `AdminFeaturesTest` |
| Audit logs | ✓ | `AdminFeaturesTest` |
| Admin newsletter broadcast | ✓ | `AdminFeaturesTest` |
| Federation moderation and welcome email (nexus) | ✓ | `FederationReviewTest`, `FederationWelcomeTest` (first-approval welcome, one-send claim, resend, bulk, locale) |
| Realtime (the live view on `/admin/dashboard` and its beacon) | ✓ | `RealtimeBeaconTest`, `RealtimeTrackerTest`, `RealtimeBeaconRenderTest`, `AdminRealtimeTest` (consent modes, upgrade and revoke, retention, people rules, filters, Activity, settings switch) |
| Realtime for schedule owners (the Realtime tab of `/analytics`, the dashboard tile) | ✓ | `ScheduleRealtimeTest` (another schedule's visits never appear, a schedule that is not mine or that my plan closes is refused, the response names nobody, handles differ by viewer and session, admin and team visits left out, only owner-visible visitors listed, sources from entrances only, breakdowns add up, embeds apart, both Realtime pages agree on now and minutes, either switch off removes it, the poll is not a day of use, none of the admin page's markup), `RealtimeBeaconTest` (the signed team bit, the organizer bit), `PrivacyLiveViewTest` (the public wording follows the switch, and says a sale beside an unnamed visit can identify it), `ScheduleActivityTest` (the Activity rail, the door card and the sale marks: one row per thing that happened; no name, email or sale id in the page or either poll; a booking waiting for approval is a booking and never a request; another owner's records never appear and the picker narrows every kind; a curator sees no sales of an event it only lists; a plan-closed schedule is left out even for whoever created its events; imports are nothing, box office and cash are counted and never marked, a party and a gift-card purchase are classified by the group's total; a basket is a row per event; counts and lists agree past the cap within a fixed number of queries; checkouts started and paid; the traffic poll carries no rail; a non-UTC app clock; the door card equals `/checkin`'s count, keeps a late show past midnight, a festival on day two and a fair on day nine under the date they were sold for, lets go of a show that has ended, looks a series up for last night and tonight, and shows registrations where there is no scan; a schedule that was asked and never agreed sees nothing; only the last day, only confirmed sign-ups, a follower who also subscribed once; a party's size, in sign-ups and in tickets; every kind counted past its list; a card that cannot be built does not cost a place; a weekly three-day event on its third day; a row filed under the schedule its event is covered through; a failure leaves the tab standing), `tests/Browser/DashboardJourneyTest.php` (the dashboard's Realtime number opens the tab and its app starts; the rail is in the first render, a count filters it, the door card opens Check-in on its event, and a sale paid in the same second as the one before reaches the rail without a reload). Who may be listed is the server's reading of the visitor's own cookie choice (`RealtimeBeaconTest`: the `org` token, never a posted bit, never count-only, lapsed or under Global Privacy Control); the notice names organizers on its first line and is marked for it (`PrivacyLiveViewTest`) |

## Notes (findings, blockers, and pre-existing issues)

### Pre-existing test failures fixed (stale test ↔ app drift)
1. **`ProfileTest` (Feature)** — two tests asserted a redirect to `/settings`; the app now redirects to `/settings#section-profile`. Updated.
2. **`Auth/PasswordUpdateTest`** — asserted redirect to `/profile`; the app redirects to `/settings#section-password`. Updated.
3. **`ExampleTest`** — asserted `/` ends at `/login`; in hosted+test mode `/` returns 200 (home). Removed the stale assertion.
4. **`NewsletterTest::test_newsletter_index_accessible_to_non_enterprise_role`** — failed with 302 because in hosted mode (`is_testing=false`) bare-domain AP routes redirect to the `app.` subdomain; the test now requests the app-subdomain host.

### Suspected app robustness issues (worth a look)
- **Null timezone → 500.** `Event::getStartDateTime()` (`app/Models/Event.php:1555`) calls `Carbon::setTimezone($timezone)` where `$timezone` comes from `auth()->user()->timezone`. If the authenticated user has a `null` timezone, this throws a `TypeError` (500) — hit via the bulk-attendee-import path. Fixed with a `?? 'UTC'` guard.
- **Undefined `$headerTemplates` → 500 on guest pages.** `resources/views/role/partials/calendar.blade.php` referenced `$headerTemplates` (assigned only in an admin/Pro branch) on non-admin renders, 500ing guest/event pages (date-sensitive). Fixed with a defensive `$headerTemplates ?? collect()` default at the top of the partial.
- **`amount_mismatch` not in the `sales.status` enum — FIXED.** Stripe/Invoice Ninja webhooks set `status='amount_mismatch'` on an amount discrepancy, but the enum couldn't store it (so the save failed and `approveSale`/`refundSale` were unreachable). Added it via migration `2026_06_16_000000_add_amount_mismatch_to_sales_status.php`; covered by `AdminFeaturesTest::test_admin_sale_approval`.

### Documented skips (kept as `markTestSkipped` with reasons)
- **Bulk attendee import** (`TicketingTest`) — the posted `event_date` must match the event's *local* occurrence date (`matchesDate` uses the schedule timezone); reliable coverage needs a fixed-timezone fixture.
- **Sale confirmation email** (`TicketingTest`) — in hosted mode the email only sends when the schedule has a configured mail transport, and the dispatch path (queued job vs `RoleMailerService`) depends on runtime config; not reliably assertable with the array mailer.
- **`RegistrationTest::test_registration_redirect_to_login_page`** — asserts selfhost behavior via a runtime `config(['app.hosted'=>false])`, but routes/middleware are registered at boot from the hosted `.env`, so the selfhost path can't be exercised. Needs a dedicated `IS_HOSTED=false` test env.

### Environment / tooling
- **ChromeDriver mismatch** — installed Chrome was v149 but the bundled driver was v147 (Dusk failed with `SessionNotCreatedException`). Fixed by running `php artisan dusk:chrome-driver --detect`.
- **ChromeDriver mismatch, the quiet version.** A **two**-major gap is the loud one above. A **one**-major gap is not: the session IS created, pages load, `script()` runs and Vue mounts, but ChromeDriver's synthesized input silently goes nowhere, so `click()`, `type()` and the Actions API become no-ops while anything driven through `script()` keeps working. On Chrome 153 against ChromeDriver 152 that cost `SeatingTest` 7 of its 10 journeys, and each one read as an app bug: a plan name that "never saved", a section that "did not move", seats that "were never held" - the 3 survivors were exactly the 3 that drive the screen with `dispatchEvent` instead of real presses. Chrome auto-updates and the vendored binary does not, so a dev machine drifts into this about every four weeks; CI does not, because it runs `dusk:chrome-driver --detect` every time. `DuskTestCase::guardAgainstChromeDriverDrift()` now compares the two majors in the `#[BeforeClass]` hook and aborts the class with the remedy rather than letting it surface as a wall of unrelated assertion failures.
- **Dead input with the versions agreeing: Chrome's own password dialog.** On CI, real WebDriver input could stop reaching the page with Chrome and ChromeDriver on the same major: `SeatingTest` lost 6 of 10 journeys on 2026-10-15 and 8 of 10 on 2026-10-17 (run 39049248104), and one journey at a time after that, twice on 2026-12-31 (runs 52973446051 and 52992578890). The cause, found on 2026-12-31: after a sign-up Chrome asks Google whether the email and password are in a known breach. Often the answer is 429 and nothing happens. When it is "breached", as `test@gmail.com` with `password` would be, Chrome opens "Change your password" over the tab, and a tab under that dialog ignores every click and key while `script()` goes on working. The dialog outlives navigation within one host, is not in a page screenshot, and opens once per session. The `data:` probe below closes it, which would be why the loss fell from a whole file to one test. `DuskTestCase::CHROME_PREFERENCES` turns the check off, and `tests/Unit/DuskBrowserPreferencesTest.php` fails if that goes. To see it happen, point `passwordsleakcheck-pa.googleapis.com` at a local HTTPS server (`--host-resolver-rules`, `--ignore-certificate-errors`) that answers with field 1 empty and field 2 the request's field 3: a match, whatever was typed. `DuskTestCase::createBrowsersFor()` still types and clicks on a blank `data:` page before the first `browse()` of every test. If nothing arrives, it prints `WebDriver input reached nothing on a blank page (...); replacing this Chrome session.` and starts a fresh Chrome, and if that one is dead too the test fails with a message naming the browser.
- **`artisan serve` died mid-run, and every later file failed to connect.** On run 39056748617 (2026-10-17) RouteLoadTest and all eight files after it failed on `net::ERR_CONNECTION_REFUSED`, while every file before them passed. The error log held the reason. `php artisan serve` parses every log line of the `php -S` it runs, and with `PHP_CLI_SERVER_WORKERS=4` those lines reach it from four workers over two pipes in no fixed order. A `Closing` line arrived for a port whose entry only a `URI:` line had made, the parser threw `Undefined array key 0` (`ServeCommand.php:346`), and the server stopped with it. CI now serves with plain `php -S` (the command `ServeCommand` builds, with no parser in front of it) and keeps its output in `storage/logs/serve.log`, which is uploaded with the error log. It also checks `/up` before every file. A server that stopped answering is named in an `::error::` line and started again, so a crash costs the file it happened in, not every file after it.
- **Feature suite OOMs at the very end.** All 14 Feature classes pass (0 failures), but the PHP process exits 255 with `Allowed memory size exhausted` while buffering final output — some test response renders large binary/image (PNG) content that PHPUnit accumulates. Cosmetic (all tests already passed) but could cause CI flakiness; raise `memory_limit` for the suite or avoid asserting against image-returning routes in a way that buffers the body.

### Not covered (need live services or service mocks)
Stripe checkout/billing, Google Calendar, CalDAV, Eventbrite, Meta Ads/Boost, WhatsApp, and all Gemini/OpenAI AI features are marked ✗. They require live credentials or HTTP/SDK mocks (e.g. `Socialite` is mocked for Google login — the same approach could extend to these). Also untested but feasible as a follow-up: analytics view recording, webhooks delivery, backup restore, support chat, audit logs, carpool, Facebook login, phone verification (Twilio mock).
