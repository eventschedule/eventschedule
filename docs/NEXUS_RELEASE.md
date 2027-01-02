# Nexus release runbook

How code reaches the hosted install (eventschedule.com), one section per version, **newest at the
top**. Each version lists what it needs: what ships, the migrations and env vars, what to do
before and after the deploy, what to watch, and how to undo it.

Selfhosted installs are unaffected by everything here. Cutting the GitHub release that
selfhosters update from is a **separate, later act** - see [Selfhost release](#selfhost-release).

## Production runs the `hosted` branch, and it moves only with the owner's go-ahead (since 2026-12-20)

The freeze of 2026-11-30 ended with the deploy of 2026-12-20: production runs the refactor campaign. Since 13:17 on 2027-01-02 `hosted` points at `04110a597`, the commit of v1.0.165 and a commit of `main`, so the next deploy of a `main` commit is a fast-forward again. Before it, from 10:08 that day, `0a03cd141` (tagged `hosted-before-2027-01-02b`): eleven fixes on top of `c9777c189` (tagged `hosted-before-2027-01-02a`), each of which `main` holds under another id. `c9777c189` (2026-12-31, 17:06) was the new filter window of a schedule's page (`d0cab752e` on `main`) on top of `dfb6d92bb` (15:27, tagged `hosted-before-2026-12-31e`), which is the Events graphic change alone (Rows keeps every flyer whole; a border, poster dates, QR codes that can be left off), cherry-picked onto `235e11813`, while `main`, which holds it as `6878786b6` and `bbac5233d`, carries refactor work that is not deployed yet. So the next deploy of a `main` commit is not a fast-forward of `hosted`: compare the two before it. Before it, earlier that day, `235e11813` (12:38, a commit of `main`, tagged `hosted-before-2026-12-31d`), `f01bb566d` (tagged `hosted-before-2026-12-31c`) and `707c1e4aa` (tagged `hosted-before-2026-12-31b`), on 2026-12-30, `44c8b58b9` (tagged `hosted-before-2026-12-31`), `de3f1bd8b` (tagged `hosted-before-2026-12-30c`), and before that `bd4232dc2` (tagged `hosted-before-2026-12-30b`): `d84d09c9d` (v1.0.161, tagged `hosted-before-2026-12-30`), a commit of `main`, and six fixes picked over from `main` (`e87d14966` to `cf0e9ccb4` there), about what a schedule may do with an event it only lists. The deploy of `de3f1bd8b` held them too, so it was not a fast-forward of `hosted`, and the next one of `main` is (`9c8ed63c3` before `d84d09c9d` is tagged `hosted-before-2026-12-29`, `cbf0c8f6a` before that `hosted-before-2026-12-28c`, `30319a564` before that `hosted-before-2026-12-28b`, `89026a275` before that `hosted-before-2026-12-28`, `063070263` before that `hosted-before-2026-12-27`, `64f53d245` before that `hosted-before-2026-12-26b`, and `e0e5d7660` before that `hosted-before-2026-12-26`). From 2026-12-25 it was `e0e5d7660`: `e795f6a24` (tagged `hosted-before-2026-12-25`) plus the seven marketing pages in a new look and a fix to the chat button beside them, `e29a2d044` and `cbe6e94d1` on `main`, picked over so that the sign-in pages, the confirmation reminder and the schedule form's refactor did not ship with it. From 2026-12-23 it was `e795f6a24` (`266a01d36` plus the homepage test, a curator's remove button, the guide, the homepage of each sign-up on `/admin/dashboard` and the fan content API's rule, which are `c7171187b`, `f581f185c`, `4489f4260`, `0d87fe2f9`, `a4af91696` and `ca41cb701` on `main`: picked over so that the schedule form's refactor on `main` did not ship with them; the commits before it are tagged `hosted-before-2026-12-23c` (`0c1c50900`), `hosted-before-2026-12-23b` (`d5202f971`), `hosted-before-2026-12-23` (`266a01d36`), `hosted-before-2026-12-22d` (`43c88982a`), `hosted-before-2026-12-22c` (`daacfadc0`), `hosted-before-2026-12-22b` (`98cd471a5`), `hosted-before-2026-12-22` (`187d406bb`), `hosted-before-2026-12-21d` (`77b6c9b8f`), `hosted-before-2026-12-21c` (`fe18fe884`), `-21b` (`60a725032`) and `hosted-before-2026-12-21` (`ff4adde0c`)). Before that it pointed at `ff4adde0c`, which is `main`'s `7a8d70e88` (rehearsed in hosted mode, CI green three times, deployed 2026-12-20 05:05 UTC) plus the OpenAI model fix of issue #150 (deployed 07:20 UTC). The commit before it is tagged `hosted-before-2026-12-20`.

- **The app spec builds `hosted`** for both components (`eventschedule` and `scheduler`), with `deploy_on_push` off, so a push to `hosted` deploys nothing by itself. The spec is not changed to deploy: a spec PUT can redeploy the commit already built.
- **A deploy:** pick a `main` commit whose CI is green; tag the current `hosted` commit (`hosted-before-<date>`) and push the tag; `git push origin "<sha>:refs/heads/hosted" "--force-with-lease=refs/heads/hosted:<old sha>"` (quoted, with a variable written `"${NEW}:refs/..."`: zsh reads a bare `$NEW:r` as a modifier and the push fails); `POST /v2/apps/$APP/deployments` with `{}`; read each component's build log for the PHP version it installed (the buildpack takes the newest PHP that composer's `^8.2` allows, so a new PHP minor can arrive with any deploy); wait for ACTIVE; then the checks under "Every deploy". The web container's run command migrates.
- **A rollback:** DigitalOcean's rollback to the previous deployment, then move `hosted` back to the tag. Never `migrate:rollback` production: each migration is written so the commit before it runs on the new schema.
- **A hotfix:** fix it on `main` first. When `main` holds work that is not ready to ship, cherry-pick the fix onto the `hosted` commit, test it in a worktree of that commit (tests run on CI for `main` only), and deploy that. Every deploy, hotfix or not, needs the owner's go-ahead.
- **The sections headed "Released" below** were all live by 2026-12-20 (the Participants tab and the closed selfhost support intake went live that day, the rest earlier). What 17 of the 18 migrations of 2026-12-20 added has no section of its own: FAQ, selfhost support, sign-up review, first-event tried, vendor-map layouts and switch-off, federation welcome, poll votes, new-event settings, ticket price max/from/state, interest stamps and the translation requeue.

## Using this file

1. **Find what is live.** The running version is in the admin sidebar footer, and in the
   `<!-- Version: ... -->` comment at the top of every app page's source. It is
   `config('self-update.version_installed')`, which only moves at an "Update version" commit, so
   code committed after a bump ships under the bumped number.
2. **Work through every newer version, oldest first.** One deploy ships all of `main`, so it can
   carry several versions at once. Each version's "before" steps must still run before that deploy.
3. **Check the one-time steps of older versions are done.** The v1.0.130 scheduler worker cutover
   is the one still to check (see [v1.0.130](#v10130)).

Item labels are stable, because code and other docs cite them: P1 to P8 are v1.0.130's
pre-flight, P9 to P11 are v1.0.132's, and steps 1 to 9 are v1.0.130's runbook.

| Version | Tagged | What it needs from you |
|---|---|---|
| Released: v1.0.165, all of `main` up to `04110a597`: an event is saved whole or not at all, one list of scheduled tasks, the Events graphic's own header and list of events, checkout and guest pages in the page's language (2027-01-02) | live 2027-01-02, 13:17 | Nothing. One migration, `2027_01_01_000000_create_one_second_views_daily_table`, ran by itself. Rolling back: a graphic that is mailed on a schedule would show events its owner took off |
| Released: eleven fixes: which schedules an event's mail goes through and whose people have a say over it, the days of a repeating event, dates that cannot be read, and Following's list of duplicates (2027-01-02) | live 2027-01-02, 10:08 | Nothing. One migration, `2027_01_01_000001_add_gives_rights_to_event_role_table`, ran by itself |
| Released: `main` up to `235e11813`: the submit pages keep the fields they ask for, and a performer an event sent in brings is a new page of nobody's (2026-12-31) | live 2026-12-31, 12:38 | Nothing. No migration |
| Released: `main` up to `f01bb566d`: a photo download is packed in a file of its own (2026-12-31) | live 2026-12-31, 10:24 | Nothing. No migration |
| Released: `main` up to `707c1e4aa`: a schedule's save is stored whole or not at all, mail somebody waits for goes ahead of newsletters, and an event's save leaves other people's add-ons, performers and venues as they are (2026-12-31, morning) | live 2026-12-31, 08:54 | Nothing. No migration. Mail now goes on the `urgent` queue: a rollback past `44c8b58b9` needs `UPDATE jobs SET queue = 'default' WHERE queue = 'urgent'` first |
| Released: `main` up to `44c8b58b9`: a paid sale whose buyer was never mailed is mailed within minutes, a restored backup counts its tickets rightly, and the queue's workers read a queue named `urgent` first (2026-12-30, night) | live 2026-12-30, 21:55 | Nothing. One migration, a new empty table (`sale_mails`). A rollback to a release from before it, once mail goes on `urgent` (the next deploy): first `UPDATE jobs SET queue = 'default' WHERE queue = 'urgent'` |
| Released: `main` up to `de3f1bd8b`: the refactor of gift cards, payments and locks, a nightly check of the sales books, and who may read an event's sales, boost it and be invited (2026-12-30, evening) | live 2026-12-30, 17:17 | Nothing, no migration; the nightly check may put a row on `/admin` where old counts differ from the sales, and `/admin/queue` lists them |
| Released: six fixes: the venue and performer search answers only a search, and a schedule's newsletter, backup, calendar and deletion keep to the events it takes part in (2026-12-30) | live 2026-12-30, afternoon | Nothing, no migration; a curator's newsletter to ticket buyers reaches only those of its own events, and its backup holds the public part of the events it lists |
| Released: v1.0.161: a cancelled or paid booking, order or Invoice Ninja invoice is settled once and its seats come back, sign-up codes and guest forms count wrong tries together, a folder install no longer loops between its two addresses, and the web and the API write through one path (2026-12-29) | live 2026-12-29, evening | Nothing, no migration; "my code does not work" may be five wrong tries for that address: asking for a new code clears it |
| Released: one address opens at most 120 schedule, event and blog pages a minute (`LimitGuestPages`), a deleted sale is in none of the admin revenue figures, the schedule form's script in modules (2026-12-28) | live 2026-12-28, evening | Nothing, no migration. `GUEST_PAGES_PER_MINUTE` in the app spec changes the limit, 0 turns it off; after: count the 429s in the web component's request log; "Guest page limit reached", with what the visitor called itself, is in the container's own `storage/logs/laravel.log`, which each deploy empties |
| Released: "View demo" opens the demo schedule, not the homepage; v1.0.160 (2026-12-28) | live 2026-12-28, midday | Nothing, no migration |
| Released: a guest page's view counts when a browser has the page open (`GuestViewBeacon`), and the privacy policy says so; PHP packages with known security issues updated (Laravel 12.78.0); a schedule somebody runs is no longer deleted with its only event (2026-12-28) | live 2026-12-28 | Nothing, no migration; tell customers who ask that totals fall from that day; `guest_views_confirmed_since` in `settings` holds the day |
| Released: a proxy's folder header is ignored on hosted, webhooks through the API and three about the schedule itself, the embedded calendar's fixes (2026-12-27) | live 2026-12-27 | Nothing, no migration |
| Released: the new look on every marketing page, the guides and the blog; no comparison with other selfhosted projects; the longer plain event list on schedule pages; the health check's fix; App Update's words for the published Docker image (2026-12-26) | live 2026-12-26, evening | Nothing, no migration; after: look at `/about`, a `/for-*` page and a guide on a phone, and at the chat button beside them |
| Released: everything on `main`: the sign-in pages in their new look, one reminder to confirm a sign-up, one list of throwaway mail domains, the block list at checkout, and the schedule form's refactor (2026-12-26) | live 2026-12-26 | One migration (in the start command: `role_subscribers.confirm_reminded_at`); after: the Scheduler card lists `remind-unconfirmed-subscribers`, whose first run mails the unconfirmed sign-ups of the last week, once each |
| [Released](#released-seven-marketing-pages-in-a-new-look-and-one-homepage-2026-12-25) | live 2026-12-25 | Nothing; after: purge `/`, `/features`, `/pricing`, `/use-cases`, `/selfhost` and `/docs`, or wait ten minutes |
| [Released](#released-the-homepage-tested-against-the-one-before-it-and-a-curators-remove-button-2026-12-23) | live 2026-12-23 | Nothing; after: purge `/`, look at `/?home=new` and `/?home=old`, and check that `/admin/growth` counts two pages from zero |
| [Released](#released-the-film-and-the-features-are-back-on-the-homepage-2026-12-22) | live 2026-12-22 | Nothing; after: purge `/` |
| [Released](#released-the-homepage-leads-on-selling-again-2026-12-22) | live 2026-12-22 | Nothing; after: purge `/` |
| [Released](#released-the-homepages-lit-name-in-one-place-2026-12-22) | live 2026-12-22 | Nothing; after: purge `/` |
| [Released](#released-the-homepage-written-again-2026-12-22) | live 2026-12-22 | `migrate` (one column); before: note the Homepage test card's numbers; after: purge `/`, then try the page on a phone |
| [Unreleased](#unreleased-the-participants-tab-booking-details-issue-142-2026-11-28) | not yet | One migration (in the start command); check the Space grants no public read; after: upload a PDF on a test venue's participant and refuse a 6 MB file |
| [Unreleased](#unreleased-guest-portal-redesign-2026-11-22) | not yet | One migration (in the start command); after: look at a schedule page, an event page and a checkout on a phone and a laptop |
| [Unreleased](#unreleased-other-sites-on-browse-the-homepage-test-against-a-new-page-no-jquery-2026-11-18) | not yet | One migration (in the start command); before: check the site's custom header and footer code for jQuery; after: purge `/` at the edge, look at `/?home=new`, `/browse` and `/admin` |
| [Unreleased](#unreleased-federation-address-moves-network-search-and-the-home-schedule-2026-11-18) | not yet | Nothing; after: watch `/admin/federation` and the first `federation:maintain` run |
| [Unreleased](#unreleased-promoter-links-2026-11-11) | not yet | One migration (in the start command); nothing after |
| [Unreleased](#unreleased-donations-at-checkout-2026-11-11) | not yet | One migration (in the start command); nothing after |
| [Unreleased](#unreleased-apple-wallet-passes-2026-11-11) | not yet | Nothing until you choose to switch it on (env vars in the app spec) |
| [Unreleased](#unreleased-ticket-reminders-2026-11-10) | not yet | Two migrations (in the start command); after: watch the first hourly run's mail volume and bounces |
| [Unreleased](#unreleased-a-custom-domains-main-address-2026-10-22) | not yet | One migration (in the start command); after: one Direct domain set to its subdomain |
| [Unreleased](#unreleased-backgrounds-on-a-window-sized-layer-and-aurora-2026-10-22) | not yet | Two migrations (in the start command); after: optionally the background backfill in batches, then look at three schedule pages |
| [Unreleased](#unreleased-the-admin-dashboard-is-the-live-view-2026-10-22) | not yet | Nothing; open `/admin` and scroll |
| [Unreleased](#unreleased-boost-partners-appointment-hosts-and-the-appointment-api-2026-10-15) | not yet | Confirm the Meta token is a system user's, add `META_BUSINESS_ID`, `META_SYSTEM_USER_ID` and `APP_COMMIT`, check the Stripe platform webhook; after: the scheduler entry, then the pilot partner's setup |
| [v1.0.134](#v10134) | live (as v1.0.135 from 2026-10-08; past `b9777e3d9` by 2026-10-17) | A last `/admin/growth` download, a Stripe portal setting, an `audit_logs` size check, a `cache` table purge, a privacy-notice decision, then `GROWTH_DATA_TOKEN`; [GDPR](#gdpr-2026-10-04): 2FA on every admin first, then the policy-change notice |
| [v1.0.133](#v10133) | 2026-09-25 | Four read-only queries, the image backfill, a sitemap cache key, a Cloudflare purge |
| [v1.0.132](#v10132) | 2026-09-23 | The ticket amnesty migration by hand, a `SESSION_LIFETIME` decision, a MySQL check, the federation welcome order |
| [v1.0.131](#v10131) | 2026-09-10 | Nothing; four optional features |
| [v1.0.130](#v10130) | 2026-09-04 | The edge-cache and scheduler-worker cutover, nine steps |

## Every deploy

1. **Push to `main` and wait for green CI** (P8). `.github/workflows/test.yml` runs the Unit and
   Feature suites and the sitemap-manifest check on every push. CI cannot see an untracked file,
   so check `git status` for `??` lines first.
2. **Read the app spec** (P3; how, below), and note the active deployment ID: a rollback targets
   it.
3. **Snapshot the database** (P1) when the version has a migration whose `down()` cannot restore
   data.
4. **Click Deploy in the DigitalOcean console.** `deploy_on_push` is unset, so nothing deploys on
   its own. `migrate --force` runs in the start command, so a slow migration shows as a slow
   deploy. The version sections say which migrations to run by hand first.
5. **Check after:**
   - the deployment is `ACTIVE`;
   - `/admin` shows no new alerts;
   - `/admin/queue` shows no failed-job spike and a fresh Scheduler card;
   - spot-check the homepage, a schedule page, an event page and checkout.
6. **Cached marketing HTML stays up to 10 minutes stale**, plus serve-stale. For an urgent marketing
   fix, purge Cloudflare after the deploy.

*Undo:* console rollback to the deployment ID from item 2. A rollback restores code, not data. If
the scheduler stops, see [If something goes wrong](#if-something-goes-wrong).

### The app spec is production config

Production config for the hosted install IS the app spec - there is no `.env` on the container.
The console's spec editor shows it, and this reads it without a browser:

```bash
TOKEN=$(grep '^DO_API_TOKEN=' .env | cut -d= -f2- | tr -d '"')
APPID=$(grep '^DO_APP_ID=' .env | cut -d= -f2- | tr -d '"')
curl -s -H "Authorization: Bearer $TOKEN" "https://api.digitalocean.com/v2/apps/$APPID" \
  | jq -r '.app.spec.envs[] | "\(.key)=\(.value)"' | sort
```

> **Never commit an app spec to this repo, and never `doctl apps update --spec` from a stored
> file.** `DigitalOceanService::syncDomains()` reads the live spec and PUTs it back at runtime to
> add and remove customer custom domains. Applying an older spec deletes every domain added since
> it was captured. The console's spec editor is safe because it loads the live spec first.

### Never save an env var blank

**Never save an app spec variable blank.** `env()`'s second argument fires only for a *missing* key, never
for a present-but-empty one, which is why most of these read `env('X') ?: default` instead. A
blank `CACHE_STORE=` is not a fallback to `file`: it is `''` reaching `CacheManager::resolve()`,
throwing `Cache store [] is not defined` on the first cache read anywhere in the app. P3 checks
for exactly this, because a blank value looks identical to a set one in the console.

### Must not add: `APP_NAME` and `SESSION_COOKIE`

`APP_NAME` and `SESSION_COOKIE` are both absent, and have to stay that way unless v1.0.130's step 4
Cloudflare rule changes with them.

`config('app.name')` is the hardcoded string `Event Schedule`, so `APP_NAME` is never the display
name. It is read in exactly three places, each as an input to a *default* for something else: the
session cookie name (`config/session.php`), the cache key prefix (`config/cache.php`) and the
Redis key prefix (`config/database.php`). Setting it renames the session cookie to
`event_schedule_session`, which signs everyone out and silently breaks the bypass expression that
hardcodes `laravel_session`. It also moves the cache prefix, which with `CACHE_STORE=database`
orphans every existing key, the scheduler heartbeat and every `withoutOverlapping()` mutex
included.

A new secret goes in the console as an **encrypted, app-level** variable, never in a stored spec
file.

## Released: seven marketing pages in a new look, and one homepage (2026-12-25)

No migration, no env var.

**What ships.**
- `/`, `/features`, `/pricing`, `/use-cases`, `/selfhost`, `/docs` and `/browse` are drawn anew, light and dark, with a header and a footer of their own (`resources/views/marketing/daylight`, `resources/css/daylight.css`). Every other marketing page keeps the look it had.
- The test between two homepages is over and everybody sees the one page. `/?home=new` and `/?home=old` still answer, both with it. The old and new counts on `/admin/dashboard`'s Sign-ups panel go with the test.
- A plan's button on `/pricing` carries the plan to sign-up.

**After.** The edge keeps the old pages for up to ten minutes, or purge the seven addresses.

The support chat is off on a developer's machine, so look at its button on the live pages: the first deploy drew it as a tall blue blob for some forty minutes, because the look's `.group` reached it (`DaylightPagesTest` holds that now).

**Undo.** Move `hosted` back to `hosted-before-2026-12-25` and deploy; nothing in the database changed.

## Released: the homepage tested against the one before it, and a curator's remove button (2026-12-23)

No migration, no env var.

**What ships.**
- Half the visitors to `/` see the homepage written in 2026-12 and half the one that ran before it, on one address (`HeroExperiment::PAIR_ROUND`, `pair_lights` and `pair_classic`). Both pages are in the one document and the browser draws one of them, because the edge caches `/` by its address alone; how is in `docs/CACHING.md`. A visitor with no script, a crawler included, gets the new page.
- `/?home=new` and `/?home=old` show one page whoever is looking and count nothing: they are the addresses to hand to somebody.
- A curator can take an event it only lists off its own calendar: "Remove from schedule" on the event's card, in a day's list and in a phone's list of the Schedule tab. The event itself is not touched, and one that came through a source stays off.

**After.** Purge `/` at the edge. Open both addresses above. `/admin/growth` shows a card with two pages counting from zero; the counts of the page that ran alone since 2026-12-22 are not part of it. Its looks are 4, 7 and 10 weeks from the first visitor, and nothing ends by itself: the card's button ends it.

**Undo.** Ending the test on `/admin/growth` leaves one page for everybody, with no deploy.

## Released: the film and the features are back on the homepage (2026-12-22)

**What ships:** two sections after the ticket fees. The silent half-minute film plays while it is on
screen (the files were still in `public/videos`), and pressing it opens the three-minute tour; the
features stand below it as Plan, Promote and Sell, then twelve more by name, each a link to its page.
No migration, no env. After: purge `/` in Cloudflare (or wait ten minutes).

## Released: the homepage leads on selling again (2026-12-22)

**What ships:** the headline is "Promote and sell from your event calendar" once more, over the new
page, and the ticket fees stand right after the example page. The homepage's numbers are counted under
a new key, `lights_sell`. No migration, no env. After: purge `/` in Cloudflare (or wait ten minutes).

## Released: the homepage's lit name in one place (2026-12-22)

**What ships:** the name is lit on the example page only, which moves up into the first screen under
the headline and the box; the header and the close have none, and the place kept for theirs among the
real events is a flat colour. Names and colours no longer change by themselves. "Save the picture" is
gone with the sign it saved. No migration, no env. After: purge `/` in Cloudflare (or wait ten minutes).

## Released: the homepage, written again (2026-12-22)

**What ships:** a new `/`. The visitor's name is lit up as a sign (WebGL, with a plain
glow where there is none), and that name and its light run through a working example of their page,
a row of real upcoming events with a place for theirs at its end, and what a night's tickets cost on
four platforms, with sliders for how many and at what price. Every sign-up button says "Start free",
the header's included (on `/` only). Name and light ride the sign-up link and are what a first
schedule starts as (`?schedule=`, `?look=`, session `signup_schedule_look`). Both pages of the homepage test and the
looping reel are gone, and the test is a baseline again, under a new key (`home_lights`, `lights_sell` since the evening).

**Before the deploy:** note the numbers on the "Homepage test" card on `/admin/growth`: it shows
only current variants, so the page round's two rows leave it.

**Also new:** a flyer can be dropped on the page. AI reads it, the example becomes their page in the
flyer's colours, and "Start free" takes it through sign-up to a live schedule with the event on it.
A schedule's page and its event pages have two designs (Style > Page design): Bold, the one on the homepage, and Calm,
the page as it was. Every schedule that exists stays Calm; a sign-up from the homepage starts in the
design it was looking at. The preview is a dark page in both, whatever the site around it is, as a
new schedule is by itself.

**Migration:** `2026_12_22_000000_add_page_design_to_guest_page_settings` (one column, small table).
**Env, optional:** `MARKETING_FLYER_READS_PER_DAY` (300): how many flyers AI reads a day for everybody
together; 0 switches the reading off and leaves the page working.

**After the deploy:**
1. Purge `/` in Cloudflare (or wait ten minutes).
2. On a phone and a laptop, signed out: type a name, change what is on and the look, press Tickets,
   then the button. The sign-up address carries `schedule=` and `look=`.
3. Drop a flyer, press Start free, sign up with a new address and save: the schedule is public with
   the event and the flyer on it. `/admin/usage` counts one flyer reading.
4. `/admin/growth`: the card shows one headline as a baseline, counting from zero.
5. Look at the events under "Already in lights.": they are picked by rule (`StreetPick`), from
   what `/browse` may show. An admin has Hide event and Hide schedule on each. A flyer's shape has to
   be recorded for it to stand there, and with fewer than three that fit the section is not printed.

**Watch:** signups per visitor on that card against the figure noted before, over two full weeks.

*Undo:* console rollback. The old pages and their counts come back as they were.

## Released: the selfhost support intake stays closed (2026-12-17)

**What ships:** the nexus's half of selfhost support (`Api\SelfhostSupportController`, the
`/api/selfhost-support/*` routes that selfhosted installs' servers call) is closed unless
`SELFHOST_SUPPORT_ACCEPTING=true` is in the app spec: every route answers 404, and an install that
asks hides its Support page for a day and points its admin at the support email. Until 2026-12-17
it defaulted to open. Nothing changes at deploy: no install has the install side switched on
(`SELFHOST_SUPPORT_CHAT` is off by default).

**To launch it:** add `SELFHOST_SUPPORT_ACCEPTING=true` to the app spec, then deploy. To close it
again, remove the variable (never save it blank).

## Released: the Participants tab, booking details (issue #142, 2026-11-28)

**What ships:** a Participants tab on a schedule's admin pages, shown only where its own events
name participants (`App\Services\Participants`, `/docs/managing-schedules#participants`): the
team's private booking details about each one (contacts, notes, promo text, files and links,
photos), a Today and Tomorrow strip, and a "Booking details" link on each participant in the event
form. Uploading files and photos is Pro; links are on every plan. Team viewers read photos, promo
text and what is marked for them. Nothing is written to a participant's own page, and nothing is
sent to anyone. Nothing exists until an owner adds something, so nothing changes for anyone at
deploy. The privacy policy (clause 01) says what organizers keep about the people they book.

**Migration:** `2026_11_28_000000_create_participant_booking_tables` creates three new tables
(`participant_bookings`, `participant_booking_contacts`, `participant_booking_items`; foreign keys
to `roles`, no change to an existing table). Runs in the start command.

**Storage:** files and photos are written to the default disk under `participant-files/` with
private visibility and `Cache-Control: private, no-store`, and served only through the app. As
with the vendor map, check the Space has no bucket policy granting public read. At most
`GalleryUtils::maxUploadBytes()` a file (5 MB on hosted, `public/.user.ini`) and 250 MB a schedule.

**Growth data:** schema 30 to 31 (`features` gains `participants` and `participant_bookings`).

**Policy notice:** clause 01 of the privacy policy changed (its date moved to November 28, 2026);
decide whether this one needs the policy-change notice.

**After:** on a test venue with an act on one of its events, open Participants, upload a PDF and
open it, try a 6 MB file (refused with the advice to add a link), and add a link.

## Released: vendor map for markets, fairs and expos; "Event schedule" in the UI (2026-11-23)

**What ships:**
- **"Talent" leaves the UI:** the standard schedule type reads "Event schedule" (code, database,
  URLs and the API keep `talent`); performers on an event are the Lineup.
- **Vendor map** (`App\Services\VendorMaps`, `/docs/vendor-maps`): an organizer draws the market
  (by hand, or from photos read by Gemini area by area), shares one vendor link (Pro), reviews
  requests on the map, calls off a day; shoppers open `/{schedule}/map` from a QR sign (on a phone,
  the market's areas first). New marketing pages: `/features/vendor-map`, `/for-craft-fairs`,
  `/for-flea-markets`, `/for-conferences-and-expos`.
- **Plural forms:** `App\Support\PluralSelector` reads exact forms beside a language's own; four
  existing Russian and Romanian strings that read wrong for 21 or 101 now read right. No other
  string changes.

**Migration:** `2026_11_23_000000_create_vendor_maps_tables` creates six new tables (no change to an
existing one; foreign keys to `roles`, `events` and `users`). Runs in the start command.

**Scheduler:** `app:send-vendor-map-notices` (every 5 minutes) and `app:prune-vendor-map-drafts`
(hourly), on both rails. Nothing is backfilled and no mail goes out on deploy: every mail answers
a request made after it.

**Storage:** AI photos and vendor photos are written to the default disk with private visibility
(the bucket's per-object ACL; check the Space has no bucket policy granting public read). Public
copies (`vmthumb_*`, `vmpic_*`) are written public, as other images are.

**After:** open `/features/vendor-map`; as an organizer, Actions > Set up a vendor map on a test
venue, draw two spots, open `/{schedule}/map` on a phone; check `/admin/queue` shows the two new
scheduler entries running.

## Released: guest portal redesign (2026-11-22)

**What ships:**
- **Every public page on one stage** (`partials/guest-stage-styles`): the schedule, event, ticket,
  form, booking, gift card, carpool and embed pages. Dark ink by default with a light version,
  Rubik, big type, the schedule's own background as a glow across the top.
- **Page style** (Style > Background): Automatic or one of the six palettes, stored in
  `guest_page_settings.page_mode`. The first guest page a visitor opens sets light or dark for the
  visit (`es_gp_mode`, a session cookie on the base domain; `#es_mode=` on links to a schedule's
  own domain). Neither is read by the server, so the edge cache is unaffected.
- **One or two coming events** are drawn as large cards with the whole flyer; three or more stay
  the list.
- **A filled button's label holds 4.5:1:** a mid accent such as the default `#4e81fa` is deepened
  a little along its own hue so white text reads on it (`GuestTheme::labelledFill()`).
- **Image variants:** a PNG is budgeted at 8 bytes a pixel while it decodes (Sentry
  EVENTSCHEDULE-PHP-51: a 6250px PNG killed the scheduler container on every retry). The stuck job
  was already cleared by hand on 2026-11-22 (schedule 23616 recorded as `too_large`).

**Migration:** `2026_11_22_000001_add_page_mode_to_guest_page_settings`, one `varchar(8)` with a
default on `guest_page_settings` (a small table). Runs in the start command.

**After:** look at a schedule page, an event page and a checkout on a phone and on a laptop, in the
visitor's light and dark.

## Released: other sites on /browse, the homepage test against a new page, no jQuery (2026-11-18)

**What ships:**
- **Events from other sites stand on the `/browse` wall** among this site's own, marked with a globe
  and the site's name, at most four at a time and one per schedule, with "More from other sites"
  after the wall. A switch heads the wall (All events / From other sites); that view
  (`?show=network`, noindex) lists every listing, 24 at a time up to 192. `?lang=` no longer
  filters it alone (`language` does). Their pictures get light copies, queued a few at a time by
  `federation:maintain` (`GenerateFederatedImageVariants`).
- **The homepage test is a page round:** today's page (`home_today`) against a new homepage,
  "Keep the money" (`home_new`, `marketing/partials/home-new`), half of visitors each, in one
  stored copy of `/`. `promote_sell` is retired. Nothing ends it by itself: the "Homepage test" card
  on `/admin/growth` gives its look dates (4, 7 and 10 weeks) and its End buttons.
- **Admin dashboard:** four panels at the top (Visitors, Revenue, Sign-ups, Active users), MRR over
  the last 12 months under the revenue figures (the months before this one rebuilt from
  subscription dates at today's prices), and the trials' ARR beside their MRR.
- **jQuery is no longer loaded** on any page. The app's own scripts are covered; code pasted into
  a custom header or footer that calls `$(` or `jQuery` would now throw.
- "Federation" reads "the Event Schedule network" on the docs and `/selfhost`, `/saas` and
  `/open-source`.

**Migration:** `2026_11_18_000000_add_image_variants_to_federated_events_table`, one nullable JSON
column on `federated_events` (a small table). Runs in the start command.

**Before the deploy:** check `/admin/settings` for custom header or footer code that uses jQuery
(`$(`, `jQuery`); if there is any, it has to load jQuery itself.

**After the deploy:**
1. Purge `/` in Cloudflare (or wait ten minutes), so the stored copy holds both pages.
2. Look at `/?home=new` and `/?home=full` (a preview: nothing is counted), then `/` in a private
   window a few times: either page, never one flashing into the other.
3. `/browse`: posters from other sites carry the globe; the switch opens `?show=network`.
4. `/admin`: the four panels and the MRR line.
5. Week 2: a guardrail look at the Homepage test card; stop on today's page if signups per visitor
   are clearly down on the new one.

*Undo:* console rollback. A rollback puts `promote_sell` back as the one headline; the round's
counts stay under its keys.

## Released: federation address moves, network search and the home schedule (2026-11-18)

**What ships:**
- **An approved install that changes its address stays listed.** A push or a registration from
  another address no longer sends an approved install back to pending (which took its listings off
  `/browse`): only the scheme or a `www.` changing is taken on the spot; anything else is a claim
  on `/admin/federation`, adopted by Accept or, hourly, by `federation:maintain` when the OLD address
  redirects to the claimed host (`FederationAddressService`). An adopted address mails the operator
  (`FederationAddressConfirmed`). Every API answer now says which address the network has, so an
  install on this release holds its events while they differ and sends everything again once they
  agree; reconcile reports a listing whose link is off the install's address as missing, which
  installs of every release already re-send.
- **`/search` lists network events** (name, blurb, schedule, venue, city), as `/browse` does.
- **Selfhost only: a home schedule** (Admin > Settings > Home schedule) shown at the site's root,
  with a dashboard banner for an install with one schedule. Nothing on the nexus.

**No migration, no build, no env var.**

**After the deploy:**
- `federation:maintain` now makes up to ten outbound requests an hour, one to each claiming
  install's OLD address (through the SSRF guard). It may adopt claims already standing and mail
  each of those operators once.
- An install that an earlier host change sent back to pending stays pending: review it on
  `/admin/federation`.

*Undo:* console rollback. Addresses adopted meanwhile stay adopted; that is the record being right.

## Released: promoter links (2026-11-11)

**What ships:** a Promoters tab on each schedule (Pro; owners and admins): a link per promoter,
`?via=CODE` on any of the schedule's guest pages, with clicks, tickets, revenue and an optional
commission per link. A sale is credited only for the schedule's own events, while it is Pro.
Nothing is credited until an owner adds a link, so nothing changes for anyone at deploy. The
privacy policy (clause 06 and the cookie table) names the new `es_via` cookie, set only with
marketing consent.

**Migration** (the start command runs it):
- `2026_11_11_000002_create_promoter_links`: a new `promoter_links` table and a nullable,
  indexed `sales.promoter_link_id` (no foreign key). Adding the index builds it online on
  MySQL 8 (in place, concurrent reads and writes), so `sales` is not copied or locked.

## Released: donations at checkout (2026-11-11)

**What ships:** Tickets > Checkout gains "Ask for a donation at checkout" (Pro): up to three
suggested amounts, an optional own amount and a line above them; buyers add a donation under
their tickets, and a free ticket with donations on is pay what you want. Paid through Stripe,
PayPal, Payfast or Razorpay only; refused in a cart. Off on every event until its owner turns it
on, so nothing changes for anyone at deploy.

**Migration** (the start command runs it):
- `2026_11_11_000001_add_donations`: four columns on `events` (a switch, the amounts as JSON, a
  switch, a 120-character line) and a nullable `sales.donation_amount`. Both are columns added at
  the end with defaults or NULL, which MySQL 8 does in place without copying the tables.

## Released: Apple Wallet passes (2026-11-11)

**What ships:** "Add to Apple Wallet" beside Google's button (ticket page under the QR code, order
page, confirmation and reminder emails), a signed `.pkpass` built on tap. **Off until configured**:
with the variables unset nothing shows and `/ticket/wallet/apple/...` answers 404. The ticket
page's wallet row moved from the bottom of the ticket to under the QR code (Google's too).

**To switch it on (your decision, no deadline):** in the app spec, as app-level variables,
`APPLE_WALLET_PASS_TYPE_ID`, `APPLE_WALLET_TEAM_ID`, `APPLE_WALLET_CERTIFICATE` (the `.p12`
base64-encoded, encrypted) and `APPLE_WALLET_CERTIFICATE_PASSWORD` (encrypted); see
`docs/APPLE_WALLET_SETUP.md`. On the hosted install the button is plain text: Apple's badge files
are licensed per developer account and must never be committed to this public repository (the
folder is in `.gitignore`), and the app platform builds from git. Then add a pass from a real
ticket on an iPhone and scan it at `/scan`.

## Released: ticket reminders (2026-11-10)

**What ships:**
- `app:send-ticket-reminders`, hourly on both rails: one email to every paid sale (tickets, free
  tickets, registrations) before its date, a day before unless the owner changes it at Schedule
  settings > Tickets > Reminders (3 hours, 1, 2 or 3 days, or off). **On by default only for a
  schedule that pays (Pro or Enterprise, not a trial) or has its own email settings**; a free
  schedule's reminders would go through our mail server, so they are off until its owner switches
  them on (`Role::optionalMailOnByDefault()`, decided 2026-11-12).
- The interest list's reminder stands down for an address the ticket reminder will reach.

**Migration** (the start command runs it):
- `2026_11_11_000000_create_ticket_reminder_settings_table`: a new table with a foreign key to
  `roles` (a ten-second lock wait).
- `2026_11_12_000000_ticket_reminders_follow_the_default`: `enabled` becomes nullable, NULL meaning
  the owner has not chosen. The table is empty on the hosted install at this deploy.

**The first run after the deploy** reminds every eligible sale of a paying schedule (or one with
its own email settings) whose date starts within about the next 24 to 36 hours (36 because a
reminder that would land at night goes at 20:00 the evening before): roughly a day's worth of
those schedules' sales at once, through the shared platform mailer for a paying schedule without
its own email settings. It is capped at 2,000 a run (`TICKET_REMINDER_RECIPIENT_BATCH`)
and staggered 50 every 15 seconds; the rest follow on the next hourly runs.

**After the deploy:**
- The Scheduler card on `/admin/queue` lists `send-ticket-reminders`.
- Watch the mail provider's volume and bounces, and the failed-jobs count on `/admin/queue`,
  over the first two hours.
- To stop every reminder at once without a rollback, set `TICKET_REMINDERS=false` in the app spec
  (app-level, both components) and redeploy.

## Released: a custom domain's main address (2026-10-22)

**What ships:**
- In Direct mode an owner picks the main address (Schedule > Settings, the custom domain block,
  Enterprise only): the domain, which is every schedule's choice until it is changed, or the
  subdomain. The custom domain keeps serving every page either way.
- With the subdomain as main, the canonical, og:url, hreflang, breadcrumb and structured data
  name it on both hosts, the global sitemap lists the schedule and its events, the custom host's
  robots.txt points at the global sitemap (its own `/sitemap.xml` stays a 404), and mail, shared
  links, the QR code, generated text, graphics and the admin's copy link use it.
- The subdomain field shows in Direct mode once the subdomain is main, so a rename there is an
  ordinary save. It forgets the custom host's cached lookup (`custom_domain:{host}`), or the
  domain would route to the old name for ten minutes.

**Migration** (the start command runs it):
- `2026_10_22_000002_create_custom_domain_settings_table`: a new table, one row per schedule
  whose owner chose. No row reads as the domain, so nothing changes until somebody chooses.

While the web container migrates, the scheduler worker already runs the new code: a mail or
graphic job for a Direct schedule in those seconds can report a missing `custom_domain_settings`
table to Sentry once and is retried. Noise only.

**After the deploy:** set one Direct schedule's main address to its subdomain. View-source on
the custom domain: the canonical names `{subdomain}.eventschedule.com`, and the page and its
links still answer on the custom domain. Then set it back if it was a test.

**Undo:** a rollback leaves the table unread; every Direct domain is its own main address again.

## Released: backgrounds on a window-sized layer, and Aurora (2026-10-22)

**What ships:**
- A schedule's gradient or picture background is drawn on a layer fixed to the window
  (`.gp-bg`, `partials/guest-background`) instead of on `body`, so the calendar no longer enlarges
  a picture to the length of the page; the background stays put while events scroll, in the
  calendar as in the list. A Pro schedule whose custom CSS styles the page background on `html`,
  `body` or `:root` keeps the old rule on `body` (`Role::customCssStylesPageBackground()`).
- Uploaded backgrounds gain a 3840 derivative (`ImageUtils::PAGE_VARIANT_WIDTHS`), used from a
  1280px window on a retina screen when the original is wider than 1920. Never the original.
- A new background type, Aurora (`App\Services\GuestPages\Aurora`, table `aurora_settings`): lights drawn by
  the browser from the schedule's colours. New schedules (the form and the API) start on it with
  a random palette and that palette's accent; existing schedules are unchanged. A partner that
  creates schedules through the API now gets that too, a random accent instead of `#007bff`.
- The schedule form's Style tab samples the header picture on the server for Match header
  (cached a month per picture), so the first open of each schedule's form after the deploy reads
  its header once.

**Migrations** (the start command runs them):
- `2026_10_22_000000_add_aurora_to_roles_background` appends `aurora` to `roles.background`
  (metadata only, waits at most 10 seconds for its lock, safe to re-run). Its `down()` does
  nothing on purpose.
- `2026_10_22_000001_create_aurora_settings_table` (waits at most 10 seconds, safe to re-run).
  Its `down()` drops the table; Aurora schedules then draw from their accent.

While the web container migrates, the scheduler worker already runs the new code: a header
variants job or a backup export in those seconds can report a missing `aurora_settings` table to
Sentry once and is retried. Noise only.

**After the deploy:**
1. Optional, any time: `php artisan images:backfill-variants --roles --slot=background --limit=50`
   in batches on the console container until it reports nothing left. Every uploaded background
   is selected (each lacks `w3840`), and each row re-encodes 960, 1920 and 3840. Until a row is
   done its page uses the 1920 file, so nothing waits on this.
2. Look at three schedule pages: one on a built-in picture in the calendar view (the picture
   holds still and is far less enlarged), one on an uploaded picture, and a new schedule (Aurora,
   in light and in dark mode).

**Undo:** a rollback in the console leaves Aurora schedules on the layout's plain ground (old
code has no `aurora` branch) until they are switched back to another type; nothing errors.

**Selfhost:** a backup taken after this release that holds an Aurora schedule cannot be restored
on an older install (the enum value is missing). Update first.

## Released: the admin Dashboard is the live view (2026-10-22)

**What ships:**
- `/admin/dashboard` is what `/admin/realtime` was (the live view), with a short Revenue card in
  its top corner (MRR, ARR, paying, in trial, at risk) and the old dashboard's cards under it:
  newest schedules and events, sign-ups, active users, sources, upcoming events, federation and
  the system line. The headline tiles, Latest sign-ups, the five-minute views line and the full
  revenue card are gone from the dashboard: the MRR by plan and the "Outside Stripe" line are on
  `/admin/revenue` (`#mrr-by-plan`), beside the boost markup. The Realtime tab is gone; `/admin/realtime` redirects to the dashboard
  with its query string, filters included.
- The page sends nothing that takes time: the live part polls `/admin/realtime/data` as before,
  Revenue is `/admin/dashboard/revenue`, and the cards are three panels
  (`/admin/dashboard/panels/{recent,growth,platform}`) fetched as they near the screen. Each
  panel and Revenue sends a `Server-Timing` header for its own cards.
- A schedule's page on the board, in Top pages and in a visitor's timeline has a link to the
  schedule in the admin beside the arrow to its public page; a recent schedule's name opens it in
  the admin.

**After the deploy:**
1. Open `/admin` (password confirmation first): the page should draw at once, the live view a
   moment later, and Revenue in the corner. Scroll: each group of cards fills as it comes up.
2. In the network panel, the three `panels/*` requests and `revenue` each carry `Server-Timing`.

No migration, no env var.

## Released: whole-page rounds for the homepage test (2026-11-16, 2026-11-18)

**What ships:** the machinery for testing two whole homepages (`App\Services\Marketing\HeroExperiment`: both
pages in one document, the browser showing one, an even split that nothing ends by itself, and a
"Homepage test" card on `/admin/growth` with each page's visitors, clicks, signups and how many
saved a schedule and an event). It was built for a light copy of today's page, which never went
live and is gone; the round it runs is the one in the entry above. Needs `npm run build` (one line
in `marketing-home.js` keeps a hidden film from downloading). No migration, no env var.

## Released: homepage pass, one headline (2026-10-22)

**What ships:**
- **One headline.** The homepage test serves `promote_sell` ("Promote and sell / from your event
  calendar") alone. `plan_sell` and `plan_sell_short` are retired; their counts stay under their
  keys. A single headline never becomes a candidate or a winner, so the picker, the beacons and
  the `?hero=` sign-up credit keep running, and `/admin/growth` and the growth pull show the phase
  `baseline`.
- **The page under it changed too:** shorter act bands and night, the money section retitled
  ("Event ticketing with zero platform fees") with Pro's price beside it, comparison links, a
  "Switching from Eventbrite?" line, two new FAQ answers, the poster wall in more of its colour
  with a "Coming up on Event Schedule" label once most of its 25 posters are real events, and on phones a bar at
  the foot of the screen with the sign-up button.
- **Homepage quotes** at `/admin/settings#home-quotes` (nexus only). Nothing shows until a quote
  is saved. Each is credited to a schedule (its picture and page) and, optionally, to the person
  who said it. Names live in the setting only, never in the repo.

**After the deploy:**
1. **Do not reset the headline stats.** `promote_sell` keeps its counts. But the page under the
   headline and the phone bar both change the click rate from the deploy day, so read
   `hero_test.daily` split at that date, never the totals across it.
2. The homepage's social card (`public/images/social/home.jpg`) was regenerated with the new
   headline and ships in this change (`php artisan app:generate-social-images --page=home --force`
   stamps the default). Its URL carries no version, so re-scrape it in the Facebook debugger and
   the LinkedIn inspector.
3. Enter the first quote at `/admin/settings#home-quotes`: the schedule's subdomain, the quote as
   the customer wrote it, their role, and their name only with their permission. The section
   appears on the homepage within the edge's 10 minutes.
4. View-source on the signed-out homepage after the edge copy expires (about 20 minutes, up to 2
   hours, `docs/CACHING.md`): the picker's `var variants` should hold `promote_sell` alone.

## Released: calendar syncs that published a private calendar (2026-10-18)

A standing Google, Outlook or CalDAV sync put everything it read straight onto a schedule's
public page, and one schedule published somebody's whole work calendar that way (dial-in codes,
Zoom links with the password, an email thread about a child's doctor).

**What ships:**
- **New syncs arrive as drafts.** The owner publishes from the review page
  (`/{schedule}/calendar-review`) or turns on "Publish new events automatically" for that
  calendar. Starting to read a calendar needs one the owner chose (the main calendar was the
  silent fallback).
- **Syncs that publish today keep publishing.** The first migration backfills their consent. The
  filters below apply to them as well.
- **Filters.** Entries the calendar marks private or confidential, invitations the owner declined,
  out-of-office blocks and cancelled meetings are not read in; one already public is taken off
  when the calendar starts saying so. Meeting details (a passcode, a dial-in code, a link with the
  meeting's password) or an email made into an entry wait for the owner even with publishing on.
  A meeting link is never a venue. Nothing people hold tickets to is ever taken off.
- **`/admin/private-calendars`**, with an amber alert row: schedules whose imported events look
  like a private calendar, and four audited steps (Hide, Pause, Tell the owner, Mark reviewed).
- **Publishing a synced draft** no longer duplicates it in the owner's calendar, and hiding or
  deleting one no longer deletes the owner's own entry.

### Migrations

Four new tables, none touching `roles` or `events`. Each waits at most 10 seconds for its locks
and is guarded, so a run that stopped half way can be run again.

| Migration | What it does |
|---|---|
| `2026_10_18_000000_create_calendar_sync_settings_table` | Per-schedule sync settings. Backfills `{provider}_publishes = 1` for every live `from`/`both` sync, 500 schedules a batch |
| `2026_10_18_000001_create_calendar_import_holds_table` | The events a sync is keeping off the page, and why |
| `2026_10_18_000002_create_calendar_exposures_table` | What the private-calendar sweep found, per event |
| `2026_10_18_000003_create_calendar_exposure_reviews_table` | What the operator did, per schedule |

### Scheduled entries

- **New: `calendar-exposure-scan`, every 15 minutes, both rails, every install.** It reads 2,000
  event ids a run (a full pass of 1M ids takes about five days, so the admin page fills over the
  first week) and takes down venue placeholders an import made out of meeting links.
- **Changed: the three syncs.** Each schedule's sync gets one full read of its window, so the
  filters reach events read in before them: at most 10 a run per provider, none started after two
  minutes, and in a `/translate_data` request one in the whole request, saving its place after 20
  seconds. The catch-up takes a few runs on the hosted install. Before it, the sync reads what
  changed through its stored token as on any run; the full read only judges, creates nothing and
  keeps no token of its own.

### What the first runs do to existing schedules

- An existing publishing sync whose public events now show meeting details or an email thread has
  those events taken off its page (drafts, never deleted), and the owner gets ONE mail saying so.
- A cancelled meeting follows the schedule's "when an event is deleted" setting; under the default
  (keep it) it is hidden, not deleted.
- Nothing an owner edited here is rewritten by the full read: it re-judges entries, it does not
  copy them over again. An event the owner deleted here is not brought back.
- **Events read in before 2026-10-04** carry no source, and a push writes the same mapping row a
  pull does, so the full read takes them off only for what the calendar says (private, declined,
  out of office), never for their text. Meeting details in those are for
  `/admin/private-calendars`, whose sweep does list them: the schedule that started this is
  likely among them, so hide its events from there rather than waiting for the sync.

### After the deploy

1. `/admin/queue`: the Scheduler card lists `calendar-exposure-scan`.
2. `/admin/private-calendars` opens. The schedule that started this should appear within the
   first pass, and is dealt with through its four steps.
3. Connect a test schedule to a Google calendar with a Zoom invite in it: the event arrives as a
   draft, no venue is made from the link, and the Schedule tab says it is waiting.

**Watch for** the `calendar_exposures` row on `/admin`, and on `/admin/logs` any "Failed to sync"
lines that started with this release.

**Undo:** a console rollback restores the code; the tables can stay. Events already hidden stay
drafts (the review page is gone with the rollback, so publish them from their own form).

## Released: boost partners, appointment hosts and the appointment API (2026-10-15)

Everything on `main` from 2026-10-15 for one partner network (its name stays out of this repo),
built as one piece of work. Nothing changes for any existing account until a platform admin
enables a boost partner, or an owner gives an appointment type a host.

**What ships:**
- **Boost partners.**
  - An account that owns many schedules runs every boost on them under ITS OWN Facebook Page and
    Meta ad account.
  - A boost is a request. It launches when the partner has approved its current version AND
    recorded payment for its current budget.
  - Meta bills the partner's ad account. We charge the partner 20% of actual monthly spend, by
    card, with an emailed statement.
  - The partner works from three pages (`/boost/requests`, `/boost/campaigns`,
    `/boost/statements`), a Boosts tab in Settings, and nine `/api/boosts` endpoints usable with
    the partner account's own key.
  - Enabled per account at `/admin/boost` (the Boost partners card), and only while
    `BOOST_PARTNERS_ENABLED` is set.
  - `docs/FEATURES.md` ("Boost partners") has the rules.
- **Appointment hosts.** An appointment type can be hosted by an owner or admin of its schedule.
  Conflicts are then checked per host, across every schedule they host on.
- **Appointment API.** `GET /api/schedules/{subdomain}/appointment-types`,
  `GET /api/appointment-types/{id}/slots` and `POST /api/appointment-types/{id}/bookings`, for a
  voice agent booking on a guest's behalf. Pro, like the rest of the API.
- **API rate limits.** These now count per account for a key that works, and per visitor address
  (`Blocklist::address()`, not the proxy's) for a missing or wrong key. Every client gets the same
  or more room; nothing is tighter for anyone.
- **Growth data.** The payload is now `schema_version` 21. Schema 20 added
  `boost.partner_fees`. Schema 21 (2026-10-18) adds the deploy's commit, and where each schedule
  stands now: its subscription, trial and plan end, what it has on sale, unpaid orders, and its
  Google sync. All of it is additive; `docs/GROWTH_DATA.md` has the fields.

### Before the deploy

1. The [every-deploy](#every-deploy) checks.
2. **Confirm `META_ACCESS_TOKEN` is a system user's token, not a person's.** A partner who shares
   its ad account and Page with our Meta Business (the pilot's method) is run with this token, so
   a personal token stops working the day its person leaves or logs out.
   - Check it in Meta Business Settings > Users > System users; the token belongs to one of them.
   - **And that the token was generated with `business_management`**, not only
     `ads_management`. The partner-share check reads what partners shared with our Business
     (`client_ad_accounts`, `client_pages`) and assigns it to the system user, which needs that
     permission: without it every partner's Save and check fails and Confirm is refused.
     Regenerate the token with both if in doubt.
   - If it is not a system user's, create an Admin system user there with `ads_management` and
     `business_management`, generate a token that never expires, and replace `META_ACCESS_TOKEN`
     with it (encrypted, app-level). Test the platform's own Boost once after.
3. **Add, as app-level variables** (absent, never blank, until you have the values):
   - `META_BUSINESS_ID`: our Meta Business ID, the number in Business Settings > Business info.
     The Boosts tab shows it to the partner, who adds it as a partner on their ad account and
     Page.
   - `META_SYSTEM_USER_ID`: that system user's ID. The app gives it the tasks it needs on what a
     partner shared.
   - `BOOST_PARTNERS_ENABLED=true`, when you are ready for the pilot. Until it is set, the Enable
     form on `/admin/boost` is hidden.
   - **Not yet: `META_LOGIN_CONFIG_ID`.** Facebook Login for Business needs Meta App Review
     (Advanced Access for `ads_management`, `pages_show_list`, `pages_read_engagement`,
     `pages_manage_ads`, `business_management`). Unset, the login option is hidden and partners
     use the share. When it is set later, the Meta app also needs, in its Facebook Login for
     Business settings: the redirect URI `https://eventschedule.com/settings/boost-partner/callback`,
     the deauthorize callback `https://eventschedule.com/webhooks/meta/deauthorize`, and the data
     deletion request URL `https://eventschedule.com/webhooks/meta/data-deletion`. Choose a
     configuration whose token type is a system-user token, which does not expire.
4. **Stripe: check that the PLATFORM account sends `payment_intent.succeeded` to
   `https://eventschedule.com/stripe/webhook`**, signed with `STRIPE_PLATFORM_WEBHOOK_SECRET`.
   - The monthly fee is charged on the platform account. That event is how a charge that went
     through while our call timed out is recorded, rather than charged again the next day.
   - If the platform account has no endpoint for that address, add one with that event, and put
     its signing secret in `STRIPE_PLATFORM_WEBHOOK_SECRET`.
5. **Add `APP_COMMIT` to the web service AND the worker, as a component-level variable whose
   value is `${_self.COMMIT_HASH}`** (an App Platform bindable variable: the commit each build was
   made from).
   - It is what lets the growth pull say which commit is live and since when. Without it
     `meta.releases` only moves at an "Update version" commit, and every deploy in between is
     invisible.
   - Not a secret: the repository is public. Plain, not encrypted.
   - The worker's value is the one that dates deploys: the scheduler heartbeat records each new
     commit, and it runs on the worker. The web container's fills `meta.app_commit`.
   - After the deploy, open each component's Console tab and run `echo $APP_COMMIT`: it must print
     a hash. If the worker prints nothing, set its value to the web service's instead,
     `${<web component name>.COMMIT_HASH}`, and check again; without it the pull still names the
     live commit but cannot say since when.
   - Check it from a dev machine: `php artisan app:pull-growth` prints "Production runs <hash>".
6. **Production's `META_API_VERSION`.** The default is `v21.0`. Meta retires a version about two
   years after release, and a newer one wants `is_adset_budget_sharing_enabled` and
   `targeting_automation.advantage_audience` on an ad set.
   - Before the pilot's first real boost, launch one test boost through a test ad account shared
     the same way. Its ad set must be created without an error.

### Migrations

Five. None irreversible; all are new tables or nullable columns.

| Migration | What it does |
|---|---|
| `2026_10_15_100000_create_boost_partners_table` | New table: one row per partner account (the Meta connection, the fee card's Stripe ids, the carry) |
| `2026_10_15_100001_add_partner_columns_to_boost_campaigns_table` | About thirty nullable columns and one index on `boost_campaigns`, a small table. Every add is guarded |
| `2026_10_15_100002_create_boost_partner_ledger_tables` | New tables: `boost_ad_versions`, `boost_spend_days`, `boost_statements` (one per partner, month and currency), `boost_statement_lines` |
| `2026_10_15_200000_add_host_to_appointment_types_table` | Two nullable columns on `appointment_types` |
| `2026_10_15_200001_add_appointment_host_user_id_to_events_table` | One nullable column and an index on `events (appointment_host_user_id, starts_at)`. The index build reads all of `events` once. It waits at most 10 seconds for its lock; if the deploy fails there, re-run `php artisan migrate --force` from the console. Guarded, so a second run adds only what is missing |

### Scheduled entries

- **New: `boost-charge-statements`, daily, both rails, hosted only.** It bills last month once
  that month has closed in the partner's ad account's timezone (from the 3rd), and retries a
  declined card for a week. It does nothing until a partner has spend, so the first real charge
  is on 2026-11-03 at the earliest.
- **Changed: `boost-sync`.** It now also runs when a partner exists and the platform has no Meta
  token of its own, and it follows partner boosts (review, running, spend per day, completion).

### After the deploy

1. **Check the platform pages:**
   - `/admin/queue`: the Scheduler card lists `boost-charge-statements`.
   - `/admin/boost`: the Boost partners card shows. With the variable set, it has the Enable
     form.
2. **Set up the pilot partner,** in this order:
   1. On `/admin/boost`, enable the partner's account by its email address.
   2. The partner opens Settings > Boosts, follows the steps to share its ad account and Page
      with our Business, enters the two IDs, and presses Save and check. Every check should pass.
   3. Back on `/admin/boost`, check that the owning Business named beside the account is the
      partner's own, then press Confirm. The partner is emailed. Confirm is refused while a check
      fails: a partner could otherwise enter another client's IDs, which our token can reach.
   4. The partner adds the fee card in the same tab, and writes how its businesses pay it.
   5. A Business on one of the partner's schedules opens an event and presses Boost. The
      partner's Requests page gets the request and the partner gets a mail.
3. **Appointment mail on hosted needs the schedule's own email settings.** Check each pilot
   Business's schedule. Without them, the API leaves out the types with a price or an approval
   step, because the guest could never hear back.
4. **Tell support:**
   - A partner's ads run in its own ad account. Removing our access there does NOT stop an ad
     that is already running: the partner pauses it in Ads Manager too.
   - A Business can no longer start an on-site promotion for an event a partner covers.

**Watch for** three new rows on `/admin`:
- `boost_partners_waiting`: a partner share that needs your Confirm.
- `boost_partner_launches_stuck`: approved and paid for 30 minutes, with nothing at Meta.
- `boost_statements_failed`: a fee that was declined, needs the partner to confirm with the bank,
  or has no card.

**Undo:** a console rollback restores the code; the migrations are additive and can stay.
- While a partner boost is running, stop it first (its page, or `/boost/campaigns`). The old code
  does not follow partner boosts, so one left running keeps spending in the partner's ad account
  unwatched.
- A statement made before the rollback is not charged until the code is back.

## v1.0.134

**Deployed.** Everything on `main` after v1.0.133. The version was bumped on 2026-09-28; commits
since then ship under the same number. The growth pull's `meta.releases` has production on v1.0.135
from 2026-10-08, so everything up to that version bump was live by then. A growth pull on
2026-10-17 reported schema 18, which only the commits from `b9777e3d9` (2026-10-09) to the one
before `e87e13e4f` (2026-10-15) carry, so every commit up to `b9777e3d9` is live too. The one part
of this section committed after it is the examples page (from `94c7e56d4`), live only if production
is past that commit. Which commit exactly is unknown until `APP_COMMIT` is set (see Unreleased); the
first pull after that says. It went live in steps. From the 2026-09-30 deploy
production ran `dcf7bd8b6`, so this was **live first**: the conversion, churn
and owner-email batch (its emails have been sending since 2026-09-28), the photo gallery, the
homepage headline test, guest support chat, list animations on schedule pages, per-schedule custom
field values on shared events, and 14 of this version's 32 migrations. Their "before the deploy"
steps below are now overdue rather than ahead.

Then, by the 2026-10-17 pull: realtime, the growth data pull, the get-started and email-design rework of
2026-10-02, the cache pruning of 2026-10-03, and round three of the homepage headline test of
2026-10-04 with the Reset stats button it needs, the homepage's search title and description
going back to their own strings on 2026-10-08 (they read from the headline test from 2026-10-04,
and search clicks fell; step 10), and the homepage redesign of 2026-10-08 (step 10 has what to do
after it is live). Four parts need steps of their own, below the
checklist:
- [Conversion, churn and owner emails](#conversion-churn-and-owner-emails) (live; the Stripe
  setting in step 3 is the one step left)
- [Realtime](#realtime-adminrealtime)
- [Growth data pull](#growth-data-pull-apiinternalgrowth)
- [Cache pruning](#cache-pruning-appprune-cache)
- [Event import](#event-import-2026-10-05) (a link, a list to choose from, Undo, and Google
  Calendar as a read-only source; nothing to do before the deploy, three checks after)
- [The examples page](#the-examples-page-2026-10-09) (nothing before the deploy; a look and a
  re-scrape after, and a command to run whenever the guest page's look changes; may not be live
  yet, see above)

### Checklist

**Before the deploy:**
1. The [every-deploy](#every-deploy) checks.
2. **Take a last download from `/admin/growth`** (Download JSON). The button disappears with this
   release, and this download is the baseline for the Pro-only selling change, the conversion batch
   and the growth payload's new schema.
3. **In the Stripe dashboard, turn on cancellation reason** in the customer portal settings, or
   portal cancels arrive with no reason. The code that reads it is already live, so do this now.
4. **`SELECT COUNT(*) FROM audit_logs`.** If it is large, run
   `2026_10_01_000001_add_action_created_at_index_to_audit_logs` by hand from the console first
   (see [Realtime](#realtime-adminrealtime)).
5. **Shrink the `cache` table** before its new index is built (see
   [Cache pruning](#cache-pruning-appprune-cache)).
6. **Decide whether this release sends the privacy-policy change notice** (see
   [Realtime](#realtime-adminrealtime)). If `ANALYTICS_ID` is being removed, do that with this
   deploy and before the notice, following
   [Turning Google Analytics off](#turning-google-analytics-off): the notice should describe the
   policy as it will stand.

**Deploy**, then:

7. **Run the realtime checks** (see [Realtime](#realtime-adminrealtime)), the same hour.
8. **Turn on the growth data pull:**
   1. Generate a token: `openssl rand -hex 32`.
   2. In the DigitalOcean console, add it as `GROWTH_DATA_TOKEN`, **encrypted, app-level**. Deploy
      again so the container picks it up.
   3. Put the same value in your local `.env` as `GROWTH_DATA_TOKEN`.
   4. Run `php artisan app:pull-growth`. It names the failure if anything is off; see
      [Growth data pull](#growth-data-pull-apiinternalgrowth).
9. **The nudges and digests have been live since 2026-09-28,** so check the Activation nudges card
   and the owner digests row on `/admin/growth` now rather than after this deploy.
10. **Reset the homepage headline test** once round three is the only copy being served. This
    deploy retires `plan` and `plan_fees` and makes `plan_sell` the default against two new
    challengers, and its consent change alters what the test counts (`docs/GROWTH_DATA.md`,
    `hero_test`). Cached homepage HTML keeps serving round two for about 20 minutes, or up to 2
    hours if Cloudflare floors `s-maxage` to its minimum (`docs/CACHING.md`). So purge Cloudflare's
    cache for `/` or wait, check that view-source on the signed-out homepage shows `promote_sell`,
    then press **Reset stats** on `/admin/growth`. Resetting earlier counts round-two traffic
    against round three, and not resetting starts `plan_sell` on its round-two counts while the
    two new arms start from nothing.

    **The search result no longer follows the headline (2026-10-08).** For four days the
    homepage's `<title>` was the headline with the brand after it ("Plan, promote, and sell from
    your event calendar | Event Schedule") and its meta description was the subtitle; search
    clicks fell, so both are strings of their own again (`home_title` and `home_description` in
    `lang/*/marketing.php`). The title is word for word what was live before 2026-10-04. The
    description opens as it did and has a new ending: it names bookings, says tickets are sold on
    Pro inside the sentence, and closes on "Free to start." where it used to close on "Paid
    ticketing is on the Pro plan." After the deploy that carries this, and once the cache for `/`
    has turned over, view-source on the signed-out homepage should open on
    `<title>Event Schedule - Free Event Calendar, Ticketing &amp; Booking</title>`, with
    "Publish your events on one calendar page, take bookings and unlimited free registrations,
    and sell tickets on Pro with zero platform fees. Free to start." as the description,
    whichever headline the test is showing. Nothing to run. Then press "Request indexing" for `https://eventschedule.com/`
    in Search Console: Google only shows the old title again after it has crawled the page, and
    this is the one page where waiting for that costs clicks. Compare the homepage's clicks and
    click-through rate in Search Console for the week after with the weeks before 2026-10-04,
    per query, since a brand search and a search for "event calendar" may have moved differently.
    Leave both strings alone for a few weeks after that, so the numbers say something.

    **Reset once more after the release that puts the variant on the sign-up link.** Between
    the consent release and that one, only visitors who allowed marketing cookies could be
    credited with a sign-up, while every visitor was counted. Once view-source on the signed-out
    homepage shows `searchParams.set(param, key)`, press **Reset stats** again so visitors and
    sign-ups are counted on the same basis. Then check it: in a private window, leave the cookie
    banner unanswered, click a sign-up button on the homepage (the address bar shows
    `/sign_up?hero=...`) and create an account. The card's sign-up count rises within 10 minutes.

    **And once more after the homepage redesign of 2026-10-08.** The three headlines are the same,
    but everything around them changed (the name box and its button are beside the headline now),
    so counts from before and after are not one experiment. When view-source on the signed-out
    homepage shows `<div id="hp">`, press **Reset stats**. The same release re-cut the homepage's
    link preview (`public/images/social/home.jpg`), and the image address carries no version, so
    re-scrape `https://eventschedule.com/` in the Facebook Sharing Debugger and the LinkedIn Post
    Inspector. Then run PageSpeed on `/`: if the largest paint in a tall window turns out to be
    the showreel's poster and it is slow, give the two posters `fetchpriority="high"`.
11. **The next day:** check that the `cache` table stopped growing (see
    [Cache pruning](#cache-pruning-appprune-cache)).

### Migrations

Thirty-five, none irreversible. Fourteen already ran with the 2026-09-27 to 2026-09-30 deploys;
twenty-one are left: the eleven below, three under GDPR, two under Event import and three under
Feeds (each in its own section), and the two `2026_10_05_*`, which add one guarded nullable column each to `users`
(`setup_guide`, `suggestions_off_at`). Five of the eleven below read a large table: the two listed
first, the `user_active_days` one, which reads 90 days of `audit_logs`, and the two index builds
on `role_user` and `sales`:

| Migration | What it does |
|---|---|
| `2026_10_01_000001_add_action_created_at_index_to_audit_logs` | Index build that reads all of `audit_logs` (checklist step 4) |
| `2026_10_03_000000_add_expiration_and_failed_at_indexes` | Online index builds on `cache.expiration`, `cache_locks.expiration` and `failed_jobs.failed_at`. The `cache` one reads the whole table (checklist step 5). Each waits at most 10 seconds for its metadata lock and then fails the migration rather than stalling every cache query behind it; re-run `php artisan migrate --force` from the console, and it adds only what is missing |
| `2026_10_02_000000_add_onboarding_columns_to_users` | Three nullable columns at the end of `users` (`pending_schedule_type`, `pending_schedule_name`, `onboarding_nudge_sent_at`), no `->after()`, so INSTANT |
| `2026_10_01_000000_create_realtime_hits_table` | New table |
| `2026_10_06_000001_add_guest_submit_counters_to_marketing_daily_stats` | Three `unsigned int default 0` columns on `marketing_daily_stats`, a table with one row a day |
| `2026_10_06_000003_add_booking_request_counters_to_marketing_daily_stats` | Two `unsigned int default 0` columns on `marketing_daily_stats` |
| `2026_10_07_000002_add_guest_portal_counters_to_marketing_daily_stats` | Seven `unsigned int default 0` columns on `marketing_daily_stats` |
| `2026_10_06_000004_add_owner_view_to_realtime_hits_table` | Two `boolean default 0` columns and a `(role_id, last_seen_at)` index on `realtime_hits`, a table that holds about an hour of rows |
| `2026_10_06_000002_create_user_active_days_table` | Two new tables, then one read of the last 90 days of `audit_logs` (five actions, served by the `(action, created_at)` index) and `insertOrIgnore` in chunks of 1000. No `INSERT ... SELECT`, so nothing is locked on `audit_logs` while the old containers write to it. Both creates are guarded with `Schema::hasTable`, which is the only reason a retry works if the run dies while seeding: do not remove the guards. See "Admin dashboard and active users" |
| `2026_10_07_000000_add_role_created_index_to_role_user_table` | Online index build on `role_user (role_id, created_at)`, for the Realtime tab's "new followers" read. It reads the whole table once (every member and follower of every schedule); guarded, so a second run is a no-op |
| `2026_10_07_000001_add_status_paid_at_index_to_sales_table` | Online index build on `sales (status, paid_at)`: the Realtime tab's "what was paid in the last half hour" read, asked every 15 seconds per open tab, had no index that begins with time. It reads the whole of `sales` once and waits at most 10 seconds for its lock, so on a busy table the deploy fails and retries rather than queue checkouts. Measured on a copy with 500,000 sales: a 5,000-event account's read went from 166 ms to 43 ms. Guarded, so a second run is a no-op |

Already run: `2026_09_25_000001_add_signup_code_invalid_to_marketing_daily_stats`,
`2026_09_25_000002_canonicalize_timezone_aliases`, `2026_09_27_000000_add_list_animation_to_roles_table`,
the eight `2026_09_28_*` (paywall, gallery, the two ticket-trial columns, cancellations, owner
digests, experiment stats, hero variant), `2026_09_29_000000_add_custom_field_values_role_id_to_events_table`, and the
two `2026_09_30_*` support chat migrations.

### Env vars

- **`MAP_GEOCODER_URL`** and **`MAP_TILE_URL`** are new and optional. Unset, the venue map does
  not exist (no row in the schedule form, no band). See "Venue map" below before setting them.
- **`GROWTH_DATA_TOKEN`** is new and optional. Unset, `/api/internal/growth` answers 404 (checklist
  step 8).
- **`GROWTH_DATA_URL`** belongs in a developer's `.env`, never on the app spec.

### Scheduled entries

All run on both rails:
- `app-send-activation-nudges`, hourly (live since 2026-09-28);
- `app-send-owner-digests`, hourly (live since 2026-09-28);
- `realtime-prune`, every five minutes;
- `app-prune-cache`, hourly;
- `app-place-venues`, every minute (four address lookups a run at most; does nothing while
  `MAP_GEOCODER_URL` is unset);
- `app-import-feeds`, every minute, last in the list (about 20 seconds of reading a run at most;
  does nothing while no schedule has a feed that is due). See "Feeds" below.

### GDPR (2026-10-04)

Consent categories, erasure, export, retention, and a rewritten privacy policy and terms. Steps:

**Before the deploy:**
1. **Turn on two-factor authentication for every admin account** (Settings > Two-factor
   authentication). `ADMIN_REQUIRE_2FA` defaults to on when `IS_HOSTED` is set, so after this
   deploy `/admin`, `/update` and the support-chat presence switch refuse an admin without it.
   Locked out anyway? Set `ADMIN_REQUIRE_2FA=false` on the app spec, deploy, turn 2FA on, remove it.
2. **If the app spec sets `SENTRY_JS_DSN`, remove it,** so pages use the bundled Sentry SDK
   instead of Sentry's CDN loader. Check the project setting "Prevent Storing of IP Addresses"
   in both Sentry projects (server and browser).
3. **Expect different numbers.** Google Analytics loads only after analytics consent and
   `utm_*` attribution needs marketing consent, so GA sessions and attributed sign-ups drop (GA
   sessions stop altogether if `ANALYTICS_ID` is removed in this deploy, see
   [Turning Google Analytics off](#turning-google-analytics-off)). Meta is told about a sale only
   when the buyer allowed marketing cookies (`sales.ad_consent`).

**Migrations**, all quick:

| Migration | What it does |
|---|---|
| `2026_10_04_000000_add_ad_consent_to_sales_table` | One nullable column on `sales`; waits at most 10 seconds for its lock |
| `2026_10_04_000001_make_sales_user_id_null_on_delete` | Swaps every foreign key from `sales.user_id` to `users` for one with `ON DELETE SET NULL`, in place. Takes a brief metadata lock on `sales` and `users`, waits at most 10 seconds for it, and fails rather than queueing checkouts; re-run `php artisan migrate --force` if it does |
| `2026_10_04_000002_drop_ip_and_user_agent_from_newsletter_clicks` | Empties `newsletter_clicks.ip_address` and `user_agent` in batches. The columns stay until a later release, because the old containers still write them during the rollover |

**Scheduled entry:** `app-prune-personal-data`, daily on both rails.

**After the deploy:**
4. **Send the change notice.** Privacy policy clause 20 promises an email for material changes,
   and the terms (clause 15) take effect 7 days after notice. Send an admin newsletter to all
   users linking `/privacy` and `/terms-of-service`.
5. **Open the cookie banner** on the marketing site, the app and a schedule page, choose, then
   withdraw on another of them: the choice is one cookie on `.eventschedule.com`, so it should
   hold everywhere.

#### Turning Google Analytics off

Google Analytics is one env var, `ANALYTICS_ID`. Everything that tells a visitor it is in use asks
the same predicate as the tag (`google_analytics_enabled()`), so removing the variable also takes
Google Analytics out of the privacy policy (the provider row, the legal basis, clause 12 and the
`_ga` cookie row), the cookie banner's Analytics line, and the answers on `/about` and
`/features/analytics`. Nothing else in the app depends on it. What the code cannot do for you:

1. **Order.** Deploy the release that carries `google_analytics_enabled()` first, or in the same
   deploy, then **remove** `ANALYTICS_ID` from the app spec (remove it, never save it blank). The
   other way round, the copy keeps naming Google Analytics until the code lands. If it rides the
   GDPR deploy, do it before step 4 above, so the one change notice describes the policy as it
   will stand.
2. **The policy's date.** Clause 20 says the date at the top shows when the page last changed,
   and it changes on the day the variable is removed, not the day the code was committed. Set
   `$lastUpdated` in `resources/views/marketing/privacy.blade.php` to that day in the same deploy.
3. **Header and footer code.** Check `/admin/settings` holds no Google Tag Manager or Google
   Analytics snippet. That box runs ungated and no config check can see it, so the pages would
   say there is no Google Analytics while it ran.
4. **`/admin/legal`.** A privacy or cookie document written there replaces the built-in page, and
   it is text the code never edits: change it by hand.
5. **Search Console.** If the property is verified through the Google Analytics tag, add another
   verification method first, or removing the tag unverifies it.
6. **Blog posts** live in the database and may mention Google Analytics. Search them.
7. **Edge cache.** Cached marketing pages keep the old wording, and the old tag, until they expire
   (`docs/CACHING.md`). Purge Cloudflare or wait.

What stays: the banner keeps showing, because Realtime and the marketing category still need it.
`_ga` cookies already in consenting browsers are left to expire (up to two years) and are deleted
earlier if the visitor withdraws; nothing reads them. Data already in the Google Analytics property
stays with Google until its retention setting runs out or the property is deleted.

To turn it back on, set `ANALYTICS_ID` again and move `$lastUpdated`: every one of those
statements comes back by itself. The one exception is the accessibility statement, whose list of
third parties no longer mentions analytics either way.

### Event import (2026-10-05)

**What ships:**
- The import page (Actions > Import Events) takes a pasted link as well as text or an image: a
  calendar feed and a page's own event data are read directly, any other page is read by the model
  and counts as one AI parse. Results are a list with one "Add N events" button, an import ends
  on the schedule with an "Events added" panel, and "Undo this import" removes what it added.
- Google Calendar is a source on that page for a schedule's owner. It asks Google for
  `calendar.readonly` only. No new OAuth scope: it is a subset of what the app already requests.
- `/{subdomain}/import` redirects to `/{subdomain}/import/ai`; the source list it showed is gone.
- The growth payload is `schema_version` 12 (`events_by_source.imported*`, `daily.events_imported`).
  `events_by_source.google` and `features.gcal` are counted from other tables than before: do not
  compare either with an earlier pull.

**Behaviour that changes for people already using the app:**
- **A schedule's Google sync is its owner's alone.** Other team members no longer see "Sync
  Events" or the calendar and direction controls, and `POST /google-calendar/sync/{subdomain}`
  answers 403 for them. Followers could drive it before, which was the bug.
- **The Google webhook pulls with the owner's token.** A schedule whose pulls only ever worked
  through another member's Google connection stops pulling until the owner connects.
- **A failed Google connect shows our own message.** Google's error text is logged, not shown. A
  grant with the calendar permission unticked is refused and the existing connection kept.
- **A connection made from the import page is read-only.** "To Google" and "both ways" are off
  for it in Edit Schedule > Integrations until the owner presses "Allow at Google". Existing
  connections are unaffected: `users.google_token_scopes` is NULL for them, which means the full
  grant.
- **With no AI key, the editor's import page renders** (links only) instead of the setup panel.
  Hosted has a key, so this is a selfhost change.
- `event.import` allows 120 requests a minute per user, up from 60.
- **The scheduled Google sync uses each owner's own token.** It did not before: see "A fix to
  the scheduled Google sync" below, which has a check to run.

**Migrations**, both quick, each waits at most 10 seconds for its lock and can be re-run:

| Migration | What it does |
|---|---|
| `2026_10_04_000003_add_import_source_to_events_table` | Two nullable columns at the end of `events` (`import_source`, `import_batch`) and an index on `import_batch`. No backfill |
| `2026_10_04_000004_add_google_token_scopes_to_users_table` | One nullable column at the end of `users` |

The scheduler worker starts on the new code while the web container is still migrating. Nothing
it creates depends on the new columns during that minute: an event made by hand does not mention
them, and the calendar syncs stamp `import_source` only once `Event::importColumnsReady()` says
the column is there.

**No new env vars and no new scheduled entries.**

**After the deploy:**
1. **As a schedule's owner, open Actions > Import Events.** Paste a public calendar link (a
   Google Calendar "public address in iCal format" works) and confirm a list comes back. Add two
   events, land on the panel, and press Undo.
2. **On the same page choose Google Calendar > Connect.** Google's screen must say it will
   *see* your calendars, not edit them. This is the one path that was never run against Google
   before shipping: no development machine has the credentials. Pick a calendar and confirm its
   events list.
3. **Check a schedule that already syncs to Google still does:** edit one of its events and see
   the change arrive. Then search the log for `Failed to sync individual Google Calendar event`
   for the minutes around the deploy.

**A fix to the scheduled Google sync, and what to look for.** `google:sync` and
`google:refresh-webhooks` walk every syncing owner with one `GoogleCalendarService`. The token it
gave Google's client had no `created` time, which the library reads as expired, so the library
renewed it by itself through a cache keyed by client id and scopes, not by person. In a run with
two or more syncing owners, every owner after the first whose own stored token was still good
was read with the first owner's token. (One whose token had already run out was renewed by our
own code and read as themselves, which is why this did not show on every run.) It is older than
the import work and was found while reviewing it. Two outcomes:

- The schedule has a calendar chosen that the first owner cannot see: Google answers 404 and the
  pull does nothing. Look for `Failed to list Google Calendar events` with code 404 in the
  scheduler worker's log. These start working with this release.
- The schedule has no calendar chosen, so it pulls `primary`, which under the first owner's
  token is the first owner's own calendar. Those events may be on the wrong schedule. Run this
  on the server, and for each row compare the schedule's synced events with its owner's
  calendar:

  ```sql
  SELECT r.id, r.subdomain
  FROM roles r
  LEFT JOIN role_user ru ON ru.role_id = r.id AND ru.user_id = r.user_id
  WHERE r.sync_direction IN ('from', 'both') AND r.is_deleted = 0
    AND (ru.google_calendar_id IS NULL OR ru.google_calendar_id = '');
  ```

  No rows, or only one syncing owner on the install, means nothing to clean up.

The webhook and the import page serve one owner per request, and the save-triggered push builds a
service of its own for each person it sends to: none of them was affected. `tests/Feature/GoogleTokenUseTest.php` holds the fix.

**Watch:** `storage/app/temp` on the web container. A link read can fetch up to 25 preview
pictures; each read now removes `event_*` files older than a day, which is the first thing that
ever has.

**Undo:** revert and redeploy. Both migrations' `down()` drop only what they added, and old code
runs fine on the new schema.

### Guest event submissions (2026-10-06)

**What ships:**
- The public "Submit your event" page (`/{subdomain}/guest-submit`, the default request form) is
  rebuilt: one page, a bar that says what is still needed, the emailed code as its own step after
  Submit (in the sign-up screen's six boxes), and a "sent" screen that says which step the request
  is on. The schedule's request terms now show on it.
- `POST /{subdomain}/guest-add` checks the start time, price, description and every length the
  save would hit before it creates the submitter's account. A refused event used to leave the
  account behind, twice as a 500.
- Three daily counters on `marketing_daily_stats` (`guest_submit_views`,
  `guest_submit_code_requests`, `guest_submit_submissions`). Nothing reads them until the growth
  export's next schema; they start at this deploy.

**Behaviour that changes for people already using the app:**
- **Owners and admins are emailed (and pushed) when a request arrives**, from all three request
  forms. Before, only the booking form did that; the submit page and the import page waited for
  the noon run of `app:notify-request-changes`. At most one email per schedule per 15 minutes
  (`PendingRequestNotice::REQUEST_NOTICE_MINUTES`): a request inside the window is announced by the
  noon run instead. The mail is sent after the response, in each person's own language.
- **The button in that email now opens.** `NewRequestsNotification` built its link with a bare
  `route()`, so a copy sent while a guest submitted pointed at the schedule's own host
  (`https://{sub}.eventschedule.com/{sub}/requests`), which answers "not found". The booking form
  has sent that link since April. Both links are `app_url()` now.
- **A new account made on a request form must tick the terms box on hosted**, as sign-up
  requires, and `users.terms_accepted_at` is recorded. A tab that loaded the old page before the
  deploy and then registers is refused once, with the terms named, until it reloads; the emailed
  code is not used up.
- **One acceptance rule.** The submit page used a copy of half of
  `Role::autoAcceptsEventFrom()`. Two cases move, both to what the admin form already did: a
  schedule nobody owns takes the event at once (it said "we will review" with nobody to review),
  and so does a member submitting to their own schedule.
- **The import page** (`/{subdomain}/guest-add`): a guest whose event is waiting sees a
  confirmation where they were sent to an address that answered 404.

**No new env vars and no new scheduled entries.** The migration is one `ALTER` and old code runs
on the new schema. New code on the old schema swallows the unknown column (`CounterUtils`) and
reports it, so the minute the worker is ahead of the web container costs counts, not requests.

**After the deploy:**
1. **Send a request to a schedule you own that reviews requests**, signed out, from
   `/{subdomain}/guest-submit`. The email should arrive within a minute, in your language, and its
   button should open the schedule's Requests tab on `app.`. This is the path no test can see:
   under `APP_TESTING` there is one host.
2. **Send a second one straight away.** No second email; it is in tomorrow's noon summary.
3. **On `/admin/queue`**, confirm nothing new is failing: the push is a queued job.

**Undo:** revert and redeploy. The migration's `down()` drops only its three columns.

### Booking requests (2026-10-06)

**What ships:**
- The public booking request page (`/{subdomain}/booking-request`: every talent schedule, and a
  venue or curator that chose the booking form) is rebuilt in the shape of the submit page. It
  says under its title what pressing Send leads to, shows the request terms there, takes an end
  time, says whose clock a time is read on, keeps a bar on screen that names what is still needed,
  keeps what was typed through a reload, and ends on a "sent" screen instead of a redirect.
- The two request pages share one stylesheet and one script kit
  (`partials/request-form-styles`, `partials/request-form-kit`).
- Two daily counters on `marketing_daily_stats` (`booking_request_views`,
  `booking_request_submissions`). Nothing reads them until the growth export's next schema.

**Behaviour that changes for people already using the app:**
- **A typed venue is never handed to another user.** A visitor with no account could type any
  user's address as the contact email, and the venue they typed became that user's, verified, and
  their default schedule if they had none. That branch is gone. See "A check to run" below.
- **A request is not public before it is answered.** The typed venue was attached to the event as
  accepted, so an unanswered request was listed on the venue's public page at once, and stayed
  after a decline. It is attached as waiting; Accept and Accept all list it; Decline does not.
- **A new account from this form needs the emailed code on hosted**, as sign-up does, and is
  verified when made. It used to be made on the spot and mailed a link, and the visitor was sent
  to the verify-your-email page. On a schedule's custom domain the form offers no account: the
  code's bot check is registered for our own hosts.
- **One acceptance rule** (`Role::autoAcceptsEventFrom()`): a request from someone on the
  schedule's own team is accepted at once, and so is one to a schedule nobody owns, which used to
  wait for an approval nobody could give.
- **An event that will appear at once needs a name, a date and a start time**, whatever the owner
  left optional. That is a venue or curator with Require Approval off, and a page nobody owns.
- **Request terms move from above the button to under the title.**
- **The owner's request card shows the place** (venue and city, or Online) and the end time.
- A tab that loaded the old page before the deploy still works: the answer keeps `message` and
  `redirect_url`. Ticking "Create an account" in such a tab is refused at the code, once.

**A check to run after the deploy (read-only).** Venues this form handed to a user who did not
ask for one. It cannot tell a planted venue from one the user really made by booking while signed
out, so read the names:

```sql
SELECT r.id, r.subdomain, r.name, r.created_at, u.email
FROM roles r
JOIN users u ON u.id = r.user_id
JOIN event_role er ON er.role_id = r.id
JOIN events e ON e.id = er.event_id
WHERE r.type = 'venue' AND e.is_guest_submission = 1 AND e.contact_email = u.email
ORDER BY r.created_at DESC
LIMIT 200;
```

**No new env vars and no new scheduled entries.** The migration is one `ALTER` on a one-row-a-day
table, and old code runs on the new schema.

**After the deploy:**
1. **Send a request to a talent schedule you own**, signed out, with a venue name. It should end
   on "Request sent", your owner email should arrive, and the venue's own page should not list the
   event until you accept it.
2. **Tick "Create an account" on that form.** The button reads Continue, a code arrives, and
   entering it sends the request and leaves you signed in and verified.
3. **Open the Requests tab**: the card shows the place.

**Undo:** revert and redeploy. The migration's `down()` drops only its two columns.

### Venue map and the sponsors switch (2026-10-07)

**What ships:**
- A switch that hides a schedule's sponsors section without deleting anything (`roles.show_sponsors`,
  default on). Nothing changes for anyone until an owner switches it off.
- A map of a schedule's venues on its public page, each with its logo on its pin, off until an
  owner switches it on AND off on this install until the two env vars below are set.
- Five migrations: `2026_10_07_000003_add_show_sponsors_to_roles_table` (one `boolean default 1`
  column), three new tables: `2026_10_07_000004_create_place_lookups_table`,
  `2026_10_07_000005_create_venue_map_settings_table` and
  `2026_10_07_000006_create_venue_map_marks_table` (an owner's own decisions about a venue on
  their map: off it, or a pin placed by hand), and
  `2026_10_07_000007_add_needed_at_to_place_lookups_table` (one nullable date and its index on
  that new table, so an address no map reads any more is deleted after 90 days).

**`roles` is full.** `show_sponsors` took the last byte of MySQL's 65,535-byte row: one more
column of any size fails with error 1118 ("Row size too large"). That is why the map's settings
are a table of their own. The `show_sponsors` migration ran on the dev database and on fresh test
schemas; production has the same columns, so it fits there too, but if the deploy's `migrate`
stops on it with 1118, that is this limit and nothing else. Before the NEXT column on `roles`,
move a long `varchar` to `TEXT` (the four `varchar(500)` columns `slug_pattern`,
`ai_style_instructions`, `ai_content_instructions` and `agenda_ai_prompt` hold 2,002 bytes each).

**To switch the map on for eventschedule.com**, add as **app-level** variables (the web
service and the worker both read them, and the worker is what asks the address search):

```
MAP_GEOCODER_URL=https://nominatim.openstreetmap.org/search
MAP_TILE_URL=https://tile.openstreetmap.org/%7Bz%7D/%7Bx%7D/%7By%7D.png
```

The tile address is written with its braces percent-encoded because the console refuses a brace
in a value (it reads `{...}` as its own template syntax: "Unexpected '}'"). `map_tiles()` turns them
back into `{z}`, `{x}`, `{y}`.

Both services are OpenStreetMap's own and free, and both have a usage policy:
- the address search allows one request a second at the very most, four a minute for a script on
  a timer, and blocks a client that repeats a query. The code keeps to all three: one runner at a
  time across both rails and the queue, a second since the last request whoever made it, one
  timer run a minute however many rails tick, answers kept by address, a miss asked again after
  30 days. At a few hundred venues this is well inside it. If the map is taken up widely, move to
  a hosted Nominatim or run one: only the URL changes, and a key in its query string is sent with
  every request. A hosted one answers "no result" with a 404 and an error object; that is read as
  a miss for the address, never as an outage.
- the tile servers are best-effort and forbid bulk fetching. Tiles are fetched by visitors'
  browsers only, on their own request, never by the server.

Leave them unset and nothing about this ships to anyone: the feature stays dark.

**After the deploy (with the vars set):**
- `/admin/queue`'s Scheduler card lists `app-place-venues` with a recent run.
- On a curator schedule, Page content > Venue map is there. Switch it on and save: the schedule's
  admin page shows "Your venue map is being prepared" with a count that moves, then "Your venue map
  is on your page". In a private window the schedule page shows the band, and the Network tab
  shows NO request to `tile.openstreetmap.org` until Show map is pressed.
- `select status, count(*) from place_lookups group by status`: mostly `found`, some
  `approximate` (villages without street names), some `missing`. All `pending` an hour after a map
  was switched on means the worker cannot reach the address search; `/admin`'s Needs attention
  list says so after an hour of failures. All `missing` means the address in `MAP_GEOCODER_URL`
  answers, in JSON, that it knows nothing: check its path and its key.
- In the same row, a venue's **Move pin** opens a small map with streets, and **Save position**
  answers "Saved": the pin on the public map moves on the next load.
- The privacy policy at `/privacy` names the services by itself once the vars are set: a row in
  the provider table, the tile service in the clause on what marketing consent loads, and the
  hidden-map preference in the list of what the browser keeps. Nothing to edit. Open the page
  and read the three places once after the deploy.

### Feeds, and the API additions (2026-10-08)

**What ships:**
- **Feeds** (Enterprise on eventschedule.com; every selfhost install has them): an address a
  schedule keeps reading about once an hour, a calendar, an RSS/Atom/JSON feed or a page with event
  data. Nothing changes for anyone until an owner adds one, from Edit schedule, Integrations,
  "Feeds from other sites", or from "Keep this link in sync" on the import page. A schedule shows
  its Feeds tab once it has a feed. `/admin/feeds` lists every feed on the install.
- **Five additions to the events API** (Pro, with the rest of the API): `external_id` with
  lookup and upsert, `ends_at`, `flyer_image_url`, and `POST /api/events/{id}/cancel` and
  `/restore`. All additive: a client that sends none of them sees the two new fields in the event
  object and nothing else. Cancel and restore are for the event's own people (its creator, or an
  owner or admin of the schedule that owns it), not for a schedule that only lists it.
- A notification preference, **Feeds**, on by default for owners, admins and the shared address:
  drafts waiting, a decision needed, a feed that stopped being read. At most one of each a day per
  schedule. They are sent after a run has let go of its lock, and one that could not be sent is
  tried again at the feed's next read.

**Three migrations:**

| Migration | What it does |
|---|---|
| `2026_10_08_000000_add_external_id_to_events_table` | One nullable `varchar(255)` column (`utf8mb4_bin`, so `A1` and `a1` are two ids) and a unique index on `(creator_role_id, external_id)`. The index build reads all of `events` once. Guarded, with a short lock wait, like `2026_10_04_000003` |
| `2026_10_08_000001_create_event_feeds_table` | New table |
| `2026_10_08_000002_create_event_feed_items_table` | New table: one row per entry a feed has seen, which is also the work queue |

**The scheduled entry.** `app-import-feeds` runs every minute on both rails and takes the feeds
that are due, oldest first, until about 20 seconds have passed. One cache lock (`feeds.import`)
covers both rails, so the two cannot read the same feed at once. On the HTTP rail a read can wait
behind that rail's own 15-minute lock. A feed's address is stored encrypted (`APP_KEY`), is never
written to a log or an audit row, and its path is dropped from Sentry breadcrumbs and traced
spans for a host that is not ours. A feed is claimed for ten minutes before it is read, so a
read that kills the process is not first in line on every run after it.

**What it fetches.** Every read goes through `SafeFetch::safeHttpGetWithUrl()`: public addresses
only, every redirect checked again. Feeds add outbound requests the app did not make before, at
most one list an hour per feed plus, for a feed of posts, each new post's own page, plus each
event's picture once. What does not answer is given up on: a post's page after five tries an
hour apart, a picture after three. A read that left work unfinished comes back within the minute
only after a run that got somewhere, and at most 30 times running, so a source cannot be asked
for its whole list every minute for ever. No AI call is made for a feed, on any plan.

**After deploying, check:**
- `/admin/queue`: the Scheduler card lists `app-import-feeds` and it is not overdue.
- `/admin/feeds` opens (it redirects to the dashboard with a notice if the migrations did not run).
- Add a feed to a test schedule from a public .ics address: the check shows its events, the feed
  reads within a minute, and a second read an hour later changes nothing.

**Watch for:** the `feeds_failing` row on `/admin`. It shows only when at least five of the sites
feeds read, and half of all the sites being read, are failing at once (counted by site: six
feeds on one site that is down are one source's trouble), which points at this server (the
network, or an address of ours that a host blocks) rather than at each source. While it shows,
no owner is mailed and no feed is paused.

**Not in this release:** a reader for one provider's own feed format is in the code and is named
neither in the guide nor on the Add page. It was written from the provider's documentation, whose
one example is a news post, so the format and zone of an event's start are a guess until it has
read a real feed.

### Newsletter emails (2026-10-08)

No migration, no env var, no scheduled entry.

**What ships:**
- **The five newsletter designs, redrawn**, a preview text field, and a Desktop / Mobile switch on
  the builder's preview. The designs keep their names and what is stored for them.
- **What an Events block lists**: only events the schedule accepted, a recurring event under its
  next date that has not begun, nothing that has ended, and no price on an event people sign up
  for or whose tickets can no longer be bought.

**Mail already waiting when this deploys goes out in the new design.** Nothing of the old markup
is stored: a newsletter that is scheduled, and the remainder of an A/B test still waiting for its
winner, are rendered when they are sent. Their blocks, settings and recipients are unchanged, but
a hand-picked Events block can go out with fewer rows than its author last saw in the preview
(an event that was not accepted, or has ended since).

**After deploying:** send a test from the builder to a Gmail and to an Outlook inbox. Outlook for
Windows was hardened by the same techniques as the transactional mail and has not been looked at
in the app itself.

### The examples page (2026-10-09)

No migration, no env var, no scheduled entry.

**What ships:** `/examples` rebuilt as two walls of the demo schedules' own pictures (the twelve
hand-made examples, then the Springfield town on a wall of its own). A name typed on the page is
set over every picture, and a picture that is pressed brings forward a photograph of that
schedule's page as a phone shows it.

**The photographs are files in the repository**, taken from the live demos by
`php artisan app:generate-example-shots` and recorded in `config/example_shots.php` with the date
they were taken, which the page prints. They show the guest page as it was that day. So:

- **After a deploy that changes how a schedule's guest page looks**, run
  `php artisan app:generate-example-shots --pages` on a dev machine. It needs Dusk's ChromeDriver
  (`php artisan dusk:chrome-driver`) and loads the 18 public demo pages and three of Moe's
  Tavern's, read-only. Read the table it prints (a name that changed since the last run is
  marked) and the diff of `config/example_shots.php`, look at `/examples` locally, and commit the
  pictures and the file together: `ExamplesPageTest` fails if the file names a picture that is not
  there. Six of the demos can be edited by anybody, and the name on each photographed page is what
  the page prints under its picture: a name that is not the demo's own means someone has been in,
  and the hourly demo reset will put it back before a second run. If a page cannot be read, or
  Moe's page lists no event, the command stops and writes nothing.
- **What the command finds by its words on the guest page.** A change to any of these wants the
  command changed in the same commit:
  - the cookie banner, hidden before each photograph by the words "Allow all". If that button is
    renamed the banner is in all 21 pictures, with no warning;
  - the numbered parts of "Look closer" on Moe's page: Follow, Show All, Free entry, Add Photo,
    Weekly, Buy Tickets or Get Tickets, Add to Calendar; the list and month switch by `list`,
    `calendar` or `grid` in a button's label, title or id; and the line-up by the eight performer
    names in `GenerateExampleShots::ACTS`, which are `DemoService`'s own.

  A part that is not found has no number on the pictures, and its row says "Not in these
  pictures". That is a designed state, not a fault ("Free entry" comes and goes with the day's
  events), but it is also what a renamed button looks like.
- `--art` alone re-makes the wall's pictures from the header and logo files in
  `public/images/examples/` and `public/images/demo/`, with no browser. It is only needed when one
  of those files changes or a schedule is added to `App\Services\Marketing\ExampleSchedules`.
- The photographs keep their file names when they are taken again, so the page puts the day they
  were taken on their addresses (`?v=2026-10-09`): a browser that kept an old picture would
  otherwise show it under the new measurements.

**After deploying:** open `https://eventschedule.com/examples`, type a name, press a picture. Then
re-scrape the page in the Facebook Sharing Debugger and the LinkedIn Post Inspector: its link
preview (`public/images/social/examples.jpg`) was re-cut and the image address carries no version.

### Guest page counts (2026-10-07)

**What ships:**
- Seven daily counters on `marketing_daily_stats` for what visitors do on guest pages, across
  every schedule (`gp_event_visitors`, `gp_list_taps`, `gp_form_opens`, `gp_checkout_starts`,
  `gp_checkouts_done`, `gp_follows`, `gp_calendar_adds`). They are the "before" picture for the
  guest page redesign. The growth export carries them from schema 16; `docs/GROWTH_DATA.md` says
  what each is and where the path between them leaks.
- `POST /api/guest-count`, a beacon for the three of them only a browser sees. No session, no
  cookie, nothing about the visitor in the body. Guest pages print its script only for a visit
  that counts (not the schedule's team, an admin, a demo schedule or an embed).

**Nothing changes for anybody using the app.** No new env vars, no new scheduled entries.

**After the deploy:**
- Open an event page in a private window, press Add to Calendar and pick one. In the page's
  Network tab `POST /api/guest-count` answers 204.
- In Cloudflare **Security > Events**, make sure `POST /api/guest-count` is not being challenged.
  A challenged beacon fails silently: three of the seven counters would read low with nothing on
  screen saying so, while the four counted on the server carry on.
- The next day, `select date, gp_event_visitors, gp_list_taps, gp_form_opens, gp_checkout_starts,
  gp_checkouts_done from marketing_daily_stats order by date desc limit 3` (or the next
  `app:pull-growth`): all five should have moved. `gp_event_visitors` moving with the three
  browser-side ones at zero is the beacon being blocked.
- The counters read zero for the days between the migration's date (2026-10-07) and this deploy,
  and those zeros are not measurements. Note the deploy date beside the first pull.

### Admin dashboard and active users (2026-10-06)

**What ships:**
- `/admin/dashboard` is rebuilt around what gets tracked: new organizers (24 hours, 30 days, where
  from), active users over 12 weeks, MRR and ARR by plan with trials beside them, upcoming events
  by how people attend, federation, and the newest schedules and events with their images. Its
  date-range select is gone; the windows are fixed. `App\Services\Admin\AdminDashboard` owns every figure.
- "Active users" is now a record, not a guess. `user_active_days` holds one row per account per day
  the person loaded a page of the app while signed in (`RecordActiveDay` on the signed-in route
  group; a background poll does not count). It used to read `users.updated_at`, which calendar
  sync moves and a sign-in does not. `/admin/users` shows the same figure.
- `active_users_daily` keeps each day's totals, written by `app:prune-personal-data` before it
  prunes the rows (120 days; the rows seeded from the security log at 90). No new scheduled entry.

**Numbers that step once, on this deploy:**
- Active users (7 and 30 days) drop to people who actually used the app. Until 7 days after the
  deploy the 7-day figure is partly an estimate from sign-ins and event edits, and the page says so;
  the change against the previous week is hidden until both weeks are exact.
- "Paying" replaces "Stripe paid" on the dashboard: subscriptions being billed, the count behind
  MRR. It leaves trials out and counts past due, where the old tile did the opposite.
  `/admin/schedules` keeps its own "Stripe paid".
- Upcoming events now count a running series (once) and leave out drafts, cancelled events and
  appointment bookings. The old tile counted online-only one-off events.
- Demo content is `Role::constrainDemoContent()` on the dashboard's own queries. The exception is
  the "Outside Stripe" line of the revenue card: those three counts come from `AdminPlanCounts`,
  which keeps the older `demo-%` subdomain test because `/admin/schedules`, the page they belong
  to, uses it throughout. Moving that page is a sweep of its own.
- Deleted schedules are out of the dashboard's lists and totals, and so are the events left behind
  on them (an event counts while one of its schedules is not deleted). "All time" events can step
  down by that many.
- On `/admin/realtime`, a sign-up that stored only the sign-up or login page reads "Not recorded"
  where it read "Direct" (`App\Services\Accounts\SignupSource`, shared with the dashboard).
- "vs previous 7 days" for active users is measured between finished days (the 7 days to yesterday
  against the 7 before), so it does not sag every morning. The number itself includes today.

**Before the deploy:** `SELECT COUNT(*) FROM audit_logs WHERE created_at >= NOW() - INTERVAL 90 DAY
AND action IN ('auth.login','auth.google_login','auth.facebook_login','event.create','event.update');`
The migration reads these rows once, and keeps the sign-ins and the edits made in a browser.
Anything under a few hundred thousand is seconds.

**After it:** open `/admin/dashboard`. The Active users card should show a dashed line (the
estimate) and "Estimate" under the headline number; a `user_active_days` row with `counted = 1`
appears for each person who opens the app. The privacy policy gained a sentence, a legal-basis row
and a retention row for this record: it joins the notice of changes listed under GDPR above.

### Conversion, churn and owner emails

**What ships:**
- the get-started emails reworked (2026-10-02): the onboarding emails go out 1 hour, 2 days and
  7 days after signup instead of 1/24/72 hours, stages 2 and 3 only in the recipient's local
  morning; their button resumes at the type the person picked; on the nexus they carry a reply
  invitation (Reply-To `support_email`) and a sign-off. Replies to stages 2 and 3 land in the
  support inbox;
- the paid-ticket paywall shown as a price is typed, and counted (`hit_ticket_paywall`);
- a card-free 7-day selling trial (`roles.ticket_trial_ends_at`, paid selling only, not Pro). Retired
  on 2026-10-20 for one trial per account at checkout (`users.trial_used_at`, migration
  `2026_10_20_000000`, which backfills it from started subscriptions);
- cancellation reasons (`subscription_cancellations`), from the plan tab and the Stripe webhooks;
- two owner emails that start sending on their own: the activation nudges and the weekly digest.

**Four migrations, all cheap.** Two nullable columns at the end of `users` and `roles` (no
`->after()`, so INSTANT) and two new tables, `subscription_cancellations` and `owner_digests`.
No new env vars.

**Two new scheduled entries, hourly on both rails:** `app-send-activation-nudges` and
`app-send-owner-digests`. Both have been live since the 2026-09-28 deploys. Each sends to an owner only in
their own local morning (the digest only on Monday), and the nudges are paced to one per owner
per week, never within two days of their digest, and never within three days of an onboarding
email. The ticket and payment nudges also wait 24 hours after the event or priced ticket that makes
them due, and a schedule gets no digest in its first six days. From the 2026-09-28 growth export,
expect slightly fewer than these, because of those waits:
- **nudges:** up to about 100 owners over the first day, mostly `no_ticket_type` and
  `no_ticket_type_free`, then a trickle;
- **digests:** about 110 owners on the first Monday after the deploy.

#### Before the deploy

- The last `/admin/growth` download (checklist step 2) is the baseline for this batch. The
  previous one predates both the Pro-only selling change and these commits.
- In the Stripe dashboard, turn on **cancellation reason** in the customer portal settings, or
  portal cancels arrive with no reason.

#### After the deploy

- **The next morning,** open `/admin/growth`. The Activation nudges card should list keys with
  counts in line with the estimates above. The digests row fills in after the first Monday.
- **If the nudges card still says none were sent a day later,** the scheduler is not reaching
  the command: check the Scheduler card on `/admin/queue`.
- **To stop either email at once,** comment out its entry in `routes/tasks.php`, which both rails
  read, then deploy.
  There is no kill switch in settings.

### Realtime (`/admin/realtime`)

**What ships:** a live view of who is on the site, fed by a small beacon on every page
(`POST /api/realtime`). On by default here; off by default on every other install. The privacy
policy, the cookie banner copy and the `/features/analytics` page were updated in the same commits, so
they must ship together - do not deploy the code without them.

**The cookie banner:** realtime needs it, so it now shows wherever it did not already. If
`ANALYTICS_ID` is set in the app spec, the banner is already shown and nothing changes; otherwise
this release starts showing it (never inside embedded calendars).

**Five migrations:** a new `realtime_hits` table (instant), two columns and an index on it for
the schedule owners' view below (instant, the table holds an hour of rows), a
`(role_id, created_at)` index on `role_user` and a `(status, paid_at)` index on `sales` for the
owners' Activity rail (each reads its table once, online), and an
`(action, created_at)` index on `audit_logs` for the Activity card. The index build reads the whole table inside the start
command's `migrate --force`, so first run `SELECT COUNT(*) FROM audit_logs` (it is pruned to 90
days, apart from the few actions now kept for good). If it is large, run
`2026_10_01_000001_add_action_created_at_index_to_audit_logs` by hand from the console before
Deploy, as P2 and P9 do. No new env vars.

**Decide before deploying:** the privacy policy promises an email notice for material changes
(`privacy.blade.php`, "Changes to this policy"). Identified page-level records for visitors who
accept cookies are arguably one; decide whether this release sends that notice.

**One new scheduled entry, every five minutes on both rails:** `realtime-prune`, which deletes
page views about an hour after the visitor's last activity. That deletion is what makes the
privacy policy true; `AdminAlertService` raises `realtime_prune_stalled` if a row ever outlives two
hours.

#### After the deploy

- Open `/admin/realtime` in one tab and the site in a private window; accept cookies there and
  watch yourself appear within ten seconds. Decline in another window and you should appear only as
  a gray "not identified" page view.
- Cached marketing pages start reporting within ten minutes (or purge Cloudflare): pages cached
  before the deploy carry no beacon, so expect no marketing-site rows at all until they expire.
- Check the country column fills in (Cloudflare's `CF-IPCountry`, else GeoIP).
- `curl -sI https://eventschedule.com/pricing` still shows `cf-cache-status: HIT` and no
  `set-cookie`.
- In Cloudflare **Security > Events**, make sure `POST /api/realtime` is not being challenged:
  a challenged beacon fails silently and the page just looks empty.
- After an hour, `realtime_hits` should hold roughly an hour of rows and no more.

**Schedule owners get their part of it (the Realtime tab of `/analytics`).** A second switch on the
same settings card, on by default here: everyone who manages a schedule gets a Realtime tab (the second) on their
Analytics page and a Realtime tile on their dashboard, showing live traffic to their own pages and never who anyone is
(`App\Services\Realtime\ScheduleRealtime`). What changes for visitors is one sentence: the cookie banner's
first line, and the privacy policy, now say that the organizer of a schedule page sees visits to
it. A choice made on a banner that carries that sentence is recorded as such (an `org` token in
the `cookie_consent` cookie), and only such a visitor is ever listed for an owner
(`RealtimeTracker::consentCoversOrganizers()`). Nothing is worked out from dates, so a page still
cached at the edge with the old banner, or a tab left open since before the deploy, lists nobody.
Everyone who answered the banner before this release is counted for owners and not listed, until
they choose again. So on the day of the deploy an owner's Visitors list is short and its page-view
numbers are complete; that is the design, not a fault.

**The same tab also lists what people did (Activity, the door card, sale marks).** Beside the
traffic an owner now sees their own last 24 hours: sales, registrations, bookings, followers,
requests, waitlist joins and audience comments, with no names, read from their own records
(`App\Services\Realtime\ScheduleActivity`) and never from `realtime_hits`; how many have checked in at an event
that is on; and a mark on the traffic chart on a minute a sale came in. One migration ships with
it, an index on `role_user (role_id, created_at)`, which the rail's "new followers" read needs; it
is an index only and guarded, so a second run is a no-op. The rail has its own poll
(`/analytics/realtime/activity`, once a minute per open tab and again when a sale lands) and its
own throttle bucket. Privacy policy clauses 06 and 12 are reworded and gain a sentence each (06 gains two): a visitor who buys or
follows while on a schedule's page may be identifiable to its organizer from the unnamed visit
beside the sale. That is a second material change in the same notice.

Check after Deploy, the same hour as the realtime checks above:

- As a schedule owner (not an admin, not the demo account), open Analytics and its Realtime tab
  (`/analytics?tab=realtime`; the old `/realtime` redirects there): page views arrive
  from a private window on that schedule's page; the visitor is listed only after accepting cookies
  in that window, and your own signed-in visit to the page is not counted at all.
- On that tab, buy a ticket in the private window: within about fifteen seconds a green dot
  appears on the chart and a "Sale" row at the top of Activity, with the event and the amount and
  no name. On the day of an event, the door card shows the same checked-in number as `/checkin`.
- `SHOW INDEX FROM role_user` lists `role_user_role_id_created_at_index` (the Scheduler card and
  `/up` say nothing about a missing index; the rail would only be slow on a large schedule).
- `/privacy` clauses 04 (the legal bases), 06 and 12 say what an organizer sees. If either still says owners never
  see the live view, the release is half deployed.
- The policy promises notice of a material change. This is one: send it.

#### To stop it

Switch it off at `/admin/settings#realtime`. That deletes every row at once, and beacons from
pages still cached at the edge are dropped by the endpoint. To keep Realtime and take it away from
schedule owners only, switch off the second toggle: their tab (Activity and the door card with it) and their tile go,
and the banner and the policy stop naming organizers within ten minutes (the edge cache).

With Google Analytics off as well, Realtime is all that the cookie banner's Analytics line and
privacy policy clause 12 describe. Neither follows this switch, so switching Realtime off then
leaves both describing a live view that no longer runs: change that copy in the same release.

### Growth data pull (`/api/internal/growth`)

**What ships:**
- The `/admin/growth` Download button is replaced by a token-secured endpoint. Pull from your
  machine with `php artisan app:pull-growth` (see `docs/GROWTH_DATA.md`).
- The payload moves to `schema_version` 8:
  - attribution values are anonymised;
  - "paying" means billing, not the tier;
  - sales go to the seller instead of every listed schedule;
  - ids are 12 characters, so they do not match older pulls.
- `audit:prune` now keeps the subscription, plan, trial, claim and gateway or calendar connection
  rows forever.
- Then `schema_version` 9 adds:
  - `daily` series and `meta.releases`, so changes can be dated to the deploy;
  - nudge outcomes;
  - the audience side (buyers, attendees who became organizers, weekly reach);
  - feature usage, payment gateways and activity buckets per row;
  - geography, boost revenue, referrals and federated installs.

  `meta.releases` fills from the first scheduler tick after this deploy, so it is empty before it.

**No migrations.** `GROWTH_DATA_TOKEN` is new and optional: unset, the endpoint answers 404.

#### Before the deploy

- Take the last download with the old button (checklist step 2). It disappears with this
  release.

#### After the deploy

1. Generate a token with `openssl rand -hex 32`.
2. Add it in the DigitalOcean console as an **encrypted, app-level** env var named
   `GROWTH_DATA_TOKEN`. Use the console, not a spec file, which would wipe the custom domains.
   Then deploy again so the container picks it up.
3. Put the same value in your local `.env` as `GROWTH_DATA_TOKEN`.
4. Run `php artisan app:pull-growth`. It names the failure if anything is off:
   - a **404** means the token is not live on the server yet;
   - a **403 HTML page** means Cloudflare challenged the request. Add a WAF skip rule for
     `/api/internal/growth`.
5. `/admin` &rarr; Audit log shows an `admin.growth_data_pull` row per pull, with its duration and
   peak memory. Watch `peak_memory_mb` against the 128MB FPM worker as the install grows.

### Cache pruning (`app:prune-cache`)

**What ships:** an hourly command on both rails that deletes expired rows from the database cache,
and the indexes it reads. Laravel's database store deletes an expired row only when the same key
is read again, and many keys never are: the per-visitor daily page-view counters and visit
dedupe, the promo counters, and every throttle key. So since `CACHE_STORE=database` went live on
2026-09-06, the `cache` table has grown without bound. Its key is a random string, so inserts
land across the whole table, and all of it stays hot in the 1 GB MySQL's buffer pool. This is the
app side of the October 2026 "Memory Utilization is running high" alerts. On any other cache
store the command does nothing. No new env vars.

**What to expect:** MySQL keeps the buffer pool memory it has allocated, so the DigitalOcean
memory graph may not drop until the database restarts. This stops the growth. If the alert
continues after a restart, the fix is the 2 GB plan, not code.

#### Before the deploy

The index migration reads all of `cache` inside the start command's `migrate --force`, so shrink
the table first:

1. **Check the database has free disk.** The binlog is row-based, so every deleted row's value is
   written to it.
2. **Run `SELECT COUNT(*), SUM(expiration <= UNIX_TIMESTAMP()) FROM cache`** and
   `SELECT COUNT(*) FROM failed_jobs` (the same migration indexes it).
3. **If `cache` holds more than a few hundred thousand rows, purge the expired ones first.** Do it
   from `php artisan tinker` in the web container console, outside 00:00 to 00:05 UTC:

   ```php
   $now = time(); $total = 0;
   do {
       $keys = DB::table('cache')->where('expiration', '<=', $now)->limit(5000)->pluck('key');
       $total += $keys->isEmpty() ? 0 : DB::table('cache')->whereIn('key', $keys->all())->where('expiration', '<=', $now)->delete();
   } while ($keys->count() === 5000);
   echo $total;
   ```

   It reads keys and then deletes by key, never one ranged `DELETE`, which takes its locks in the
   opposite order to a live cache read and can deadlock against it (see `PruneExpiredCache`). The
   repeated `expiration` test keeps a key that was rewritten in between.
4. **If `cache` or `failed_jobs` is still large, build its index by hand, off-peak.** The migration
   skips any index that already exists, so after this the deploy's `migrate --force` has nothing
   slow left to do:
   `ALTER TABLE cache ADD INDEX cache_expiration_index (expiration), ALGORITHM=INPLACE, LOCK=NONE;`
   and likewise `failed_jobs_failed_at_index (failed_at)` on `failed_jobs`.

**Never use `php artisan cache:clear` for this.** It is one unbounded `DELETE` that also drops every
live key, including the `td_*` tier markers, so the hourly and daily blocks run again (the same
effect as flipping the store, described under v1.0.130).

#### After the deploy

- After the first hourly tick, `app-prune-cache` appears on the Scheduler card on `/admin/queue`.
- **The next day,** run `SELECT COUNT(*), SUM(expiration <= UNIX_TIMESTAMP()) FROM cache`. The
  expired count should be no more than about an hour's worth, and the total should stay roughly
  level from day to day instead of climbing. The 00:00 UTC run is the heavy one: every
  per-visitor daily key expires at midnight, and whatever does not fit in its 20-second budget is
  finished over the next few hours.
- **If the deploy log shows `Lock wait timeout exceeded`** for
  `2026_10_03_000000_add_expiration_and_failed_at_indexes`, it gave up rather than stall the site
  behind a busy `cache` table. Run `php artisan migrate --force` from the console. It adds only the
  indexes that are missing.

## v1.0.133

**Tagged 2026-09-25.** SEO round 3 and its fixes, plus five commits after them:
- the embeddable signup form ([#125](https://github.com/eventschedule/eventschedule/issues/125));
- notification email settings.

**Two migrations, both cheap:**
- `2026_09_24_000000_add_banner_image_variants_to_roles`, below;
- `2026_09_25_000000_add_notification_email_to_roles`, which adds a `text`, a `timestamp` and a
  `json` column at the end of `roles`. The `text` and `json` are stored off-page.

### SEO round 3 and its fixes

The 66 commits `git log v1.0.132..8e02425f0`. They cover three things.

**Guest-page SEO:**
- one canonical per recurring series;
- one indexability rule behind the sitemaps and the robots tag;
- real titles, descriptions and structured data;
- resized headers and backgrounds.

**New marketing pages:** the ticket fee calculator, booking requests, the event landing page, and
four comparison pages.

**The fixes its review found,** including older bugs of the same kinds:
- the hourly demo reset deleting real `demo-*` schedules along with their events' sales;
- one schedule deleting another's image files, and CSS injection;
- `javascript:` links;
- hidden schedules, password events and appointment bookings showing on public pages;
- about 60 corrected public claims.

**Its migration is cheap.** `2026_09_24_000000_add_banner_image_variants_to_roles` adds two
nullable `json` columns at the end of `roles`, with no `->after()`, so it runs INSTANT. JSON is
stored off-page, so v1.0.132's P11 row-size concern does not apply.

**No new env vars, no new scheduled commands.** CI passed on `8e02425f0` (run 36117719257): the
feature tests, Dusk and the security audit.

#### Before the deploy - read-only

The [every-deploy](#every-deploy) checks apply as always, P1's snapshot included. Then four queries. None of them blocks the
deploy; each tells you what the old code has already done.

**Q1. Real schedules on a `demo-` address.**

```sql
SELECT r.id, r.subdomain, r.name, r.created_at
FROM roles r
LEFT JOIN users u ON u.id = r.user_id
WHERE r.subdomain LIKE 'demo-%'
  AND r.subdomain <> 'simpsons'
  AND (u.email IS NULL OR u.email <> 'contact@eventschedule.com');
```

`contact@eventschedule.com` is `DemoService::DEMO_EMAIL`.
- On v1.0.132, `app:setup-demo` deletes every `demo-*` schedule within the hour, along with the
  tickets and sales of every event attached to one. So this can only show schedules created since
  the last run.
- Any row at all means real customers are hitting this, and earlier ones were already deleted.
  Check the support inbox, and restore from the P1 snapshot or the backups.
- Deploying stops the deletions.

**Q2. Image files shared between rows.**

```sql
SELECT name, COUNT(*) AS uses,
       GROUP_CONCAT(CONCAT(col, '#', id) ORDER BY col, id SEPARATOR ', ') AS used_by
FROM (
    SELECT profile_image_url COLLATE utf8mb4_bin AS name, 'roles.profile_image_url' AS col, id FROM roles
    UNION ALL SELECT header_image_url COLLATE utf8mb4_bin, 'roles.header_image_url', id FROM roles
    UNION ALL SELECT background_image_url COLLATE utf8mb4_bin, 'roles.background_image_url', id FROM roles
    UNION ALL SELECT flyer_image_url COLLATE utf8mb4_bin, 'events.flyer_image_url', id FROM events
) AS image
WHERE name IS NOT NULL AND name <> '' AND name NOT LIKE 'demo\_%' AND name NOT LIKE 'http%'
GROUP BY name HAVING COUNT(*) > 1 ORDER BY uses DESC, name;
```

Rows listed together share one file, so replacing or deleting the image on one of them deletes the
other's. A same-install backup restore produced these legitimately before this release. The
release stops new sharing, but existing pairs stay shared until every row but one gets its own
copy of the file.

**Q3. Stored `..` paths.**

```sql
SELECT 'roles' AS tbl, id FROM roles
 WHERE CONCAT_WS('|', profile_image_url, header_image_url, background_image_url, sponsor_logos) LIKE '%..%'
UNION ALL
SELECT 'events', id FROM events
 WHERE CONCAT_WS('|', flyer_image_url, agenda_image_url, sponsor_logos) LIKE '%..%'
UNION ALL
SELECT 'users', id FROM users WHERE profile_image_url LIKE '%..%';
```

A row here came from an older or hand-edited backup restore. `Storage::delete()` resolves `..`, so
clear the value.

**Q4. Appointment bookings stored as listed.**

```sql
SELECT COUNT(*) AS bookings_not_unlisted
FROM events
WHERE appointment_type_id IS NOT NULL AND is_private = 0;
```

A booking is named after its guest, and the public lists hide an event only for being unlisted. The
event's saving hook now keeps every booking unlisted, but it fixes an existing row only on its next
save. To fix them all now, from the console:

```
php artisan tinker
> App\Models\Event::whereNotNull('appointment_type_id')->where('is_private', false)->get()->each->save();
```

#### Deploy

Console, then Deploy, as in [Every deploy](#every-deploy).

**Verify:**
- The log shows the one migration done, and the deployment is `ACTIVE`.
- `/admin` shows no new alerts, and `/admin/queue` no failed-job spike.
- Spot-check the homepage, a schedule page, an event page and checkout.

#### Right after the deploy

1. **Backfill the image derivatives.** Run v1.0.130 step 3's schedule-image, dimensions and
   animation commands, in that step's order. The flyer commands at the top of the step already ran
   for v1.0.130, and re-running them is harmless because they resume.

   ```
   php artisan images:backfill-variants --roles --slot=background
   php artisan images:backfill-variants --roles --slot=header
   php artisan images:backfill-variants --roles
   php artisan images:backfill-variants --dimensions
   php artisan images:backfill-variants --roles --slot=all --dimensions
   php artisan images:backfill-variants --animated
   php artisan images:backfill-variants --roles --slot=all --animated
   ```

   Until the `--animated` pair runs, an existing animated flyer shows as a still on its own event
   page.
2. **Drop the old sitemap index.** `sitemap:sections:{APP_URL}` is served fresh for an hour and
   stale for two more, and its key did not change. So on the database cache store (v1.0.130 step 5
   done) the index can list the old code's ranges for up to 3 hours. Forget it:

   ```
   php artisan cache:forget "sitemap:sections:https://eventschedule.com"
   ```

   On the `file` store there is nothing to do: the new web container started with an empty cache.
   A console container could not reach that cache anyway.
3. **Purge Cloudflare,** if v1.0.130's step 4 rule is live. The corrected copy and the new pages are then
   served now, instead of within 10 minutes plus serve-stale.

**Verify:**
- `curl -s https://eventschedule.com/robots.txt` lists `/ticket/view/`, `/appointment/view/` and
  `/feedback/`.
- A schedule host's robots.txt lists `/ticket/view/` but not `/feedback/`. There `/feedback/{id}`
  can be a real event page.
- `/sitemap.xml` answers 200, and an events child lists each recurring series once, at its undated
  URL.
- A dated occurrence of a recurring event carries the series' undated URL as its canonical.
- After the `--animated` run, an event with an animated GIF flyer shows the `.gif` itself on its
  page.
- The new pages answer 200:
  - `/ticket-fee-calculator`
  - `/features/booking-requests`
  - `/features/lineup`
  - `/event-landing-page`
  - `/ticketleap-alternative`
  - `/songkick-alternative`
  - `/allevents-alternative`
  - `/universe-alternative`

#### Search Console over the next weeks

Resubmitting `sitemap.xml` is optional; Google re-reads it anyway.

**Expected, and not a regression:**
- **Fewer submitted URLs.** Events drop out 30 days after they end, sub-schedules are no longer
  listed, and one-off rows from a calendar sync collapse to one URL each.
- **"Alternate page with proper canonical tag"** grows as the dated URLs of recurring events point
  at their series.
- **"Excluded by 'noindex' tag"** now covers:
  - the submit, import, booking-request, gift-card, carpool and password pages;
  - `/examples`;
  - `/search`.
- **"Blocked by robots.txt"** now covers the ticket, subscription, newsletter and appointment
  links.

**Worth a look if it moves:**
- "Server error (5xx)" should stay at zero.
- "Duplicate, Google chose different canonical than user" should fall.
- Watch the Events rich-result report for new errors. Run the Rich Results Test on one event page
  and one schedule page.

#### What users will notice - tell support

- **Reserved schedule names.** 187 route words are now reserved.
  - A new schedule named exactly "Store" or "Feedback" gets a random address.
  - Renaming a schedule onto one of them gives a random address, as any reserved name always has.
  - Existing schedules that hold one keep it.
- **Slugs that collide with routes.** A new or retyped event slug that is a route word gets
  `-event`, and a sub-schedule slug gets `-schedule`. Existing slugs stay until they are changed.
- **Registration links.** One that is not a web address is cleared on the event's next save.
  Until then the page shows no registration button for it.
- **Online events.** Free-text join details show as "Online" on public pages. Ticket holders and
  booked guests still see them in full.
- **Appointment bookings** are always unlisted, and their event page is visible only to the
  schedule's members.
- **Deleted and unpublished schedules** answer every guest route as an unknown address does. Their
  members are taken into the app instead.
- **Password events** no longer appear in graphics or the carousel, for members too.
- **AI images.** One generated just before the deploy may ask to be generated again: the name it
  was issued under lived in the cache.
- **White-label.** `twitter:site` is gone from guest pages.

#### Undo

Console rollback to the v1.0.132 deployment ID from P3.

**Safe for data:**
- The old code ignores the two new `roles` columns and the new `animated` key in the image
  variant JSON.
- It reads everything the new code normalized without trouble: registration links, unlisted
  bookings and suffixed slugs.

**But a rollback reopens every hole this release closes,** starting with the hourly deletion of
real `demo-*` schedules. Prefer fixing forward.

#### Selfhost

The same code reaches selfhosters with the next GitHub release.
- Make the usual "Update version" commit (`config/self-update.php`, `build.yml`) after the hosted
  soak, and write the release notes by the process in `CLAUDE.md`.
- The migration runs inline in `AppUpdateService` and is trivial.
- **Selfhost-specific:**
  - robots.txt gains wildcards for the path-routed secret links (`/*/promo/`,
    `/*/checkout/success/`, `/*/gift-cards/payment/` and so on);
  - the reserved names matter most there, because schedules share the path space with the app's
    routes.

## v1.0.132

**Tagged 2026-09-23.** Paid ticket selling and paid appointments move back behind Pro, and federated
installs get onboarding.

**It carries the heaviest migration of any recent release.** The two one-time amnesty backfills
that decide which existing events and appointment types keep working ship with the Pro gate.
**P9** covers this and says to run the ticket one by hand before triggering the deploy; **P10**
and **P11** are two config reads and two SQL queries that each prevent a failed
`migrate --force`. Read them alongside v1.0.130's P2, which they follow.

### Pre-flight

| # | Check | Why it matters |
|---|---|---|
| P9 | **Run `2026_09_20_000000_add_tickets_grandfathered_at_to_events_table` by hand from the console first**, then watch the rest of the deploy log | This is v1.0.132's P2, and the single most expensive statement in it. Paid ticket selling goes back behind Pro, and this migration is the one-time amnesty that decides which existing events keep selling. Its backfill is a four-table join (`sale_tickets` x `sales` x `tickets` x `events`) with `DISTINCT`, `ORDER BY` and `LIMIT 1000`, looped until exhausted, over the two largest tables in the schema - and it runs inside the start command's `migrate --force`, before the container passes its health check. If it blocks long enough, App Platform times the health check out and the deploy rolls back with nothing obvious in the log. `EXPLAIN` the first iteration against a production-sized copy before you push. The column add is guarded with `Schema::hasColumn`, so a part-way failure is retryable rather than stranding the deploy on `Duplicate column name` - that guard is the only reason a retry works, do not remove it. Two smaller writers ship alongside: `2026_09_17_000001_unwrap_double_encoded_json_settings` (read-only scans of `events` and `roles`, logs every row it rewrites and every one it cannot decode - check the log after) and `2026_09_17_000003_keep_event_interest_on_where_it_has_signups` (now plucked and chunked rather than one unbounded `UPDATE roles`). |
| P10 | Read `SESSION_LIFETIME` on the app spec | `config/session.php` moved its default from 120 to 1440 this release. Two different failures, depending on what the spec says. If the var is **absent**, every session on the site silently goes from 2 hours to 24 the moment you deploy - a security-relevant change nobody asked for at deploy time. If it is **present and still 120**, the new admin re-auth defaults are silently capped by the session that carries them: `ADMIN_REAUTH_TIMEOUT` defaults to 86400s (24h), which cannot outlive a 2-hour session, so the knob looks like it does nothing. `config/auth.php:149` documents the dependency. Decide which value you want and set it explicitly rather than inheriting either default. |
| P11 | `SELECT VERSION()` and `SHOW CREATE TABLE roles` | Two cheap queries that each prevent a failed `migrate --force`. **Version:** `2026_09_20_000001_add_contact_details_to_events_table` adds three columns with `->after()`, which forfeits `ALGORITHM=INSTANT` below MySQL 8.0.29 and rebuilds `events` instead. Above it, this is free. **Row size:** three migrations widen `roles`, which is already near MySQL's 65,535-byte limit (171 columns - see `2026_09_07_000000`). One is a `json` column (stored off-page, ~12 bytes toward the limit) and two are `TINYINT`, so this almost certainly fits - but `Row size too large` at ALTER time aborts the whole deploy. |

### Federation onboarding

Approving a federated install now emails its operator a welcome with the steps to list their
schedules (`FederationWelcomeService`), and selfhost installs get one-click listing. The order
matters:

1. **Deploy the nexus.** Approvals from then on send the welcome. Migration
   `2026_09_17_000004` adds `federated_instances.welcomed_at` and `locale`; existing rows stay
   null, which is what makes the admin screen offer them the welcome.
2. **Publish the selfhost release** with `config/self-update.php` at the version in
   `FederatedInstance::ONE_CLICK_LISTING_VERSION` (`v1.0.132`). If the release goes out under a
   different number, change the constant with it: the email picks its step-one copy and its
   update tip from it. The tip never names a version newer than the nexus's own
   `version_installed`, so it stays hidden until step 2's version bump is deployed.
3. **Redeploy the nexus with that version bump**, or the welcomes below go out without the update
   tip (it only names a version the nexus itself has reached).
4. **Only then welcome the installs approved before this shipped**: `/admin/federation?status=approved`,
   "Preview welcome email" first, then "Send welcome email" on each row, or tick them and use the
   bulk button, which skips anyone already welcomed. Approved rows with nothing live carry a
   "No listings yet" pill. Give updated installs an hour first: they report their version on
   their next sync, and the welcome picks its step one from it.

Watch for:

- **Pending installs are no longer pruned while they still check in.** A registration that never
  sent an event is only dropped once it has also been quiet for three days. Approve an empty
  install (it gets the setup steps) or suspend it; the pending queue caps at 500.
- **Suspended installs are never deleted any more**, only their listings, once quiet for 60 days,
  so a suspension cannot be undone by the automatic reconnect below.
- **Deleted installs come back.** An install that gets a 403 re-registers on its next hourly run
  and reappears as a fresh pending row. Suspend, rather than delete, to keep one out. Suspended
  rows the old pruning deleted can return the same way; a pending row on the host of a suspended
  one carries a warning panel.
- **Installs re-register once after updating.** Each updated install sends its contact address
  again on its first hourly run (it now remembers what the network last accepted). An unchanged
  address mails nothing, but an install whose site address has changed since it joined goes back
  to review at that point - by design, a moved host is a new review.
- **Versions now arrive on every sync.** The admin rows show what each install is actually
  running, not what it ran when it registered.
- **Suspending an unreviewed registration sends no email.** Junk registrations carry
  attacker-chosen names and addresses, so only installs that were welcomed are told.
- **The Flagged tab now has two shapes, and they drain differently.** A row showing two
  addresses is a live claim: press Accept new address to adopt it, or Suspend to reject it.
  A row showing only the address on record has nothing to adopt - check that address is
  genuine and press Mark as reviewed (or tick it and press Approve selected, which is the
  same operation). Before this, that second shape offered nothing but Suspend, so the
  dashboard's "changed its address" alert could not be cleared without dropping the install
  off the network and mailing its operator twice to put it back.

## v1.0.131

**Tagged 2026-09-10.** Nothing to do. It adds four groups of env vars, all **correct to leave
unset** on the nexus. Each has a working default:

| Variable | Default |
|---|---|
| `ACCESSIBILITY_PUBLIC_PAGES_MEASURED` | `153` |
| `ACCESSIBILITY_PUBLIC_MEASUREMENT_DATE` | `2026-09-04` |
| `EVENT_INTEREST_REMINDER_HOURS` | `48` |
| `EVENT_INTEREST_RECIPIENT_BATCH` | `2000`, the cap that bounds outbound interest mail |
| `EVENT_INTEREST_TICKETS_MAX_AGE_DAYS` | `180` |
| `PAYPAL_CLIENT_ID` / `PAYPAL_CLIENT_SECRET` / `PAYPAL_SANDBOX` / `PAYPAL_WEBHOOK_ID` | unset. `PayPalGateway::platformCredentials()` returns `[]` when hosted, so these are selfhost-only by construction - each owner connects their own account |
| `RAZORPAY_KEY_ID` / `RAZORPAY_KEY_SECRET` / `RAZORPAY_WEBHOOK_SECRET` | unset. `RazorpayGateway::platformCredentials()` returns `[]` when hosted, so these are selfhost-only by construction - each owner connects their own keys |
| `GOOGLE_WALLET_ISSUER_ID` / `GOOGLE_WALLET_SERVICE_ACCOUNT` | unset. Wallet passes are opt-in **per install**, and `GoogleWalletService::isConfigured()` gates everything about them: every button, the route handler, the confirmation email, the privacy page's processor row and every marketing claim about the button. Unset, eventschedule.com neither offers passes nor says it does; `GoogleWalletMarketingClaimTest` pins the claims |
| `GOOGLE_WALLET_ID_PREFIX` | `es`. Irrelevant until the two above are set |

Switching wallet passes on later takes only those env vars; setup is `docs/GOOGLE_WALLET_SETUP.md`.
Set them only once the issuer account is out of demo mode: from that moment the button renders
for every buyer and the marketing pages describe it, but in demo only registered test accounts can
save a pass. App Platform has no writable file mount, so `GOOGLE_WALLET_SERVICE_ACCOUNT` takes the
base64 contents of the key. Google can neither delete nor rename a pass class once made, so
production and any staging install sharing the issuer account MUST use different
`GOOGLE_WALLET_ID_PREFIX` values or they collide permanently. The marketing copy returns within
the edge cache's 10 minutes, or purge.

## v1.0.130

**Tagged 2026-09-04.** Two pieces of infrastructure ship with it:
- edge caching of marketing HTML;
- moving the scheduler onto a DigitalOcean App Platform worker.

Steps marked **[one-time]** are that cutover and will not recur. Steps 5 to 9 are separate from any
deploy and stay open until someone does them. As of this writing, `CLAUDE.md` still says
`CACHE_STORE` "is currently unset there", which step 9 removes once the cutover is done.

**This section is self-contained for the cutover.** Everything you need to do on the day, verify
after it, and reach for when something goes wrong is here. [`CACHING.md`](CACHING.md) and
[`DIGITALOCEAN_WORKER.md`](DIGITALOCEAN_WORKER.md) go deeper on *why* each mechanism works the way
it does. Read them before changing any of it; you do not need them to run the cutover.

### What ships

v1.0.130 carried **21 migrations** over v1.0.128 (`git log v1.0.128..v1.0.130`; v1.0.129 was
bumped but never tagged, so its commits ship here). The deploy itself is the usual pair of
actions in [Every deploy](#every-deploy).

Everything else is either a one-time infrastructure step or something you *look at* afterwards -
the deploy log, `/admin`, `/admin/queue`. Two steps do need the App Platform console, so budget
for it: **step 3** backfills the image derivatives and must run before step 4, and **P2** may want
the three `events` migrations run by hand first if the table is large.

The pre-deploy baseline, confirmed live:

```
curl -sI https://eventschedule.com/pricing
  cache-control: no-cache, private
  set-cookie: laravel_session=...; domain=.eventschedule.com
  cf-cache-status: BYPASS
```

Two changes need operator action **outside the repo** before they do anything at all:

1. **Edge caching.** Anonymous marketing GETs now come back cookie-free with
   `public, max-age=0, s-maxage=600`, and page-view counting plus first-touch attribution moved
   into the browser (a `sendBeacon` and the `es_attribution` cookie). The origin half ships with
   the deploy; the **bypass-on-cookie rule is a Cloudflare dashboard change** and no response
   header can substitute for it. Until it exists the code is inert. If it is wrong, a signed-in
   visitor can be served the anonymous copy for up to 10 minutes.
2. **The scheduler worker.** Every scheduled task currently runs inside `GET /translate_data`,
   where each tier claims its cache key *before* doing the work, so a request killed by the FPM
   timeout silently forfeits the rest of that tier. This release adds the health instrumentation,
   the named and bounded overlap mutexes and the runbook; the worker component itself has to be
   created in the DigitalOcean console.

### Environment variables at a glance

Every app-spec edit the cutover needs, in one place, so that what has been saved is checkable
without re-reading three steps. The reasoning, the verification and the undo for each one live in
the step that owns it; this table is the index, not a second copy.

Checked against the live spec rather than against this file. At the time of writing it carries
**69 app-level variables and none at component scope**, and every "add" below is genuinely absent
from it.

#### Must add

| Variable | Value | Scope | Step |
|---|---|---|---|
| `CACHE_STORE` | `database` | app, **RUN_AND_BUILD_TIME** | step 5 |
| `BACKUP_DISK_DRIVER` | `s3` | app | step 5 |
| `BACKUP_SPACES_KEY` | key for the step-1 bucket | app | step 5 |
| `BACKUP_SPACES_SECRET` | secret for the step-1 bucket | app | step 5 |
| `BACKUP_SPACES_REGION` | region of the step-1 bucket | app | step 5 |
| `BACKUP_SPACES_ENDPOINT` | `https://<region>.digitaloceanspaces.com` - the **region** endpoint, never the bucket's own | app | step 5 |
| `BACKUP_SPACES_BUCKET` | the step-1 **private** bucket, never `DO_SPACES_BUCKET` | app | step 5 |
| `LOG_CHANNEL` | `stderr` | **component**, `scheduler` only | step 6 |
| `SCHEDULER_RAIL` | `worker` | **component**, `scheduler` only | step 6 |
| `SCHEDULER_EXPECTED_RAIL` | `worker` | **app**, not component | step 7 |

The app-level and component-scope split is load-bearing in both directions. `LOG_CHANNEL` is
worker-only because setting it app-level would change how PHP-FPM logs; `SCHEDULER_EXPECTED_RAIL`
is app-level because the *web* container is what reads it, so a component-scoped copy is the same
as not setting it. Nothing else belongs at component scope: the rest is inherited, and a copy
there is a second place to rotate every key.

#### Should add: the four display-price amounts

`STRIPE_PRICE_MONTHLY`, `STRIPE_PRICE_YEARLY`, `STRIPE_ENTERPRISE_PRICE_MONTHLY` and
`STRIPE_ENTERPRISE_PRICE_YEARLY` hold the Stripe price **IDs** and are set. The four matching
`*_AMOUNT` variables are not:

- `STRIPE_PRICE_MONTHLY_AMOUNT`
- `STRIPE_PRICE_YEARLY_AMOUNT`
- `STRIPE_ENTERPRISE_PRICE_MONTHLY_AMOUNT`
- `STRIPE_ENTERPRISE_PRICE_YEARLY_AMOUNT`

This release moves their fallbacks in `config/services.php` from 9 / 90 / 29 / 290 to
5 / 50 / 15 / 150, and production is running on the fallback, so the numbers change on deploy with
no spec edit. Display is unaffected, because `PlatformPricing` prefers the admin `settings` row
and that already reads 5 / 50 / 15 / 150. But `RecurringRevenue` (ARR and MRR) and the renewal
emails read `config('services.stripe_platform.*')` directly and deliberately, precisely so that a
marketing change cannot restate revenue already booked. Left unset, revenue reporting re-bases
itself on this deploy instead.

Pin all four, after confirming the amounts against the four Stripe Price objects: nothing in the
app reconciles the two. See P5 in Pre-flight.

#### New in v1.0.130, and correct to leave unset

Listed so the omission reads as a decision. Each has a working default.

| Variable | Default |
|---|---|
| `SCHEDULER_STALE_MINUTES` | `20`, floored at 16 |
| `MARKETING_WALL_CACHE_SECONDS` | `600` |
| `ACTIVATION_NUDGE_BATCH` | `200` |
| `AUDIENCE_ANNOUNCEMENT_BATCH` | `100` schedules per run |
| `AUDIENCE_ANNOUNCEMENT_RECIPIENT_BATCH` | `2000`, the cap that actually bounds outbound mail |
| `AUDIENCE_ANNOUNCEMENT_MIN_HOURS` | `72` |
| `AUDIENCE_MAIL_UNVERIFIED_MAX_RECIPIENTS` | `50` |

#### Nothing to remove

The five `STRIPE_LEGACY_*` variables retired with the price-recognition mechanism are not on the
live spec, so there is nothing to delete. What replaces them is P4's alert.

### Pre-flight

Read-only. Do all of it before touching anything. It is worth the ten minutes because most of
what it catches is invisible from the outside: an unpushed commit or an untracked asset (the
deploy ships `origin/main`, not your disk) and a variable that is set on the app spec but blank.
One row, P4, is deliberately a post-deploy check - the alert that answers it ships in this
release - so read the table once now and revisit P4 as soon as step 2 is `ACTIVE`.

| # | Check | Why it matters |
|---|---|---|
| P1 | **Snapshot the database.** | `2026_08_28_000000_replace_federated_event_url_with_is_online.php` **drops `federated_events.event_url`**. Its own `down()` recreates the column empty: the stored links are not recoverable, which is the point of the change. `2026_09_02_000000_reset_blog_post_updated_at.php` rewrites `updated_at` on ~161 blog rows with a no-op `down()`. Neither is reversible by a deployment rollback. |
| P2 | Watch the step 2 deploy log | **Four** migrations land on `events`, not two. Two are ALTERs: `widen_events_event_url` (varchar 255 to 500, a table rebuild on MySQL 8) and `add_image_variants_to_events` (a JSON column at the end, so INSTANT). The other two WRITE rows, and neither indexes the columns it filters on - so each scans `events` inside the start command's `migrate --force`. `reset_untouched_coupon_discount_types` has a small write set (the columns only exist since 2026-08-21), but the scan is not small. `backfill_events_published_at` stamps every already-public row, and says so in its own docblock, which points back at this row. `federated_events` is separately rebuilt **twice** in one migration: `replace_federated_event_url_with_is_online` adds `is_online` positionally with `->after()`, which forfeits `ALGORITHM=INSTANT`, then drops `event_url`. On large tables, run those four migrations by hand from the console *before* triggering the deploy. |
| P3 | Read the app spec in the DO console | Production config is the app spec, not any `.env`. Confirm `QUEUE_CONNECTION=database`, `APP_URL=https://eventschedule.com`, `IS_HOSTED=true` and `IS_NEXUS=true`; note whether `CACHE_STORE` is set (step 5 sets it); and confirm the web service is **`instance_count: 1`** - more than one container on the `file` cache store means every lock in the app serialises against nothing. Note the active deployment ID while you are there: it is what a rollback targets. |
| P4 | `/admin` tells you, permanently | **The highest-value check in this table, and the one that was missing.** The legacy price recognition mechanism was removed this release, so `PlanPriceUtils` now matches a tier *only* against the four `STRIPE_PRICE_*` IDs on the spec. `AdminAlertService` compares every live subscription's price ID against those four using `PlanPriceUtils` itself, so the alert cannot drift from what the app believes, and `/admin` &rarr; Revenue lists the affected schedules. Anything it flags is a customer whose card is still being charged while `hasActiveEnterpriseSubscription()` returns false, both webhook handlers decline to write and ARR counts them at zero - the cost is spelled out in `PlanPriceUtils::tierFor()`'s docblock. Note the four configured IDs all share a `price_1T3s...` prefix, i.e. one creation batch, so anyone predating it is already stranded. **This is a post-deploy check, unavoidably**: the alert ships in this release, so it cannot report before step 2. That is acceptable because the condition predates the deploy rather than being caused by it - but look at `/admin` as soon as step 2 is `ACTIVE`, because the release also removes the `STRIPE_LEGACY_*` mechanism that used to absorb it. |
| P5 | `/admin` &rarr; Revenue after the deploy | The *defaults* changed from 9/90/29/290 to 5/50/15/150. **The env vars are named `STRIPE_PRICE_MONTHLY_AMOUNT`, `STRIPE_PRICE_YEARLY_AMOUNT`, `STRIPE_ENTERPRISE_PRICE_MONTHLY_AMOUNT` and `STRIPE_ENTERPRISE_PRICE_YEARLY_AMOUNT`** - earlier revisions of this file named `STRIPE_PRO_MONTHLY_AMOUNT`, which exists nowhere in the codebase. But config is only the *second* layer: `PlatformPricing` reads the `settings` row first, so what the site advertises is decided by that row, not by the spec. As of writing production already advertises 5/50/15/150, so the config change is an alignment and the displayed price does not move. Note ARR, MRR and renewal emails deliberately read **config**, never `PlatformPricing` - so those figures *will* restate on deploy. That is a reporting artefact, not lost revenue. |
| P6 | Run `php artisan app:pull-growth --range=last_30_days` on your machine (before the release that added it, `/admin/growth/export?range=last_30_days`) and keep the JSON | **Not `/admin/users`** - its funnel carries only "Visited site". The page-view, docs and pricing counters live in `GrowthExportService::traffic()`, which reaches neither the users funnel nor the growth dashboard, so the JSON export is the only place all four are readable. Record the "Visited site", page-view, docs and pricing funnel numbers. After the Cloudflare rule, origin-side counting stops and the beacon takes over; without a before-number a broken beacon is indistinguishable from normal variance. |
| P7 | Confirm the external cron can be disabled in one click, and record the current `APP_CRON_SECRET` | Re-enabling the cron is the only emergency fallback that does not require fixing the worker. Step 8 says **disable, not delete**. |
| P8 | A green CI run on the pushed commit | The deploy ships `origin/main`, so pushing is what makes your work real - and CI runs against exactly the commit that will deploy. `.github/workflows/test.yml` runs the whole Unit and Feature suite plus the sitemap-manifest check on every push. One thing CI cannot see: an **untracked** file. `git commit -am` silently leaves those behind, and an asset referenced by committed code then deploys as a 404 that nothing local ever notices, because locally the file is on disk. Check `git status` for `??` lines before pushing. There is **no release gate** on `build.yml`. |

#### The three things that need production data

None of them need a command, and none of them are reachable from your machine - the production
database is not exposed to it. They are answered where the data already is:

- **Is any live subscriber on a Stripe price ID config no longer names?** `/admin` now carries a
  permanent alert for this, and Revenue lists the affected schedules under
  *Subscriptions on an Unrecognized Price*. It is checked continuously rather than at deploy
  time, which is the right cadence: the condition is not created by deploying, and this release
  removes the `STRIPE_LEGACY_*` mechanism that used to absorb it.
- **What the site advertises versus what config says.** `/admin` &rarr; Revenue. `PlatformPricing`
  reads the `settings` row first and config second, so the page shows what customers actually
  see.
- **How long the migrations will take.** The step 2 deploy log. `migrate --force` runs in the
  service's start command, so a slow migration surfaces there as a slow deploy rather than as a
  silent risk.

### The runbook

Each step carries its own verification and its own undo. Do not advance past a failed
verification.

| # | Step | Where | Notes |
|---|---|---|---|
| 1 | Create the backups bucket | DO infra | one-time |
| 2 | Deploy `main` | DO deploy | 21 migrations; two irreversible, two more with a no-op `down()` |
| 3 | Backfill the image derivatives | console command | one-time; must precede step 4 |
| 4 | Cloudflare cache rule | Cloudflare dashboard | one-time; the edge cache is inert until this exists |
| 5 | Set `BACKUP_*` and `CACHE_STORE` | DO app spec | one-time; one save, one redeploy |
| 6 | Create the `scheduler` worker, parked | DO console | one-time; runs nothing yet |
| 7 | Go live: switch the run command | DO console | one-time; **timing** |
| 8 | Disable the external cron | external | one-time; **timing**, same hour as 7 |
| 9 | Restate the docs | code | one-time |

Expect four App Platform deployments - step 2 (code), step 5 (env vars), step 6 (the worker
component) and step 7 (`SCHEDULER_EXPECTED_RAIL` plus the run command) - and the image backfill.
Everything up to step 6 can run whenever.

**Steps 7 and 8 carry the main timing constraint**, and it is two rules rather than one (step 5
has one of its own: never between 00:00 and 00:05 UTC):

- **Start step 7 between :02 and :20 past the hour.** The hourly tier has just fired on both
  rails and the next one is forty minutes away.
- **Never start during the 23:00 or 00:00 UTC hours.** This is wider than "avoid midnight", and
  deliberately so: step 8 has to follow step 7 *within the same hour*, so a 23:02 start puts step
  8 on top of the 00:00 daily block - the exact collision the rule exists to prevent.

#### 1. Create the backups bucket - [one-time] [DO infra]

A **new Spaces bucket**, distinct from `DO_SPACES_BUCKET`.

There is no "private" switch anywhere in DO's create flow, because private is the default and is
four settings rather than one. Only the first needs any action:

- **CDN** - on the create page, leave **Content Delivery Network (CDN)** OFF. The one thing here
  you have to actively not do.
- **File Listing** - the bucket's **Settings** tab must read **Restrict File Listing**, which is
  the default. "Enable File Listing" would publish the index of a bucket whose keys are
  `backups/{user_id}/backup-{Y-m-d-His}.zip`.
- **Bucket policy** - a fresh bucket has none. Do not add one.
- **Object ACLs** - private unless uploaded otherwise, and the app forces it anyway: the `backups`
  disk sets `'visibility' => 'private'` (`config/filesystems.php`) and `ProcessBackupExport` passes
  `'private'` a second time at the `put()`, so every archive is PUT with `x-amz-acl: private`.

Then a key pair: **Spaces Object Storage -> Access Keys -> Create Access Key -> Limited access**,
scoped to this bucket only, permission **Read/Write/Delete** (`CleanupBackups` deletes expired
exports, so Read alone strands them). A bucket-scoped key is why this is worth the extra clicks: a
leaked `BACKUP_SPACES_KEY` then cannot reach the images bucket.

Everything in the images bucket is reachable by concatenating the raw storage key onto the public
CDN hostname (`ImageUtils::storedUrl()`, which hardcodes the CDN host), and a backup archive contains every sale, attendee email
and phone number. `BACKUP_SPACES_BUCKET` deliberately has no fallback, and
`tests/Feature/BackupStorageTest.php` fails the build if one is re-added.

*Undo:* delete the bucket. Nothing references it yet.

#### 2. Deploy `main` on its own - [DO deploy]

Console, then Deploy. This runs `migrate --force` (21 migrations) and ships all the code.

**Verify:** the deploy log shows all 21 migrations completing (this is where a slow `events`
rebuild would surface); deployment `ACTIVE`; `/admin/queue` shows no failed-job spike; spot-check
the homepage, a schedule page and checkout; `/admin` shows no new alerts. The per-task list on
`/admin/queue` names every scheduled entry - `SchedulerHealthTest` already fails the build if one
is missing its `->name()`, so this is a spot-check rather than the real gate.

Then verify the edge headers at origin. Cloudflare will still say `BYPASS`, because no rule
exists yet, but the origin half must already be right. `MarketingEdgeCacheTest` pins this same
contract in CI on every push, so a surprise here means the deploy did not land, not that the
contract is wrong:

```
curl -sI https://eventschedule.com/pricing
  -> cache-control: public, max-age=0, s-maxage=600
  -> NO set-cookie for laravel_session or XSRF-TOKEN
curl -sI 'https://eventschedule.com/pricing?lang=fr'
  -> cache-control: no-cache, private, plus a set-cookie
```

*Undo:* console rollback to the deployment ID from P3. Note the two irreversible migrations from
P1: a rollback restores code, not data.

#### 3. Backfill the image derivatives - [one-time] [console command]

Do this **before** the Cloudflare rule, or cached HTML will reference the original flyers for up
to 10 minutes. The homepage poster wall was 18 MB of originals and a 28.7 s mobile LCP; the fix
only pays off once the derivatives exist. `app/Console/Commands/BackfillImageVariants.php`
generates **both** widths (`ImageUtils::VARIANT_WIDTHS = [480, 960]`) and runs **inline**, not via
the queue, so it needs no queue drain. Re-running it picks up where it left off.

```
php artisan images:backfill-variants --upcoming-only      # bounded, fixes the wall first
php artisan images:backfill-variants --limit=500          # then the rest, in batches
```

Batch it: the console session is ephemeral, and image work can push `memory_limit` on a 512 MB
box. Use `--dry-run` first for a count.

Then the schedule images. **The background goes first**: a custom background is what a phone
paints as the schedule page's LCP image, and it was served as the owner's original upload (a
1.1 MB JPEG behind the 11.2 s lab LCP). These build the 960 and 1920 WebP derivatives
(`ImageUtils::BANNER_VARIANT_WIDTHS`) of the uploaded backgrounds and headers, then the 480 and 960
of the profile photos, which have never been backfilled:

```
php artisan images:backfill-variants --roles --slot=background
php artisan images:backfill-variants --roles --slot=header
php artisan images:backfill-variants --roles                # profile photos (--slot=profile)
```

Every run above also records each original's pixel size (`src`), which is what lets the pages
declare an image's width and height and `og:image:width` describe a file on the CDN. Last, fill
that in for rows whose derivatives were built before it was recorded. `--dimensions` generates
nothing and reads only the first 256 KB of each original, so these are quick:

```
php artisan images:backfill-variants --dimensions
php artisan images:backfill-variants --roles --slot=all --dimensions
```

Then flag the animated originals. GD decodes only the first frame of an animated GIF, so every
derivative of one is a still picture (an animated WebP it cannot decode at all, so that one has no
derivatives). Cards, the homepage wall and avatars keep those stills, while the event page's flyer,
the banner header and the background show the original, which moves, but only on a row that
records `"animated": true`. The flyer and profile-photo derivatives already
built in production predate that flag, and a plain run never selects those rows again because every
width is there. `--animated` re-checks every flyer, or with `--roles` every schedule image, stored
as a `.gif` or `.webp`, whatever its row records: it rebuilds the row and records the flag, or drops
it for one that does not move. Its summary adds an `Animated:` count.

```
php artisan images:backfill-variants --animated
php artisan images:backfill-variants --roles --slot=all --animated
```

A GIF stored under another extension, or an animated PNG, is not selected; the generation job
flags it the next time it is uploaded.

The run ends with a per-reason tally (`Skipped by reason - too_large: 3, missing: 1`), and a
`too_large` line names the source size, e.g. `skipped: too_large (3508x3508, 12.3MP)`. That is the
only account of what a run refused: nothing else reads the recorded `skipped` values back out.

`too_large` no longer means a flat 12 MP refusal. `ImageUtils::canDecodePixels()` budgets the
decode against real memory and raises `memory_limit` for it, then re-reads `ini_get()` to confirm
the raise was not silently blocked - App Platform can pin the limit with `php_admin_value`.
`ImageUtils::IMAGE_MEMORY_CEILING_BYTES` (384 MB, against 512 MB containers) caps what one decode
may cost **whether or not a raise is needed**, so a host with a large or absent `memory_limit` gets
the same answer as a constrained one. Anything past `IMAGE_MAX_PIXELS_CEILING` (64 MP) is refused
outright, as is a header whose dimensions overflow PHP's integer range.

The raise is put back after each image. PHP refuses to lower `memory_limit` below what a process is
currently holding, so in the rare case where usage has not come back down the raise persists
instead - never a fatal, but not a guarantee either.

**Flyers skipped by an earlier run need `--retry-skipped`**: a recorded `too_large` is
deterministic, so a plain run filters those rows out. One pass with the flag reconsiders them
against the new budget:

```
php artisan images:backfill-variants --retry-skipped --upcoming-only --limit=500
```

**This must run on a build that already carries the `do_spaces` `CacheControl` option**
(`config/filesystems.php`). Object metadata is written once, at PutObject time, so every derivative
this command creates inherits whatever the deployed config says. Backfill on an older build and all
2 x N thumbnails are stamped with the DO Spaces CDN default of `max-age=3600` for as long as they
exist - re-stamping them afterwards means a bucket-wide copy-in-place, not a config edit. Step 2
deploys `main`, so this is satisfied by default; it only bites if the backfill is run against a
container that predates the config.

**Verify:** homepage wall images come back as `.webp` derivatives rather than originals. Allow up
to 10 minutes - the wall query is cached (`config('marketing.wall_cache_seconds')`) and recording
a variant deliberately does *not* bust that cache, so the switch is not instant. A schedule with a
custom background serves `..._w960.webp` in its `<link rel="preload" as="image">` and the mobile
banner, and `..._w1920.webp` in the desktop background CSS. An event with an animated GIF flyer
shows the `.gif` itself, with no `srcset`, on its own page, and a `_w480.webp` still on the wall.

*Undo:* none needed; a missing variant falls back to the original.

#### 4. Cloudflare Cache Rule - [one-time] [Cloudflare dashboard]

Rules, then Cache Rules, then Create rule. Name `Marketing HTML edge cache`. Confirm the page
header reads **Cache Rules** and not **Cache Response Rules**, which is a different and newer
phase matching *response* fields, where `http.cookie` does not exist.

Click **Edit expression** and paste the following as ONE line.
[`CACHING.md`](CACHING.md) explains the reasoning behind every clause if you need to change one:

```
http.host eq "eventschedule.com" and not starts_with(http.request.uri.path, "/admin") and not starts_with(http.request.uri.path, "/api") and not starts_with(http.request.uri.path, "/sitemap") and not starts_with(http.request.uri.path, "/login") and not starts_with(http.request.uri.path, "/sign_up") and not (http.cookie contains "laravel_session") and not (http.cookie contains "remember_")
```

**If Deploy and Save as Draft both do nothing** - no message anywhere on the page, and clearing
the expression makes them work again - that is the editor refusing to parse the expression. It
disables Deploy instead of printing an error, so there is no message to find, and nothing about
the rule's *meaning* is wrong, so there is nothing to debug in the clauses. Paste the single line
above exactly as it stands rather than a version wrapped across indented lines (which is how this
file used to carry it), and confirm the page is Cache Rules rather than Cache Response Rules. If
it still refuses, go to the API below, which prints the parse error verbatim.

Then: Cache eligibility **Eligible for cache**; Edge TTL **Use cache-control header if present,
use default Cloudflare caching behavior if not** (this is what makes `s-maxage=600` the TTL rather
than a dashboard number, and it takes no number of its own - the adjacent item that does, **Ignore
cache-control header and use this TTL**, is both wrong here and unsatisfiable on a Free plan,
whose floor is 7200 s); Browser TTL **Respect origin TTL**; Serve stale content **on**.

Serve stale belongs on this rule rather than on the zone-wide Caching, Configuration toggle, which
is what earlier revisions of this step said: setting it here scopes it to marketing HTML and
leaves the rest of the zone alone. The origin deliberately omits `stale-while-revalidate` because
Firefox and Safari honour it in the *browser* cache and would paint the anonymous copy to a
freshly signed-in user; serve-stale belongs to the shared cache only.

**Blocked on a Free plan, and the blocker is `http.cookie`.** Measured on this zone on
2026-09-06: a cache rule whose expression is nothing but `http.cookie contains "laravel_session"`
is refused, while the same expression minus the two cookie clauses saves at once. The dashboard
refuses it by disabling Deploy rather than by saying so. Cloudflare's docs claim otherwise, so
test that one clause first on any new zone or plan rather than believing the field list. The
clauses cannot simply be dropped: on a cache HIT the origin is never consulted, so its
`no-cache, private` for a signed-in request never applies, and every signed-in visitor would get
the guest header. [`CACHING.md`](CACHING.md) has the full reasoning and the options.

Everything else the rule needs is fine on Free: 10 cache rules, `http.host`,
`http.request.uri.path`, `starts_with()`, cache eligibility, Edge TTL, Browser TTL and serve
stale. The one Free limit that bears on the rule itself is the 2-hour minimum Edge Cache TTL, and
it applies to a TTL *chosen in the dashboard*, which this rule never sets. The verification below
measures whether `s-maxage=600` really survives it.

If the dashboard keeps refusing, create the rule over the API instead: it prints the parse error
the dashboard swallows, and it is the reproducible form. The token scope, the zone lookup, the
`rule.json` body and the warning about PUT replacing the whole ruleset are all in
[`CACHING.md`](CACHING.md).

Both cookie clauses are mandatory. Remember-me ships **checked by default** on the login form, so
a remembered visitor with a lapsed 2-hour session sends `remember_*` and no `laravel_session`,
which is the common case rather than the exotic one. Confirmed against production: the cookie
really is named `laravel_session` (`config('session.cookie')`), so the expression is correct as
written. It breaks *silently* if `APP_NAME` or `SESSION_COOKIE` ever changes, and every signed-in
visitor would then be served the anonymous copy.

**Verify:** the curls below. Three things are easy to miss by eye, so check them deliberately:
that no cacheable page sends a `Vary` on `Cookie` (which would give every visitor a private cache
entry, since the `utm_*` cookies are encrypted and differ per visitor), and that no apex 200
lacks a `Cache-Control` header at all - the rule's Edge TTL is "use cache-control if present,
**use default otherwise**", so a header-less response becomes newly cacheable at the zone
default. Third, that the edge TTL really is 600 s: request a cached page repeatedly and watch the
`age` response header. If it climbs past 600 while `cf-cache-status` stays `HIT`, the origin
`s-maxage` is being floored to the plan's 2-hour minimum, and both the undo below and
`CACHING.md`'s "up to 10 minutes past a deploy" are 2 hours instead.

```
curl -sI https://eventschedule.com/pricing           # cf-cache-status MISS, then HIT on repeat
curl -sI 'https://eventschedule.com/pricing?lang=fr' # stays private, cf-cache-status BYPASS
curl -sI -X POST https://eventschedule.com/marketing/visit
curl -sI https://eventschedule.com/docs/search-index.json
  -> no set-cookie on either. One laravel_session on those takes the visitor off the edge for
     the rest of their session, which is the failure the stateless-route handling exists to stop.
```

The homepage headline A/B test (`App\Services\Marketing\HeroExperiment`) beacons to its own route, so check
it the same way: `curl -sI -X POST https://eventschedule.com/marketing/hero` must carry no
`set-cookie` (a 422 is expected with no body). Within a day, the "Homepage headline test" card
on `/admin/growth` should show visitors for every variant.

Then **sign in and click around the marketing pages in a real browser**. A signed-in visitor must
never see the guest header. This is the one failure mode no code can defend against.

*Undo:* disable the rule, then purge the zone (Caching, Configuration, Purge Everything).

**Optional and separate: the `www` to apex redirect.** `http://www.eventschedule.com/...`
currently takes two hops - `http` to `https://www.`, then `www.` to the apex. One Cloudflare
redirect rule collapses it to a single 301. Rules, then Redirect Rules, then Create rule.

Match: `(http.host eq "www.eventschedule.com")`. Then, as a Dynamic redirect:

- Expression: `concat("https://eventschedule.com", http.request.uri.path)`
- Status: `301`
- Preserve query string: on

It has to sit ahead of whatever performs the `www` to apex redirect today, and it needs the HTTP
(port 80) scheme included - that inclusion is what removes the extra hop.

#### 5. Set `BACKUP_*` and `CACHE_STORE` - [one-time] [DO app spec, one save]

App-level environment variables, saved together so they cost one redeploy:

- `BACKUP_DISK_DRIVER=s3`
- `BACKUP_SPACES_KEY` / `SECRET` / `REGION` / `ENDPOINT` / `BUCKET`, pointing at the step-1 bucket
- `CACHE_STORE=database`, scope **RUN_AND_BUILD_TIME**

**The endpoint is the region's, not the bucket's.** The Spaces console shows each bucket's origin
endpoint as `https://{bucket}.{region}.digitaloceanspaces.com`, and that is the wrong value here:
the SDK addresses the disk virtual-hosted style and prepends the bucket itself, so the console's
value arrives as `{bucket}.{bucket}.{region}.digitaloceanspaces.com`. DO's wildcard certificate
covers exactly one label, so every export dies in the TLS handshake with `cURL error 60` without
reaching the bucket - which is what the first export after the v1.0.130 deploy did. Set
`https://{region}.digitaloceanspaces.com`. `config/filesystems.php` now strips a leading bucket
label, so both forms work and this cannot break an install again, but the spec should still read
true.

**Type `database` carefully.** `config/cache.php` reads `env('CACHE_STORE', 'file')`, and a second
argument never fires for a present-but-EMPTY value - so a blank entry is not a fallback to `file`,
it is `''` reaching `CacheManager::resolve()` and throwing `Cache store [] is not defined` on the
first cache read anywhere in the app. That is a site-wide 500, and `/up` is what catches it:
the health listener writes and reads back a cache value, so a store that resolves but does not
work fails there rather than on a customer's page.

`CACHE_STORE` is the hard prerequisite for a second container. On the `file` default each
container has its own `storage/framework/cache/data`, so nothing serialises across them: every
scheduler `withoutOverlapping()` mutex, the seven named cross-rail locks (`translate_data_lock`,
`app_translate_lock`, `app_charge_installments_lock`, `retry_failed_jobs_lock` and the three
`*-sync-command` locks), `DigitalOceanService`'s `do_app_spec` lock (a **data-loss path on
customer custom domains**: two concurrent syncs each build from the same snapshot, and the second
PUT drops the first's domain), every `throttle:` rate limiter, and the `custom_domain:{host}`
invalidation the worker performs but the web container would never see. On `file` the
`scheduler_stalled` alert also fires permanently on a healthy install, because the heartbeat is
written where the reader cannot see it. No migration is needed; `cache` and `cache_locks` already
exist.

**Expect one extra pass of the hourly and daily blocks** in the minute after the save. Flipping
the store empties the effective cache, and `translateData()`'s `td_hourly`, `td_daily` and
`notified_pending_today` keys *are* its idempotency markers. That re-run is safe, because the
destructive commands all carry their own database watermarks (`GenerateDailyBlogPost` skips if a
post exists today, `SendSubscriptionReminders` gates on `*_reminder_sent_at`,
`NotifyRequestChanges` on `last_notified_*_count`). Still, **do not do this between 00:00 and
00:05 UTC**, where it would land on top of the day's genuine daily pass and read as a fault.

**Verify:** `curl -sI https://eventschedule.com/up` returns 200 - it round-trips the cache
store, so it fails if the new value is unusable. Then the backup round-trip: full export, emailed link, download, import into a throwaway schedule, and
finally confirm the object is **not** readable at its Spaces origin URL.

**Repeat that round-trip after step 7**, and treat this one as provisional until you have. The
failure it is guarding against is invisible from here: with `BACKUP_DISK_DRIVER` unset the export
writes to whichever container drained the queue, the job is marked complete, the user is emailed a
working-looking link, and the download 404s from the web container with nothing logged
(`BackupController::download()`). While one container does both, that cannot happen. Step 7 moves
the queue to the worker, which is exactly when it can.

*Undo:* delete the variables. Safe only while one container exists, which means through step 6,
where the worker is parked on `sleep infinity` and runs nothing. From step 7 onward this is
effectively one-way: removing it re-introduces the double-charge and double-translate hazard.

#### 6. Create the `scheduler` worker, parked - [one-time] [DO console]

Create, then Create Component, then **Worker**.

| Field | Value |
|---|---|
| Name | `scheduler` |
| Source | same repo, branch `main`, dir `/` |
| Autodeploy | **off** (the service has it off; a push deploys the whole app) |
| Build command | **identical to the service's** |
| Run command | `sleep infinity` for now |
| Instance | `apps-s-1vcpu-0.5gb`, count 1 (DigitalOcean refuses count above 1 on this slug, so "never two schedulers" is platform-enforced) |
| Component env | `LOG_CHANNEL=stderr`, `SCHEDULER_RAIL=worker` |
| Alert | `RESTART_COUNT > 3` over 5 minutes |

**Do NOT set `SCHEDULER_EXPECTED_RAIL` yet.** It belongs at the start of step 7, and setting it
here is an ordering mistake earlier revisions of this file made. `SchedulerHealth::isStalled()`
treats an expected rail that has never been seen as stalled - correctly, since a worker that has
never ticked is not healthy - and a worker parked on `sleep infinity` writes no heartbeat key at
all. So saving it here turns the `/admin` banner, the nav badge and the `/admin/queue` card red
for the entire gap between step 6 and step 7, and while `scheduler_stalled` is red
`AdminAlertService` **suppresses the queue-backlog row**, so a genuine backlog would be invisible
at the same time.

Do **not** copy other secrets to component scope, since they are inherited. Do **not** add
`migrate --force`, because components deploy simultaneously and the service already migrates. Do
**not** run `optimize`.

`SCHEDULER_EXPECTED_RAIL` is the one that matters, and it is the only one that is **app-level**
rather than component scope - the *web* container is what reads it, so a component-scoped copy is
the same as not setting it. Without it, `SchedulerHealth::isStalled()` falls back to the aggregate
heartbeat key that the HTTP rail also writes, so a dead worker would be completely invisible. It
must match the worker's `SCHEDULER_RAIL` **exactly**; a mismatch is a permanent false red on
`/admin`, indistinguishable from a genuinely dead worker.

**Verify:** builds, stays `ACTIVE`, no restart loop, and the app total goes from $5/mo to
$10/mo (the worker's own slug is $5/mo). `php -m | grep pcntl` on
the worker (without it no queued job ever times out, and a hung one blocks its tick indefinitely).
`/admin` should still be clear at this point - if it is red, `SCHEDULER_EXPECTED_RAIL` was set too
early.

*Undo:* delete the component. It runs nothing, so nothing else is affected.

#### 7. Go live: switch the run command - [one-time] [DO console]

**Timing: start between :02 and :20 past the hour, and not during the 23:00 or 00:00 UTC hours.**
Just after the hour means the hourly tier has just fired on both rails and the daily tasks are
nowhere near due. Avoiding midnight is not merely prudent: `translateData()` claims `td_daily`
with `endOfDay()`, so the HTTP rail runs its whole daily block on the first tick after midnight
UTC, the same minute the worker's twelve `daily()` tasks are scheduled for. Overlapping there
means running the daily block twice, together. The 23:00 hour is excluded for the same reason:
step 8 follows within the hour, so a 23:02 start lands it on that block.

First set the **app-level** env var deferred from step 6:

- `SCHEDULER_EXPECTED_RAIL=worker` (app level, not component scope)

Then set the run command to two lines:

```
php artisan translations:publish --no-prune || true
php artisan schedule:work
```

Line 1 exists because `storage/` comes from the image on every deploy and override files are not
in git; without it the worker sends every notification in base strings until the daily task next
runs at 00:00 UTC. `|| true` keeps a database blip at boot from stopping the scheduler starting.

**Verify:** worker logs show a `Running [...] DONE` line per due task each minute, and
`/admin/queue` reports the heartbeat fresh on the `worker` rail with no task in a `failed`,
`overdue` or `never_finished` state. The Runtime cell on that card also names the container
actually completing tasks - `gethostname()`, which on App Platform is the instance - which is
the direct evidence that the worker rather than the cron is doing the work. (The per-task rows
carry the same value, but only as a hover tooltip, so it is unreadable on a phone.)

*Undo:* set the run command back to `sleep infinity`.

#### 8. Disable the external cron - [one-time] [external, within the same hour as step 7]

**Disable, do not delete.** Re-enabling must be one click.

While both rails are live, the scheduler's `withoutOverlapping()` mutexes and `translateData()`'s
`td_*` keys are **different keys**, so a command can fire once on each rail. Most are idempotent
thanks to row-level watermarks, but `app:send-subscription-reminders`, the three `app:notify-*`
commands and both AI blog generators would duplicate mail, spend and posts. Only six commands
carry an explicit cross-rail lock: `app:translate`, `app:charge-installments`,
`app:retry-failed-jobs` and the three calendar syncs. Keep the overlap to minutes.

**Verify:** `/admin/queue` - the Scheduler card fresh and listing the `worker` rail, no failed
jobs, and no queue backlog. It measures the backlog from `available_at` rather than `created_at`,
so a delayed dispatch does not read as one. `/admin` should carry no new alerts.

*Undo:* re-enable the cron and park the worker. A few duplicate emails beats a stopped scheduler.

#### 9. Restate the docs - [one-time] [code]

Once verified, turn the two "still to do" claims into fact:

- `CLAUDE.md`, the paragraph saying `CACHE_STORE` "is currently unset there ... restate it as fact
  once done".
- [`DIGITALOCEAN_WORKER.md`](DIGITALOCEAN_WORKER.md), section 2 prerequisites and the section 4
  cutover table, annotated as applied.

### Verification after the cutover

Nothing here is a command. Two pages and one browser check:

- **`/admin`** - no new alerts. This is where the subscription, queue and scheduler rows live.
- **`/admin/queue`** - Scheduler card fresh and listing the `worker` rail once step 7 is done,
  no failed jobs, no backlog, and no task in a `failed`, `overdue` or `never_finished` state.

Then the things a page cannot tell you:

- **Signed in, in a real browser: marketing pages render the signed-in header every time.** This
  is the one failure mode no response header can defend against - the origin refuses to *mark* a
  signed-in visitor's page public, but nothing in a response stops a shared cache *serving* them
  one it stored earlier for somebody else. Only the Cloudflare cookie-bypass rule does that.
- `cf-cache-status: MISS` then `HIT` on a second `curl -sI https://eventschedule.com/pricing`.
  A cold edge legitimately MISSes once, so it is the second call that means anything.
- Worker logs showing `Running [...] DONE` lines each minute.
- Backup export, download and import round-trip works, and the object is not public at its origin
  URL. Re-do this **after** step 7, not only after step 5.
- `/admin/users` funnel numbers sit in the same range as the P6 baseline. A sharp drop means the
  beacon is not firing: check the browser console for a CSP violation, and `marketing.visit` for
  429s - CSRF is excluded on that route (`routes/web.php:1043`), so a 419 cannot happen and
  looking for one wastes the search. A sharp rise means double counting.
- New sign-ups still carry non-null `utm_source`, `landing_page` and `referrer_url` at roughly the
  prior rate. That is the `es_attribution` cookie path.

**A deploy leaves cached marketing HTML up to 10 minutes stale, plus whatever serve-stale allows.**
For an urgent marketing fix, purge the zone after the deploy finishes. Automating a zone purge
from the release flow is a known un-wired follow-up.

### If something goes wrong

#### "Scheduled tasks are not running"

Expect this alert **between step 6 and step 7** - it is not a fault there. `SchedulerHealth::isStalled()`
treats an expected rail that has never been seen as stalled, and a worker parked on
`sleep infinity` writes no heartbeat, so the banner goes red the moment `SCHEDULER_EXPECTED_RAIL`
is saved and stays red until `schedule:work` starts. That is the one window where it means
nothing.

Everywhere else it is real, and it matters more than it looks: the alert shows on the admin
dashboard, the admin nav and the Scheduler card on `/admin/queue`, and it means nothing is
draining the queue either - no email, no calendar sync, no installment charges. Both rails stamp
`scheduler.last_run_at` on every tick, even on minutes when nothing was due, so the key going
stale means the scheduler stopped rather than that nothing happened to be scheduled.

Check in this order, and start on `/admin/queue` - the Scheduler card answers the first two
without leaving the page:

1. **Read the Runtime cell.** It names the cache store, whether that store is shared between
   containers, and the container actually completing tasks. If the store is not shared *and*
   tasks are still completing, the card says so outright: the worker is alive and its heartbeat
   is simply unreadable from the web container. That is the most likely false positive, and it
   used to be indistinguishable from a dead worker.
2. **Read the Rails cell.** The rail named in `SCHEDULER_EXPECTED_RAIL` is always listed, and
   shows *never seen* if it has yet to write a heartbeat - which is what a worker that failed to
   build or is crash-looping looks like. Restart the component from the console.
3. **Was the external cron throttled out?** Both cron endpoints carry their own rate-limit
   bucket, and a 429 stops the HTTP rail without any error reaching the app.
4. **Worker logs, then the per-task list on `/admin/queue`**, which names the individual task
   rather than just reporting that something is wrong.

#### Emergency fallback to the HTTP cron

The one recovery path that does not require fixing the worker. Restore `APP_CRON_SECRET` to a
known value and re-enable the external cron against `GET /translate_data?secret=...` once a
minute. `translateData()` runs the same list of tasks (`routes/tasks.php`), so nothing is lost while the
worker is dealt with - which is exactly why step 8 says **disable** the cron rather than delete
it, and why rotating that secret is deferred until after a week's soak.

If both rails end up live for more than a few minutes, re-read step 8: most commands are
idempotent through row-level watermarks, but the subscription reminders, the three `app:notify-*`
commands and both blog generators will duplicate mail and spend.

#### Restarting the worker

Console, the `scheduler` component, Actions, Restart. A deploy does the same thing.

`schedule:work` installs no SIGTERM handler, so a restart can hard-kill an in-flight
`schedule:run`. Every long-running command's lock is TTL-backstopped for exactly this, so the
worst case is one skipped run - but it is a reason to avoid restarting at the top of an hour if
you have the choice.

#### Where to look

The worker's **runtime log in the App Platform console** is the real log. `schedule:work` streams
each `schedule:run` subprocess's output there, so a healthy worker shows a `Running [...] DONE`
line per due task per minute, and `LOG_CHANNEL=stderr` puts every `Log::` call there too.

**Ignore `storage/logs/scheduler.log`** - and `storage/logs/sub-audience-blog.log`, which the
same reasoning covers. The `appendOutputTo()` calls throughout `routes/console.php` never write
either: that option is only honoured for process-backed scheduled events, and every entry there
is a `CallbackEvent` (mostly closures, one invokable object). Neither file has ever existed.

One thing the log will not tell you: **a task skipped because its `withoutOverlapping()` mutex
was held prints nothing at all.** The mutex registers a `->skip()` filter that is evaluated
before the `Running [...]` line, so a wedged task is indistinguishable from one that was not due.
The per-task list on `/admin/queue` is the only place it shows, and it ages from the last
*completion* rather than the last start.

### Watch for a week

- **Worker memory.** `app:send-graphic-emails` can raise `memory_limit` toward 512 MB, the whole
  box.
- **A queued job overrunning its timeout takes the whole minute's schedule with it.** `queue:work`
  runs inside `schedule:run` and SIGKILLs itself on timeout, so the tick dies, nothing else due
  that minute runs, and no heartbeat is stamped. Not new, since the HTTP rail behaved identically,
  but it is the strongest argument for a resident `queue:work`.
- Twelve `daily()` tasks fire together at 00:00 UTC, sequentially, in one container.
- **A price or copy change made at `/admin/settings` is not visible on `/pricing`** for up to ten
  minutes plus serve-stale, and there is no purge hook on a settings save the way there is a
  manual one on a deploy. Purge the zone after changing an advertised price.
- **Flyer variant generation now shares the worker's memory.** `GenerateEventImageVariants` is
  drained by the `process-queue` entry inside `schedule:run` and decodes through GD on the 0.5 GB
  box - the second consumer to watch alongside `app:send-graphic-emails`. It no longer stops at a
  flat 12 MP: `ImageUtils::canDecodePixels()` raises `memory_limit` per image up to
  `IMAGE_MEMORY_CEILING_BYTES` (384 MB) and puts it back afterwards, so the worst case for one
  job is higher than it was, deliberately bounded, and still below the container. If App Platform
  pins `memory_limit`, the raise is detected as blocked and the image is skipped rather than
  risking the allocation.
- **Automatic new-event announcements are live.** `announce_new_events` defaults to true and
  `role_subscribers` starts empty, so day one is quiet by construction; a real audience appears
  as guests tick the checkout opt-in. Two separate silences to watch, often confused:
  `Log::warning('Event announcement blocked')` fires only from the **trust** gate
  (`Role::canSendAudienceMail()` - an unverified owner on the shared platform mailer with more
  than 50 recipients), and it stamps the watermark deliberately. A schedule inside its own **24h
  SMTP failure window** never reaches that warning - `canSendAudienceMail()` returns true as soon
  as the schedule has its own SMTP - and instead fails silently inside
  `RoleMailerService::sendForRole()`, which returns false and logs nothing. Both skip the digest
  rather than retrying it, because `claimWindow()` has already advanced
  `roles.last_announced_at`.
- **`app:cleanup-backups` no longer collects abandoned import uploads.** Import archives live on
  the *web* container's local disk - they have to, because `ZipArchive` needs a real filesystem
  path - so the sweep now runs somewhere it cannot see them. That disk is ephemeral, so a deploy
  clears them; between deploys they accumulate. Moving import uploads to shared storage is the
  real fix and is a follow-up.
- **`app:update-geoip` now refreshes a file nothing reads.** It writes `database_path('geoip')` on
  the worker; `GeoIpService` reads it during web requests on the service. Country analytics keep
  working from the copy committed to git - they are just no longer refreshed. Note this was only
  ever intermittently useful, since that path is inside the source tree and every deploy restores
  the committed copy.
- **Ticket-panel visibility widened on deploy.** `User::canViewEventData()` replaced an owner-only
  check, so every team admin on an attached non-curator schedule can now see ticket prices,
  payment configuration and sales for that schedule's events. Intended, but it is a data-visibility
  change that takes effect the moment the code ships.

## Selfhost release

Cutting a GitHub release for selfhosters is deliberately **not** part of a hosted deploy. Do it
after the hosted soak of the version it carries.

- **The version bump.** Make the "Update version" commit (`config/self-update.php` and
  `.github/workflows/build.yml`) if it is not already there.
- **Release notes.** Write them by the process in `CLAUDE.md`.
- **Publish from a commit CI has passed.** `build.yml` is `workflow_dispatch` only and has no
  `needs:` on the test workflow, so publishing does not re-run the suite.
- **Read the version's migrations as a selfhoster would meet them.**
  `AppUpdateService::performUpdate()` runs `migrate --force` **inline in the web request** on each
  install, on whatever MySQL the operator runs. v1.0.130's 21 included the irreversible
  `federated_events.event_url` drop.
- **Per-version selfhost notes:**
  - v1.0.133 [SEO round 3](#seo-round-3-and-its-fixes) has its own.
  - v1.0.132 [Federation onboarding](#federation-onboarding) ties
    `FederatedInstance::ONE_CLICK_LISTING_VERSION` to the published version.

## Deferred

Left over from the v1.0.130 cutover:

- Rotating `APP_CRON_SECRET`. Set a new value on the app spec and confirm
  `GET /translate_data?secret=<old>` returns 403; the undo is restoring the previous secret. It
  belongs after a week's soak, so keep the old value until then - the cron fallback above is the
  only recovery path that does not involve fixing the worker, and rotating the secret disarms it.
- Adding `php artisan translations:publish --no-prune || true` to the *web* service's run command.
  Same gap, predates this change, and it edits the live service spec.
- The resident `queue:work` supervisor. It would also require taking `process-queue` off the
  scheduler while keeping it on the HTTP rail, which `routes/tasks.php` has no word for: it can
  leave a task off the HTTP rail (`http` => false), not off the scheduler.
- Automated zone purge on deploy; moving backup *import* uploads to shared storage so
  `app:cleanup-backups` can see them again; staggering the 00:00 UTC daily block with
  `->dailyAt()`.
