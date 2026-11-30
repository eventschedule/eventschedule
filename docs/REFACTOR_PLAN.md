# Event Schedule Refactoring Playbook

**Audience:** a Claude session executing one step per session.
**Prime directive:** after every step, the app behaves EXACTLY as it did before - bug-for-bug. This campaign changes structure, never behavior.
**Refreshed 2026-11-28** against the tree at `282c6b370` (the July survey, around `e4cae0d9`, is kept below where it still holds; Appendix F lists what changed). Line numbers are anchors, not truth - always re-locate code by symbol name and content before cutting. If the tree contradicts this document, trust the tree, note it in the Campaign Log (Appendix E), and proceed conservatively.

---

## 0. Where we are going

### 0.1 The target, derived from what the app does

We know what the app must do: `docs/FEATURES.md` (every feature by plan), the user guide (`resources/views/marketing/docs/*`, `config/docs.php`), the ~127 invariant bullets in CLAUDE.md and ~9,100 test methods. So the target shape is read off the spec, not off generic Laravel advice.

Most of CLAUDE.md's invariants already have a named class that holds the rule (`AccountBlockService`, `Blocklist`, `SpamWatch`, `ScheduleRealtime`, `ScheduleActivity`, `RequestNotifier`, `CustomFieldDisplay`, `TicketPresets`, `GeocodingService`, `PlaceLookupService`, `VenueMap`, `NewsletterTheme`, `BlogGate`). The ones that do not live inside god methods:

| Invariant (CLAUDE.md) | Where it lives today | Target home |
|---|---|---|
| What a schedule save may change | `App\Services\Schedules\ScheduleSaveGuard::apply()` (S2.2) | done |
| A stored mail password belongs to its server | `ScheduleSaveGuard::mailServerMovedWithoutPassword()` (S2.2) | done |
| What an event save may change, who owns it, presets | `EventRepo::saveEvent()` 870-3017 (2,147 lines) | `App\Actions\Events\Save\*` steps behind the `saveEvent()` facade |
| What an API update carries over | `App\Services\Events\Api\ExternalIds` (S1.4); the carry-over itself is the save's `App\Actions\Events\Save\KeepUnsent` since S2.10 | done |
| The date a sale is for | `App\Services\Ticketing\SaleDate::assertIsTheEvents()` (S1.2) | done |
| Which admin tab a member may open | `App\Services\Schedules\ScheduleAdminTabs::mayOpen()` (S2.4) | done |

**The target in one sentence: every business rule has a named class of its own, and thin controllers sit around those classes.**

### 0.1a The end state: the architecture first, the sizes second (owner, 2026-11-29: "make sure the end state after refactoring is excellent"; "I care more about having good app architecture than function/file lengths"; "I guess both are important")

A verbatim move makes code safe to change; it gives the app neither an architecture nor short methods. The campaign is finished when both hold: the shape in A1-A7, and the sizes in A9. The architecture leads, because short code in the wrong layer is still wrong; the sizes follow from it and keep it honest, because a 300-line method or a 4,000-line controller is where the next rule gets buried.

| | The architecture | What it means here | 2026-11-29 |
|---|---|---|---|
| A1 | **Layers, and dependencies point one way.** HTTP (routes, controllers, FormRequests, API controllers) calls Actions; Actions call rule classes, domain services and models; models know nothing above them. | A controller authorises, turns the request into an input, calls one Action and shapes the response. Nothing below a controller reads `request()` or `session()`, builds a redirect or a JSON response, or flashes a message. | not yet: `saveEvent()`, `ScheduleSaveGuard` and `RegisterUser` read the request or session they were moved with (the web checkout's no longer do: Stage 4, `Actions\Ticketing\CheckOut`) |
| A2 | **One use case, one entry point.** Each thing the app does (save a schedule, save an event, check out, register, refund, import) is one Action, and every door calls it: the web form, the API, imports, feeds, the scheduler, the MCP/chat tools. | T12. The API never pretends to be a form, never keeps a second version of a save, never builds a row the web path builds differently. | not yet: the API's event save is form-shaped (`CarryOver`), its schedule update and its sale are its own |
| A3 | **Inputs are explicit.** An Action takes an input object each door builds, in which an absent field means "leave it alone"; validation and authorisation stay at the door that knows the caller. | No Action takes a `Request`; the form's markers (`*_submitted`) become fields of the input, which is what lets the API send only what it changes. | not yet (T3 allows a `Request` for `fill()`-shaped saves until this lands) |
| A4 | **Every rule has a named home.** Each CLAUDE.md invariant lives in a class built for that rule, tested directly, and its bullet names the class. | T4; the table in 0.1. | 5 of 6 table rows |
| A5 | **Domains are folders.** Schedules, Events, Ticketing, Accounts, Admin, Integrations, Marketing; a class is found by what it is about. | `App\Actions\<Domain>`, `App\Services\<Domain>`; the ~120 flat service files are filed. | partly |
| A6 | **Reads are separate from writes.** Pages and the API read through query classes and page view-models; no read lives in a save, no save in a page. | T6, T9; `EventRepo` goes (S3.1). | not yet |
| A7 | **Side effects are explicit.** Mail, webhooks, calendar sync and translation are dispatched from the Action that caused them (events or jobs), never from a controller or a model hook nobody sees. | P16 (boot closures to observers) becomes part of this. | partly |
| A8 | **The guards stay.** Route surface, HTML snapshots, QueryGuard, the characterization tests, PHPStan (level 5 with Larastan is still the owner's decision), every planted break caught or explained. | | holding |
| A9 | **Sizes.** No method under `app/Http`, `app/Repos`, `app/Actions`, `app/Services`, `app/View` over 150 lines, so `tests/size-baseline.php` is empty; no controller file over 800 lines and no public controller method over 60 (T2), held by a file and public-method budget added to `CodeSizeBudgetTest` when Stage 2 ends. | Shaping a method into named steps is done inside the layer A1 gives it, never by splitting it across layers to pass a number. | 101 baseline entries; `RoleController` ~10k, `EventController` 5.7k, `SaleAdminController` 1.3k and `TicketCheckoutController` 1.0k (TicketController's 3.3k, split in S2.9) |

**Stage 4 - from moved to the architecture.** After each domain's verbatim moves (Stage 1 and 2), one shaping pass per domain, in this order: give each use case its Action and an explicit input (A2, A3); move the request, session and response handling the verbatim moves carried along back up to the door (A1); turn each static helper group into its Action or rule class (A4); move reads to query classes (A6); split what is still over A9's sizes into named steps inside its own layer; then delete what the API no longer needs. Each pass is its own commit with the same proof as a move (3.9: characterization and plants first, byte-identical HTML, route surface). A pass that would change what a door does (the API above all) is not a shaping pass: it goes to the owner as a decision, as S2.10 does.

### 0.1b The road from here, and why not a rewrite (owner, 2026-11-30: "if we keep refactoring for months how good can we get the code? do we need to start from scratch")

**No rewrite.** The app's value is not its structure but its rules: CLAUDE.md's invariant bullets (most of them a production bug someone hit) and the ~838 test files that hold them. A rewrite starts without them and relearns them by breaking production, typically for a year or more with features frozen. The debt here is concentrated in a few very large files, not spread through the data model, and the tests are strong: that is the profile where refactoring wins. Two days of this campaign (2026-11-28 to 30) took `app/Actions` from empty to ~70 files, split four god controllers, retired most of `EventRepo` and found real bugs (Google push channels never recorded, a WhatsApp import that cannot save an event without a category). The one rebuild worth considering is a SCREEN, not the app: the event form rebuilt as Vue components beside the old one until it matches, then swapped (Stage 6).

**Phases, each re-measured against 0.1a's table when it ends.** Pace observed with four lanes: one large step a day per lane.

| Phase | Scope | Exit criterion | Estimate (2026-11-30) |
|---|---|---|---|
| **P-A Controllers and use cases** (Stage 2 + Stage 4, in progress) | Every use case an Action shared by every door (A2, A3, T12); controllers thin (T2); reads in query classes and view-models (A6); RoleController split (S2.5, S2.6); `EventRepo` and `app/Repos` gone (S3.1); the API on the same Actions (S2.10) | No controller method holds business logic; `app/Repos` deleted; CarryOver-style door workarounds gone; size baseline has no `app/Http` entry over 150 | ~2 weeks |
| **P-B Models** (Stage 5) | `Event` (~7,100 lines) and `Role` (~6,700) down to relations, casts, scopes and small accessors (T8); their workflows to Services and Actions, their invariants to rule classes, `boot()` closures to Observers (P16, with an explicit order for Role's three `saving` closures); `User` the same | Each model under ~1,500 lines; no model method calls a mailer, an HTTP client or another model's save | ~1 month |
| **P-C Frontend** (Stage 6) | `event/edit` (~12,800 lines), `role/edit` (~11,900), the calendar partial (~5,500), `show-guest` (~3,300): inline JS to Vite modules and Vue components per form section (F1-F5); the event form optionally rebuilt screen by screen behind the same tests and Dusk journeys | No Blade page over ~1,500 lines; no inline script over ~200 lines; Dusk journeys green | 2-3 months |
| **P-D Routes and analysis** (Stage 7) | `routes/web.php` (~2,700 lines) split by domain into files included in today's registration order (P6, Landmine L8); Larastan installed and PHPStan raised to level 5 with a baseline that only shrinks (E6/A8) | Route surface identical in all four permutations; CI on level 5 | ~2 weeks, can run beside P-B |
| **P-E Data model edges** (only as needed) | The `roles` row-size limit (move long varchars to TEXT or side tables, as `venue_map_settings` did), the hosted/selfhost route duplication | Each its own owner-approved project with migrations | when a feature needs it |

**How decisions are made from here** (owner, 2026-11-30: "please make your best choices with decisions, I trust you"; "fix bugs you find along the way but double check they're actual bugs"): the coordinator decides door differences and design questions, records each choice in the Campaign Log and tells the owner. A bug found on the way is fixed once it is proven real (R4 as amended below). Anything outward-facing or hard to reverse (a deploy, production data, mail, a pricing claim) still goes to the owner first.

### 0.2 Layers (T1-T11) and how true each is today

| # | Property | Today |
|---|---|---|
| T1 | `routes/web.php` stays the registration-order manifest (Landmine L8). Closures are allowed (469 of them). | true |
| T2 | A controller: an auth check that keeps its exact failure shape, finding the records, one Action or Service call, a response. Budget: file <= 800 lines, public method <= 60. | partly: 75 of 113 controllers are under 600 lines; the top six are 4-10k |
| T3 | Actions: `App\Actions\<Domain>\<VerbNoun>`, `final`, one public `handle()`, <= 400 lines. They may take the `Request` where the save is `fill($request->all())`-shaped. No global `request()` except in code moved verbatim, with a comment. | not yet: there is no `app/Actions` (action-shaped services exist: `ScheduleTransferService`, `SaleRefundService`) |
| T4 | Rule classes: one invariant each, named by its CLAUDE.md bullet, tested directly. | partly (table above) |
| T5 | Services: integrations and stateful subsystems, in domain folders. | partly: `VendorMaps`, `Feeds`, `Participants`, `Payments`, `Wallet` and `Marketing` are folders; ~120 files are flat in the root |
| T6 | Query classes hold reads; `EventRepo::saveEvent()` stays the stable entry point (~28 files call it, 8 CLAUDE.md bullets) until the `SaveEvent` Action (S2.7) has taken its callers over, and then `EventRepo` goes (S3.1). | partly |
| T12 | **One write path per domain, shared by the web and the API** (owner, 2026-11-29). A save is an Action fed by an input that both the form and the API build, in which an absent field means "leave it alone". Today the API pretends to be a form for events (`Services\Events\Api\CarryOver` rebuilds every section it did not send, which is where the API's data-loss bugs came from), has a schedule update of its own (`ApiScheduleController::update()`, 12 fields, its own validation, nothing shared with `RoleController::update()`), and builds its own `Sale` instead of using the checkout pipeline (`Services\Ticketing\Checkout`). | not yet |
| T7 | FormRequests where rule 5(a) allows; Policies only at bare-403 sites (rule 5(b)). | partly: 35 FormRequests and 197 inline `validate()` calls; 2 Policies |
| T8 | Models: relations, casts, scopes, no workflows. | not yet (`Role` 6.7k lines, `Event` 7.1k). Out of scope except P16. |
| T9 | Guest pages read a page view-model (`app/View`). | not yet (`show-guest.blade.php` 3.2k lines) |
| T10 | Tests: an HTTP feature test is the contract per route; rule classes and Actions also get direct tests, inside `assertQueriesDoNotGrow()` (QueryGuard does not see direct calls). Source-scanning tests walk directories, never named files. | partly |
| T11 | Ratchets: a route-surface snapshot, an HTML snapshot, a method-size baseline that only shrinks, PHPStan with a baseline that only shrinks. | not yet |

**How a feature is added in the target world:**
1. A route in both the hosted and selfhost blocks.
2. A controller method of 60 lines or less.
3. A FormRequest.
4. `App\Actions\<Domain>\DoThing`, which the web controller and the API controller both call (T12).
5. The invariant in a rule class, which its CLAUDE.md bullet names.
6. A feature test per route, plus a direct test of the rule.
7. A `PageQueryScalingTest` entry if the page lists things.

### 0.3 Domains: today's homes vs the target

| Domain (spec) | Where the code is today | Target | Gap | Priority |
|---|---|---|---|---|
| Schedule settings, team, transfer, merge, claim | `RoleController` (create to update ~2,220 lines, team ~580, merge ~1,500, claim ~200) | `UpdateSchedule` + Sections + `ScheduleSaveGuard`; RoleTeam/RoleMerge/RoleClaim controllers | L | 1 (update: 117 change hunks in 90 days) |
| Guest portal | `RoleController::viewGuest` and friends (~1,440 lines), `EventRepo` 3307-3775, `show-guest` | `RoleGuestController`, `ResolveGuestPage`, `App\View\GuestSchedulePage` | L | 2 (85 hunks) |
| Admin tabs and dashboard | `RoleController::viewAdmin` (~460 lines), `HomeController` 129-1124 | per-tab loaders + `ScheduleAdminTabs`; `Services\Dashboard\{NextSteps,PendingActions}` | M | 3 (62 hunks) |
| Event save and lifecycle | `EventController` (~1,600 lines), `EventRepo::saveEvent` (2,147), `ApiEventController` | `Actions\Events\Save\*`, `Services\Events\Api\CarryOver` (done, S1.4) | L | 2 (highest risk) |
| Submissions and engagement | `EventController` (~2,500 lines: booking requests, fan content, polls) | EventSubmission/EventFanContent/EventPoll controllers, `SubmitBookingRequest` | M | 4 |
| Import and AI | `EventController` (~900 lines), `RoleController` AI (~700) | EventImport and RoleAi controllers | M | 6 (external APIs, thinly tested) |
| Ticketing and checkout | `TicketCheckoutController` (the web door of the checkout and the RSVP) and five more since S2.9 (`SaleAdminController` 1,324, `SaleImportController`, `TicketScanController`, `TicketHolderController`, `TicketPassController`); the web checkout is `Actions\Ticketing\CheckOut` behind `Services\Ticketing\Checkout\LegGate` and the RSVP `Actions\Ticketing\Rsvp` since Stage 4, with `PriceLeg`, `LegStock`, `Services\Ticketing\{SaleDate,AudienceOptIn,SaleIdentity}` | the API sale on the same Action (S2.10) | M | 2 (money) |
| Platform admin | `AdminController` 4,280 (66 methods, ~12 areas); 75 after S2.1 (the re-auth pair) | one controller per area (done, S2.1: 14 `Admin*Controller`s and `Traits\AdminReportPeriods`) | M, a pure split | 2 (low churn: practice the split recipe here) |
| Accounts and auth | `RegisteredUserController::store` (178 lines, from 372) | `Actions\Accounts\RegisterUser` (after validation only; done, S1.5) | M | 5 |
| Newsletters | `NewsletterController` 1,966 (no method over 203 lines, low churn) | optional split | S | 7 |
| Cron and ops | `AppController::translateData` (648 lines; ~9 tests parse its text) | leave until both rails read one registry | S | last |
| Marketing, docs, blog | `MarketingController` 3,859 after P2 | `Services\Marketing` | in progress | - |
| Seating, appointments, federation, maps, feeds, participants, realtime, boost, billing | already domain service folders or thin controllers | as is | S | leave |

---

## 1. How to use this document

The owner starts a session with a prompt like:

> Read docs/REFACTOR_PLAN.md. Execute roadmap step S3. Follow the campaign rules and the definition of safe exactly.

When you receive that prompt:

1. Read Section 0 (the target), Section 2 (campaign rules), Section 4 (landmines) and Section 5 (semantic-preservation rules) in full. Read the Section 3 parts your step uses, and your step in Section 6.
2. Check the Campaign Log (Appendix E): every step yours depends on is done. If one is missing, stop and tell the owner.
3. **The shared-checkout precondition** (replaces "the tree must be clean"): other sessions work in this checkout. `git status --porcelain -- <every file in scope>` must show none of THEIR changes. If a file you need has someone else's uncommitted hunks, that step waits. Never stage, stash, revert or reformat their work.
4. Work on `main` (CLAUDE.md: no feature branches). Characterization tests first, committed on their own and green on CI; then the refactor; then the definition of safe (Section 3.9).
5. Commit only your own files. When a shared file also carries someone else's hunks, build the commit in a separate index (`GIT_INDEX_FILE`, `git hash-object -w` + `update-index --cacheinfo`) and test that exact tree in a `git worktree` with its OWN `vendor` (`cp -c -R vendor <worktree>/vendor`, an APFS clone: instant, no extra disk). Never symlink `vendor`: Composer's autoloader resolves paths from its real location, so with a symlink every `App\` and `Tests\` class loads from the shared checkout and only `routes/` and the test files come from the worktree (found 2026-11-28, after the P2 commit had been "tested in a worktree" that way; CI on the exact commit is what actually verified it). Check with `php -r 'require "vendor/autoload.php"; echo (new ReflectionClass(App\Http\Controllers\HomeController::class))->getFileName();'` from the worktree before moving `main`. Push your commit by id (`git push origin <sha>:main`), never the branch, which may carry other sessions' commits.
6. Update the Campaign Log row and give the owner the step's manual-QA list.

**Rules of engagement:**

- **One step per session.** If a large step does not finish, commit clean progress, record the exact state in the Campaign Log, and stop.
- **A step is done** only when the definition of safe passes, CI is green on the pushed commit, and the owner has the manual-QA list.
- **If you cannot reach green by session end, revert.** Never leave main red.
- **When in doubt, do less.** Skipping a risky sub-step and documenting it beats an unverifiable "improvement".
- **Local test runs are limited** while other sessions work: run the files your step names, by path, in one run. CI runs everything.

---

## 2. Campaign rules (the contract)

Numbered so work orders can cite them.

**R1 - Behavior preservation.** No UI text changes, no route-surface changes (only the `action` column of `route:list` may change, and only in split phases), no schema changes, no new migrations, no dependency additions/removals/upgrades without asking the owner, HTML/JSON output byte-identical modulo CSRF token and CSP nonce. Timing, redirects, status codes, validation error keys, session flash keys, queued jobs, and sent mail are all behavior.

**R2 - Tests before refactor.** Characterization tests are written against the UNMODIFIED code, run green, and committed on their own commit (`test: characterize <target> before refactor`) before any refactor commit. A refactor commit that adds behavior-relevant test changes is a red flag - tests may only be extended, never weakened, during a refactor.

**R3 - Preserve tokens, not intent.** When moving code, keep `request()` vs `$request`, `==` vs `===`, `auth()->user()` vs `Auth::user()`, `has()` vs `filled()`, quote styles inside SQL strings - exactly as written. Several apparent inconsistencies are load-bearing (see Landmine L1). Formatting cleanup happens only via `pint --dirty` and you re-review its diff.

**R4 - Found-a-bug protocol.** Characterization WILL surface latent bugs. When it does:
1. Do NOT fix it. Do NOT clean it up "in passing".
2. Write the characterization test to assert the CURRENT buggy behavior, annotated: `// BUG-NNN: intentionally asserting current buggy behavior`.
3. Report the bug privately to the owner with a repro (no committed bug ledger - retired 2026-07-12; the owner schedules the fix per item 5).
4. Complete the refactor preserving the bug bit-for-bit.
5. Bug fixes happen only outside refactor phases, as owner-approved standalone commits that flip the pinned test to the correct expectation in the same commit as the fix.

**R4 as amended 2026-11-30 (owner: "fix bugs you find along the way but double check they're actual bugs").** A bug found on the way is fixed in the same campaign, never inside a move commit: (a) prove it is real with a failing test that shows the wrong outcome a user would see, and check that nothing relies on the current behaviour; (b) fix it in a commit of its own whose message says it changes behaviour, flipping its pinned test there; (c) record it in the Campaign Log. Items 1-4 above still govern the move itself. Security issues keep the exception below.

**Exception - security vulnerabilities:** stop, report privately to the owner immediately, and do NOT pin them in a committed test containing a repro recipe. The owner decides handling.

**R5 - Git discipline.** Work on `main` (CLAUDE.md), in small commits, each green on CI. Move commits contain ONLY moves (verify with `git diff --color-moved=dimmed-zebra` - moved blocks must show as moves, not edits). Commit only your own files and push your commit by id (Section 1, step 5). No `Co-Authored-By` or other attribution trailers (CLAUDE.md rule). Never force-push, and never touch another session's uncommitted work.

**R6 - Style discipline.** `vendor/bin/pint --dirty` before each commit (touched files only). NEVER run bare `vendor/bin/pint` repo-wide: the repo is not pint-clean, and a sweep would destroy `git blame` and make phase diffs unreviewable - the property this whole campaign depends on.

**R7 - CLAUDE.md references are code.** If a phase moves or renames a symbol that CLAUDE.md names (e.g. `MarketingController::getDocSearchIndex()`, `app/Utils/HelpUtils.php`), update CLAUDE.md in the same commit. Same for `FEATURES.md` and doc pages if they name code paths.

**R8 - Ask before installing.** `composer require`, `npm install`, and new MySQL databases always require explicit owner approval first (CLAUDE.md rules). No CDNs, no new npm packages ever - vendored files only.

**R9 - Scope hygiene.** A phase touches only the files its work order names (plus tests, plus this file's Campaign Log). If you find yourself editing an unrelated file, stop - it belongs to another phase or to the Do-NOT list (Section 6.4).

---

## 3. Verification playbook

**2026-11-28:** the Stage 0 nets in Section 6.1 supersede two designs below: the HTML snapshot is an opt-in PHPUnit test (S0.2), not the standalone script of 3.3, and the route snapshot is a PHP script (S0.1), not the shell script of 3.6 (its four permutations and three projections stand). PHPStan is already in vendor (S0.4), and `BladeViewsCompileTest` replaces gate 4. Section 3.9 is the checklist every refactor commit passes.

### 3.1 Shared infrastructure: `storage/refactor/`

Built in P1, following the repo's dev-script convention (`storage/check_translations.php`). Layout:

```
storage/refactor/
  .gitignore              # contains two lines: baselines/ and current/
  html_snapshot.php       # committed - Section 3.3
  graphic_baseline.php    # committed - Section 3.4
  routes_snapshot.php     # committed - Section 3.6 (S0.1)
  js_smoke.sh             # committed - Section 3.5
  urls.php                # committed URL manifest for html_snapshot.php
  baselines/              # gitignored - regenerated each phase
  current/                # gitignored - regenerated each phase
```

Baselines are gitignored on purpose: they are machine-specific (APP_KEY-derived encoded IDs, GD/freetype build differences) and are regenerated at the START of each phase from the clean pre-phase commit. The workflow is the source of truth, not the artifact. Baseline workflow for every snapshot type:

1. Phase start, clean tree: record `git rev-parse HEAD`, generate baselines into `storage/refactor/baselines/`.
2. Refactor.
3. Generate the same snapshots into `storage/refactor/current/`.
4. `diff -ru storage/refactor/baselines/<type> storage/refactor/current/<type>` must be empty (except where the work order says otherwise, e.g. the action column in split phases).
5. If a baseline is lost or suspect mid-phase: `git stash push` -> regenerate baseline -> `git stash pop`.
6. Delete both dirs at phase end; never carry baselines across phases.

### 3.2 HTTP / controller characterization

**Location and conventions:** `tests/Feature/Characterization/{Target}CharacterizationTest.php`, `extends Tests\TestCase`, `use RefreshDatabase;` and `use Tests\Feature\Concerns\CreatesScheduleData;` - identical to the existing suites so they run inside `php artisan test` with zero wiring. Build data with the trait helpers (`createOwner`, `createRole`, `createEvent`, `createTicket`, `createSale`), drive over HTTP with `route()` names, encode route IDs with `App\Utils\UrlUtils::encodeId()`.

**Capture per endpoint - the full checklist:**

- Exact status code (`assertStatus` - pin 302 vs 303, 200 vs 201) and exact redirect target (`assertRedirect(route(...))`).
- Session flash keys and validation error keys (`assertSessionHas`, `assertSessionHasErrors(['field_a','field_b'])`), and for AJAX callers the 422 JSON shape.
- JSON bodies: `assertExactJson` where feasible, else `assertJsonPath` on every key a consumer reads.
- DB side effects: `assertDatabaseHas`/`assertDatabaseMissing` with FULL column maps including nullables - pin `NULL` vs `''` vs `0` distinctions explicitly; these are exactly what decompositions break.
- Outbound effects: `Mail::fake()` + `assertSent`/`assertQueued` with recipient and mailable class; `Queue::fake()`/`Bus::fake()` + `assertPushed`; `Notification::fake()`; `Storage::fake()` for uploads.
- Download endpoints (ICS, QR, graphics, CSV): content-type and content-disposition headers.
- Never `withoutMiddleware()` - middleware is part of the frozen behavior. Freeze time with `Carbon::setTestNow()` wherever `now()` influences output (reset in `tearDown`).

**Factories:** do NOT build factories for the 55 factory-less models. Extend `tests/Feature/Concerns/CreatesScheduleData.php` with only what phases need: `createGroup()` (sub-schedule), `createCurator()` plus a venue-connection helper, a venue-with-address variant of `createRole()`, `createRecurringEvent()`. A second construction convention would fork the suite.

### 3.3 Rendered-HTML equivalence

Used whenever Blade output must be proven unchanged (P2 spot checks, F5, O1, and any view-touching phase).

**`storage/refactor/html_snapshot.php` design (build in P1):**

- Boots the app and dispatches through the HTTP kernel IN-PROCESS - no live server: `$app = require 'bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $response = $kernel->handle(Illuminate\Http\Request::create($url, 'GET'));`. CLI dispatch sidesteps the opcache landmine (L7) and allows time freezing.
- BEFORE bootstrap: `putenv('SESSION_DRIVER=array'); putenv('CACHE_STORE=array'); putenv('MAIL_MAILER=array');` - the dev `.env` uses database sessions, and real env vars beat `.env`, so this prevents snapshot runs from writing session rows anywhere.
- After bootstrap: `Carbon::setTestNow('2026-07-15 12:00:00')` (any fixed instant) so `now()`-derived output is frozen.
- URLs are absolute with the local host so host/path routing matches: `Request::create('https://eventschedule.test/for-musicians')`. The URL manifest lives in `storage/refactor/urls.php`: all 34 `/for-*` URIs (derive from `ls resources/views/marketing/for-*.blade.php`), plus per-phase additions (guest schedule/event pages built from known fixture rows).
- Writes `{slug}.html` (normalized body) plus `manifest.txt` lines of `status<TAB>sha256<TAB>slug`.
- Refuses to run if `bootstrap/cache/config.php` exists (cached config would silently override the putenv values).

**Normalization - exactly two rules, nothing else:**

- `<meta name="csrf-token" content="...">` and hidden `_token` inputs -> `__CSRF__`
- `nonce="..."` -> `nonce="__NONCE__"`

Everything else is held constant by pinning inputs: same DB rows, same APP_KEY (encoded IDs are APP_KEY-derived), frozen clock, and no `npm run build` between baseline and compare (Vite hashes must match). If a page still varies run-to-run, add ONE targeted regex and document it in the script header with the reason.

**DB inputs:** the for-* marketing pages are DB-independent. Guest pages need fixture rows: run against the test DB after seeding fixed rows there.

Two things changed here on 2026-08-03 (see the P0 follow-up in Section 7) and the script must be built to match. The suite no longer runs against `eventschedule_test` inside a Claude session - it runs against `eventschedule_test_<token>` - and the script is invoked with plain `php`, so `tests/bootstrap.php` never runs and cannot hand it the right name. Pass the name explicitly and deliberately:

```bash
DB_DATABASE=eventschedule_test php storage/refactor/html_snapshot.php ...          # shared schema
DB_DATABASE="eventschedule_test_$TEST_DB_TOKEN" php storage/refactor/... ...       # a session's schema
```

Its refuse-to-seed guard must use `Tests\TestDatabase::isDedicatedTestSchema()` rather than the "ends in `_test`" rule described here originally, which would reject every per-session name and contradict `tests/TestCase.php`.

**Pass criterion:** zero-byte `diff -ru` after normalization, including the status manifest.

### 3.4 Generated images (GD pipeline)

**Byte-identical PNG comparison is the pass criterion.** This was verified against the code: no `rand()`/`mt_rand`/`uniqid`/`Str::random`/`now()`/`time()`/`date()` anywhere in `app/Services/AbstractEventDesign.php` or `app/Services/designs/*`; the only Carbon usage formats the event's own dates. Output is `imagepng($im, null, 9, PNG_ALL_FILTERS)` (no timestamp chunk); fonts are repo-local (`resources/fonts/Noto*`); images resolve from local disk first. Same machine + same pixels = same bytes.

**`storage/refactor/graphic_baseline.php` design (build in P1):**

- Builds IN-MEMORY `Role`/`Event` models - no DB (`new Event`, `setRelation('venue', ...)`, absolute `starts_at` dates, local fixture flyer/header images to avoid any network fetch).
- Iterates a matrix: 3 layouts x {1, 3, 8, 20} events x {`en`, `he` (RTL)} x {overlay text on/off} x {header image on/off} x {directRegistration true/false}, calling `EventGraphicGenerator` (see `app/Http/Controllers/GraphicController.php` for the current constructor signature) -> writes `NNN_desc.png` and appends to `manifest.sha256`.
- Diff: `diff storage/refactor/baselines/graphics/manifest.sha256 storage/refactor/current/graphics/manifest.sha256`.
- Grows a `--diff a.png b.png` triage mode using only ext-gd: `getimagesize` both, exact per-pixel `imagecolorat` loop reporting mismatch count and first coordinates, and an 8x8 average-hash for "wildly different vs antialiasing" triage.

**Rules:** in P3 (hoisting copy-pasted helpers verbatim), ANY pixel diff means the hoist changed behavior - fix the refactor, never relax to perceptual comparison. Never commit image hashes as PHPUnit assertions (machine-dependent; breaks CI) - committed tests assert structure only (dimensions, event counts, no exceptions).

### 3.5 Interactive JS verification

Four layers, cheapest first. Used by F1-F4 and any phase touching a view with inline JS.

1. **Behavior inventory (the primary net).** Before touching a view, enumerate every interactive behavior into a port-and-tick checklist in your session notes: `grep -oE "x-data|x-model[^ ]*|x-show|x-if|@click[^=]*|\\$\\(" <view>` plus every inline `function`. Most of these behaviors have no test and never economically will - the checklist is what guarantees each one is consciously ported, not lost.
2. **Dusk tests for money flows only** (run in CI, never locally - Section 3.7 of P0): event create with venue + ticket then guest page shows it; event edit changing date/time persists; schedule settings change-save-reload persists; calendar month navigation + event click-through (via 2 of its 6 consumer views); ticket add/remove rows produce correct hidden-form state. Skip Dusk for the import wizard and graphic designer - manual QA covers them.
3. **Mount smoke - `storage/refactor/js_smoke.sh`:** convention: every NEW Vue mount sets `data-vue-mounted="1"` on its root element in `mounted()`. The script runs `chrome --headless=new --dump-dom --virtual-time-budget=8000 --ignore-certificate-errors <url>` for each affected page and greps for (a) the mount markers, (b) leftover un-rendered `{{ ... }}` mustaches. Restart Herd/PHP-FPM first (Landmine L7).
4. **Non-JS-client regression:** each JS phase keeps/adds a Feature test POSTing the exact server-visible field set of every affected form, asserting the resulting DB row - this catches Vue `:value` hidden inputs nulling NOT NULL boolean columns (Landmine L6).

**What automation cannot catch here** (goes on the phase's manual-QA list): drag-drop correctness and feel, file-input preview flows, Flatpickr popup interactions, focus/keyboard behavior, debounce/autosave timing, clipboard, `window.open` flows, Stripe Elements interplay, handler-ordering semantics of ported jQuery delegation, RTL and dark-mode visuals.

### 3.6 Route-surface freeze

Used by P6 and every controller-split phase (P7-P10, O3, O4).

**`storage/refactor/routes_snapshot.php` (built in S0.1; the script's header is the manual):** captures `php artisan route:list --json --sort=definition` under FOUR env permutations, each with `APP_URL=https://eventschedule.test`, and the three non-testing ones with `APP_ENV=production` because `routes/web.php` also branches on `app.env == 'local'` - `routes/web.php` branches on all of them and the phpunit env never loads the hosted domain-group blocks:

| File suffix | Env |
|---|---|
| `hosted-nexus` | `IS_HOSTED=true IS_NEXUS=true APP_TESTING=false APP_ENV=production` |
| `hosted-nonnexus` | `IS_HOSTED=true IS_NEXUS=false APP_TESTING=false APP_ENV=production` |
| `selfhosted` | `IS_HOSTED=false IS_NEXUS=false APP_TESTING=false APP_ENV=production` |
| `testing` | what the suite loads: `IS_HOSTED=true IS_NEXUS=true APP_TESTING=true APP_ENV=testing` |

Per permutation, write THREE files:

- `surface.<env>.json`: `jq 'sort_by(.uri, .name, .method) | map({domain, method, uri, name, middleware})'` - NO action column. **Must diff empty after any phase.**
- `full.<env>.json`: same projection plus `action`. In split phases its diff may touch ONLY `action` values - review that diff line by line as the old->new mapping.
- `order.<env>.json`: the UNSORTED raw list. **P6 requires this to be byte-identical** (registration order is behavior - Landmine L8).

The script refuses to run if `bootstrap/cache/config.php` exists (cached config would ignore the env permutations). The `middleware` column is resolved middleware including controller-constructor `$this->middleware()` - losing constructor middleware is the number-one silent break when splitting a controller, and this column catches it.

**Extra smoke whenever routes are touched:** `php artisan route:cache && php artisan route:clear` (route:cache fails loudly on name collisions and uncacheable definitions).

### 3.7 Static analysis net

- **Larastan** (installed in P1 with owner approval): `phpstan.neon` at repo root, level 5 - catches the transplant-error class (undefined methods/properties, argument-type mismatches on moved code) without drowning in missing-generics noise. Paths: `app`, `routes`, `database/seeders`. Generate `phpstan-baseline.neon` once in P1 and commit it.
- **Per-phase gate:** `vendor/bin/phpstan analyse --memory-limit=2G` exits 0 (no NEW errors vs baseline).
- **Ratchet rule:** the baseline may only shrink. When a phase rewrites code whose errors were baselined, regenerate at phase END and verify `git diff phpstan-baseline.neon` is deletions-only. Never regenerate to hide a new error - fix it or annotate `@phpstan-ignore` with a justifying comment.
- **Pint:** `vendor/bin/pint --dirty` before each commit; verification form `vendor/bin/pint --test --dirty`. Repo-wide pint is forbidden (Rule R6).
- **Lint companion:** `git diff --name-only HEAD -- '*.php' | xargs -n1 php -l`.

### 3.8 The postflight checklist (every phase ends with this)

Ordered. Stop at the first failure.

| # | Gate | Command | When | Pass |
|---|------|---------|------|------|
| 1 | Style | `vendor/bin/pint --dirty`, then re-review the diff it made | always | no unreviewed hunks |
| 2 | Static | `vendor/bin/phpstan analyse --memory-limit=2G` | always | exit 0 |
| 3 | Tests | `php artisan test` | always | green, full suite |
| 4 | Blade compile | `php artisan view:clear && php artisan view:cache && php artisan view:clear` | views touched | exit 0 (catches Landmine L2 repo-wide) |
| 5 | Route surface | regenerate `current/` route snapshots; diff per Section 3.6; `route:cache` smoke | routes or controllers touched | surface + order diffs empty (action-only in full, split phases) |
| 6 | HTML snapshots | `php storage/refactor/html_snapshot.php --out storage/refactor/current/html` then `diff -ru` | views touched | empty diff |
| 7 | Graphics | regenerate + diff `manifest.sha256` | designs/AbstractEventDesign touched | identical hashes |
| 8 | JS build | `npm run build` | JS/Vite touched | exit 0, no new warnings |
| 9 | Mount smoke | `bash storage/refactor/js_smoke.sh` (restart Herd/FPM first) | JS or affected views touched | all markers present, no raw mustaches |
| 10 | Non-JS form posts | the phase's raw-field-set Feature tests | JS phases | green (subset of gate 3 - verify explicitly) |
| 11 | Tree review | `git status --porcelain` + `git diff --stat` (+ `git diff --stat routes/web.php` on split phases) | always | only in-scope files; baselines untracked |
| 12 | Bugs | any bug found is pinned in-test + reported to the owner | always | pinned test annotated; owner notified |
| 13 | Manual QA | present the phase's Appendix C checklist to the owner | always | owner sign-off |
| 14 | CI | push the branch; feature-tests + dusk jobs green | always | phase not done until CI passes |

### 3.9 The definition of safe (2026-11-28: every refactor commit passes this, in order)

1. **Nobody else's hunks** are in the files in scope (`git status --porcelain -- <files>`).
2. **Characterization for the touched code is already on main**, and CI is green on that commit (R2).
3. **The commit is moves only:** `git diff --color-moved=dimmed-zebra` shows moved blocks, and tokens are kept (R3). A line that had to change (`$this->` to `self::`) is the only kind of edit inside a moved block.
4. **Style:** `vendor/bin/pint <the files you changed>` (never bare, never `--dirty` while other sessions have files open), and re-read its diff.
5. **Static:** `php -l` on changed files; PHPStan reports no new errors (after S0.4).
6. **Prove the tests can see the moved code:** plant one violation per source-scanning test in the new file (a banned phrase, a hardcoded price), watch each fail, restore. A green run alone does not prove a scan reached the file.
7. **Local tests by path, never `--filter`** (it loads every file): the step's characterization files, the related files Section 6.1 names, `PageQueryScalingTest` and `TestEnvironmentTest`, in one run in your session schema.
8. **Routes or controllers touched:** the S0.1 surface and order diffs are empty for all four permutations; `full` changes only in `action`; `route:cache && route:clear` passes.
9. **Views or read paths touched:** the S0.2 snapshot diff is empty, flat and hosted.
10. **Generated files regenerated:** `php artisan sitemap:lastmod` when marketing code moved (a page dated from a block of data is re-dated by the move: expected, once).
11. **Commit the exact tree you tested:** build it in a separate index when shared files carry others' hunks, run the step's tests in a `git worktree` of that commit with its own cloned `vendor` (Section 1, step 5), then move `main` with a compare-and-swap (`git update-ref refs/heads/main <new> <old>`) and push by id.
12. **CI green** on all shards, `query-guard` and Dusk before the next refactor commit on the same hotspot. On red: revert first, investigate after.

---

## 4. Known landmines

Repo-specific traps that have burned sessions before. Read before every phase.

- **L1 - `request()` vs `$request` were NOT interchangeable (resolved 2026-11-30, S2.7(b)).** Inside `EventRepo::saveEvent()` the recurrence section asked the global `request()` whether an event repeats and on which weekdays, while the method was handed a `$request` that `WhatsAppWebhookController`, `EventbriteController`, `FeedEventWriter` and `ImportCuratorEvents` synthesize, so on those paths the two differed. The owner decided the handed request wins: `Save\ApplyRecurrence` reads a `RecurrenceChoice` taken from it, and `EventSaveSynthesizedRequestCharacterizationTest` holds the new behaviour. Elsewhere, preserve `request()` versus `$request` tokens as written (Rule R3); `auth()` versus `$request->user()` is the same kind of trap: since S2.7(b)'s input without the request, the save reads `$request->user()` as the input's `actor` (taken by the door), while `auth()` is still read where it was (the accept loop, the translation edits, CalendarArrival, `KeepUnsent::keepAttachments()`).
- **L2 - Adjacent Blade directives silently break compilation.** `@endif@endif` (no whitespace between) drops the second directive and produces a fatal at the next `@endforeach`/`@endif` - at RUNTIME, not at edit time. Always separate directives with whitespace. Gate 4 (`view:cache`) compiles every view and catches this repo-wide.
- **L3 - Vue compiles server-rendered HTML as templates.** The app uses Vue's full build with the runtime template compiler. User-controlled text inside a Vue-mounted element needs `v-pre` or `<x-user-text>` (Blade `{{ }}` escaping does NOT stop Vue mustache evaluation). And `@json()` inside a Vue-BOUND ATTRIBUTE mangles the DOM and kills the mount silently - pass data via a data-island script + props instead. Never remove existing `v-pre`/`x-user-text` guards while moving markup.
- **L4 - Vite modules are strict mode and deferred.** Inline `<script>` blocks run sloppy-mode, in document order, sharing implicit globals. Moving them into Vite entries changes both: implicit globals (`app = createApp(...)` at event/edit.blade.php:4839, top-level `var` read by OTHER script blocks) throw or vanish. Before moving a block, inventory every top-level identifier it shares across script-block boundaries (grep the sibling blocks) and pin shared ones to `window.` explicitly.
- **L5 - Import Vue as `'vue/dist/vue.esm-bundler.js'`.** In-DOM Blade templates need the runtime template compiler. The default `'vue'` bundler entry is runtime-only and renders NOTHING, silently. (The mount-marker convention in Section 3.5 exists to catch exactly this class of silence.)
- **L6 - Vue `:value` hidden inputs null out NOT NULL booleans for non-JS clients.** Empty submitted strings pass through `ConvertEmptyStringsToNull` and hit NOT NULL columns. `EventRepo::saveEvent` deliberately re-coerces 11 boolean flags via `has()`+`boolean()` - preserve that block exactly, and keep the raw-field-set Feature tests (Section 3.5 layer 4).
- **L7 - PHP opcache serves stale bytecode over HTTP.** Never A/B-verify a change through the browser without restarting Herd/PHP-FPM; prefer CLI verification (kernel-dispatch snapshots, tinker). This is why `html_snapshot.php` dispatches in-process.
- **L8 - Route registration ORDER is behavior.** A domain-less route shadows every host (documented in routes/web.php:55-57); `/dashboard` beats `/{subdomain}` only by registering first; the `/{slug?}` catch-all must stay LAST. Any route-file restructuring must keep the unsorted `route:list` byte-identical (Section 3.6).
- **L9 - `marketing_url()`, never `route('marketing.*')`, in AP/shared views.** Marketing routes are nexus-gated (`IS_NEXUS` is independent of `IS_HOSTED`); a `route('marketing.*')` call 500s on hosted-non-nexus installs.
- **L10 - CSP.** No inline `on*` handlers anywhere; inline scripts need `{!! nonce_attr() !!}`. Bundled Vite files need no nonce - extraction phases reduce the inline-script surface, they must not add unnonced inline scripts.
- **L11 - `MetaAdsServiceFake` is runtime code, not test debris.** `BoostController` and several Jobs fall back to it when Meta is not configured. It stays in `app/Services/`.
- **L12 - `UrlUtils::decodeId` has a dual decode path** (Sqids first, then a legacy base64 fallback). Any wrapper (P5's trait) must call `decodeId` itself, never reimplement half of it.
- **L13 - Tests never load the hosted domain-group routes.** The phpunit env is `APP_TESTING=true IS_NEXUS=true`, which takes the flat-route branches. Only the 4-permutation route snapshot (Section 3.6) covers the domain-scoped blocks - a green suite alone does NOT prove a route refactor safe.

---

## 5. Semantic-preservation rules

When a "standard Laravel modernization" is NOT behavior-preserving, and what to do instead.

### (a) Inline `$request->validate()` -> FormRequest

A FormRequest validates during controller-method dependency resolution: after ALL route middleware, but before the FIRST statement of the method body. An inline `validate()` runs wherever it sits. Both throw the same `ValidationException` (same redirect-back-with-errors, same 422 JSON, same default error bag, same `stopOnFirstFailure=false`). Therefore convert ONLY when ALL of these hold:

1. The `validate()` call is the first executable statement of the method. Anything before it - `decodeId`/`findOrFail`, `abort`, an auth check with redirect, a log write, a session write - is a semantic barrier: converting flips response ordering for requests that fail both checks (today 404-before-422 becomes 422-before-404).
2. The rules array is a literal. Rules built from loops/config/DB (e.g. the `$request->validate($rules)` sites around EventController.php:2240) stay inline.
3. It is the only `validate()` on that code path (multi-stage validation stays inline).
4. No `validateWithBag()` (if found, keep inline or replicate with the `$errorBag` property - decide per site with a comment).

Inside the new FormRequest: `authorize()` returns `true` unconditionally (authorization stays wherever it lives today); no `prepareForValidation`; messages untouched. In the controller body keep `$request->all()`/`input()` reads AS-IS - do NOT swap to `$request->validated()`; code may rely on unvalidated fields (`saveEvent` does `fill($request->all())`), and that swap changes persisted attributes. Expect roughly half of the 124 inline sites to convert; keep an inventory of kept-inline sites and reasons in the Campaign Log.

### (b) Inline auth checks -> Policies

The same `isMember($subdomain)` check returns THREE different failure shapes across RoleController (redirect home with flash error; redirect back with flash error; JSON `{success: false}` 403). `$this->authorize()` produces none of those. Convert to `authorize()` ONLY where today's failure is already a bare `abort(403)`/`abort_unless(..., 403)` with no custom payload. Never convert a custom-redirect or custom-JSON site - at most, replace the boolean EXPRESSION with a policy call inside the same `if`, keeping the response line byte-identical, and only when the policy method is provably the same expression. Sites that check by `$subdomain` string before any model is loaded stay inline. P18 = fill the two stub policies for the ~28 existing `authorize()` call sites only; a mass conversion is out of scope.

### (c) `is_deleted` -> LOCAL scope, never a global scope

Zero queries in the codebase filter FOR deleted rows, but hundreds of UNFILTERED reads (direct `findOrFail` by id, relationship loads, `BackupService` restore, admin surfaces, `exists()` checks) implicitly include deleted rows today. A global scope would newly exclude rows at every one of those sites: silent 404s, changed counts, broken restores. The local scope `scopeNotDeleted()` is a drop-in for exactly the 84 explicit filter sites and changes nothing else. Replace only unqualified `->where('is_deleted', false)` on a builder whose model is known to carry the trait; qualified-column variants (`'roles.is_deleted'`) and raw `DB::` queries keep the literal.

### (d) Role-type magic strings -> string-backed enum, `->value` only

`app/Enums/RoleType.php`: `enum RoleType: string { case Venue = 'venue'; case Talent = 'talent'; case Curator = 'curator'; }`. Mechanical means: replace the literal token with `RoleType::Venue->value` (identical string at runtime; `==`/`===` untouched). Where the expression is exactly `$role->type == 'venue'` you MAY use the pre-existing `$role->isVenue()` (verified identical, Role.php:634) - but create no new helpers.

NEVER touch: DB values, migrations, seeders; API request/response payloads; validation rule strings (`'in:venue,talent,curator'` stays a literal); Blade comparisons (view phases own those files); JS/`@json` data. Above all: NO `casts()` entry mapping `type` to the enum - an enum cast changes the runtime type of `$role->type` everywhere at once (Blade string comparisons, JSON serialization) and is exactly the non-mechanical step this rule forbids.

### (e) `decodeId` preamble -> model finder trait, NOT route binding, NOT middleware

`app/Models/Concerns/HasEncodedId.php` with `findByHashOrFail($hash)` and `findByHash($hash)` delegating to `UrlUtils::decodeId` (L12). Parity is structural: `decodeId(garbage)` returns null and `findOrFail(null)` already 404s.

Route model binding is REJECTED for this campaign: `{hash}` parameter names are ambiguous across models (Newsletter vs Event vs template routes); ~40% of decode sites read request-BODY params (`venue_id`, `members` keys, `curators[]`) that bindings cannot see; sites vary between `findOrFail`, nullable `find`, and chained builders; and binding resolves in `SubstituteBindings` BEFORE method-body side effects that currently run before the decode. Renaming route parameters would also change the route surface (forbidden by R1).

Replace ONLY these exact shapes: `Model::findOrFail(UrlUtils::decodeId($x))`; the two-line variant where the decoded id has NO later use; `Model::find(UrlUtils::decodeId($x))`. Leave chained builders (`Event::with(...)->findOrFail(decodeId(...))`, the `where('is_deleted', ...)->findOrFail(...)` site at EventRepo.php:341) and any site that reuses the decoded id.

### (f) Model `boot()` closures -> Observers: yes, do it (P16)

Mechanical because observers and boot closures ride the same model-event dispatcher: `saveQuietly()`/`withoutEvents()` bypass both identically (the `BackupService` restore paths, which rely on `saveQuietly`, behave the same before and after); listeners fire in registration order and NO observers exist today, so there is no interleaving hazard. Rules: one model per commit; ONE observer class per model registered via `#[ObservedBy(...)]` on the model; each `static::saving(closure)` body moves VERBATIM into one observer method (statement order intact - never split one closure across methods); Role's `saving`/`deleting`/`updating` hooks stay three separate observer methods (different trigger sets); never leave a hybrid where some closures remain in `boot()` and some live in the observer for the same event. While moving, confirm no closure returns `false` (a `false` return cancels the operation in both mechanisms - must be preserved if found).

---

## 6. Phase work orders

### 6.1 The roadmap (2026-11-28)

Each step moves toward a target property from Section 0 (the T column), names the nets that must exist before it starts, and the oracle that proves it changed nothing. There are two kinds of refactor step:
- **E (extract behind the route):** the controller method stays the route target, and its body moves into an Action, a rule class or a service. Routes do not change.
- **X (split):** methods move to new controllers. The route action column changes, and the four-environment route snapshot (S0.1) is the oracle.

Do E steps before X steps on the same file. The churn sits in three methods of RoleController (update, viewGuest, viewAdmin), and splitting first would only carry them into new files.

**Stage 0 - safety nets (no hotspot file is touched; start any time)**

| Step | What | T | Size |
|---|---|---|---|
| S0.1 | **Done.** **Route-surface snapshot.** `storage/refactor/routes_snapshot.php snap <dir>` and `compare <base> <current> [--split]` (PHP, not shell: in zsh `env $p` with several settings in `$p` does not split, and all four permutations silently came back identical). It runs `route:list --json --sort=definition` (without `--sort` the list is sorted by URI and holds no order at all) with each variable passed separately and `APP_URL` pinned, writes `surface/full/order.<perm>.json` (Section 3.6), and refuses a snapshot in which a permutation did not take effect (hosted ones must have domain-scoped routes, the other two none, all four must differ) or a cached config or route file is present. 2026-11-28 at `3bb3adab4`: 1,335 / 1,012 / 984 / 1,125 routes, 564 / 96 / 0 / 0 domain-scoped. `RouteSurfaceSnapshotTest` runs it on CI, which is also the only place CI loads the hosted route branches. | T11 | S |
| S0.2 | **Done.** **HTML/JSON snapshot harness.** `tests/Snapshot/HtmlSnapshotTest.php` + `tests/Snapshot/urls.php`, outside phpunit.xml's two suites (CI and `tests/shard.php` never run it; without `SNAP_OUT` it skips). `SNAP_OUT=<dir> php artisan test tests/Snapshot/HtmlSnapshotTest.php`, before and after, then `diff -ru`. One fixture with explicit ids (a rolled-back MySQL transaction does not give its auto-increments back, so ids and every encoded link would drift): owner, admin, viewer, follower, platform admin; an event schedule with a sub-schedule, a venue, a curator; plain, weekly, ticketed with a sale, password, past and draft events. `travelTo()` 2026-07-15 12:00 UTC, `Http::preventStrayRequests()`, QueryGuard reports instead of failing. 79 flat pages (marketing, guest pages, all 14 admin tabs as owner, admin and viewer, dashboard, the three forms, sales, analytics, settings, platform admin) and 13 hosted ones (the subdomain group, via `forceEnv` + `refreshApplication`). Writes `<slug>.html` and `manifest.json` (status, redirect, sha256). Masks only the session's CSRF token (replaced wherever it is written, since scripts carry it in four shapes), nonces, the beacon's signed timestamp and the forms' draft token; two runs of one tree are byte-identical. | T11 | M |
| S0.3 | **Done.** **Size ratchet.** `tests/size-baseline.php` + `tests/Unit/CodeSizeBudgetTest.php` + `tests/Support/MethodSizes.php`: tokenizer method sizes for `app/Http`, `app/Repos`, `app/Actions` and `app/Services` (added because extracted code lands there; a god method must not move into a new god class). A listed method may only shrink; a new or unlisted one must be <= 150 lines; an entry whose method is gone, or now fits the limit, fails; `SIZE_BASELINE_WRITE=1` only lowers. 99 entries at seeding. CLAUDE.md's "A long method only gets shorter" tells other sessions. | T2, T11 | S |
| S0.4 | **Done, blocking on CI** (its first CI run, on `31c753f19`, matched the local one: no errors, 22 s). **Static analysis.** `phpstan.neon` (level 0, `app` and `routes`), `phpstan-bootstrap.php` (registers Laravel's root aliases, without which 301 of 324 errors were `Log`/`DB`/`Str`/`Artisan` as unknown classes), `phpstan-baseline.neon` (3 errors: the two missing middleware classes named by the dead `app/Http/Kernel.php`, and `new static()` in MetaAdsService). A step in CI's `security-audit` job. PHPStan 2.3.4 reaches vendor through `codedge/laravel-selfupdater`, so nothing was installed. Measured 2026-11-29: level 1 reports 3,547 errors and level 2 11,951, nearly all Eloquent and facade magic, so higher levels wait for Larastan (owner decision, R8), and pinning `phpstan/phpstan` as a dev dependency stays an owner decision too. | T11 | S |
| S0.5 | **Done.** **Source-scanning tests walk a directory.** The eight marketing scans (MarketingPriceTest, GoogleAnalyticsDisclosureTest, MarketingAudienceClaimTest, MarketingTicketingTierTest, MarketingTrialLengthTest, LlmsTxtTest, LinkImportDocsClaimTest, NotifyMeCardClaimTest) read `Tests\Support\MarketingSources`: MarketingController plus every PHP file under `app/Services/Marketing`, walked. Not all of `app/Http`, `app/Actions` and `app/Services` as first planned: those scans hunt marketing phrases (prices, "Google Analytics", trial lengths), and app code outside marketing uses them legitimately, so a wide walk would need allow-lists longer than the scans. Hence the convention (6.2): marketing copy lives in `app/Services/Marketing`. `MarketingPriceTest`'s `if (! File::exists($path)) continue;` now fails instead. The positive pins `ScheduleFormShellTest` (the `#page-tab-gallery` link in RoleController) and `LinkImportDocsClaimTest` (parseLink's limiter) say why they name a file. | T10 | S |
| S0.6 | **Done.** **A real list of untested routes.** Each shard's JSON (`QueryGuardExtension::writeShard()`) carries every registered route keyed `METHODS /uri` (`QueryGuard::routeKey()`, named or not) and the keys its tests requested (`TestCase::call()`); `tests/shard.php query-guard` prints the routes NO shard requested and writes them to the job summary. It fails nothing. Only routes the test environment registers count; the hosted subdomain group is S0.1's. | T10 | S |
| S0.7 | **Coverage, report only.** `.github/workflows/coverage.yml` on `workflow_dispatch` plus weekly (never on push): the 5-shard matrix with setup-php `coverage: pcov`, `--coverage-php` per shard, merged by a script on the `phpunit/php-code-coverage` already in vendor, printing uncovered line ranges per hotspot method. No pcov is needed locally. Owner decision: the CI minutes. | T10 | M |
| S0.8 | **Half done.** **Stray-request guard everywhere.** The switch is in (`TestCase::refreshApplication()`: `TEST_STRICT_HTTP=1` calls `Http::preventStrayRequests()` on every app a test builds, including a rebuilt one; `StrictHttpTest` holds both sides). Next: one whole run with it on (`TEST_STRICT_HTTP=1 php artisan test`, or one CI run with the variable set) to list the tests that reach out, fix those, then turn it on for good in phpunit.xml. Only 78 files ask for it today. It sees Laravel's HTTP client only, not a vendor SDK. | T10 | S/M |

**Stage 1 - extractions in files nobody else is editing (each preceded by its characterization)**

| Step | What | Nets first (N5) | T | Size / risk |
|---|---|---|---|---|
| S1.1 | **Done.** P2 rest: `getDocSearchIndex()` (~845 lines) to `Services\Marketing\DocSearchIndex`, delegate kept (CLAUDE.md names it). The scans reach the new file by themselves (S0.5), but `NotifyMeCardClaimTest::contents()` cuts the index out of MarketingController before it scans: it must skip `DocSearchIndex.php` instead, or it starts reading the index. Move the size-baseline key. | snapshot of `/docs/search-index.json` + the reflection tests that call it | T5 | S / low |
| S1.2 | **Done.** E: ticketing. `assertSaleDateIsTheEvents` to `Services\Ticketing\SaleDate`; the leg pipeline (`resolveCheckoutLegs` to `priceSaleLeg`, 1471-2280) verbatim to `Services\Ticketing\Checkout\{ResolveLegs,PriceLeg,OpenLegSale}` (Services, not Actions: they are groups of static helpers, and 6.2's Actions have one `handle()`); `captureAudienceOptIn*` (shared by checkout and RSVP) to `Services\Ticketing\AudienceOptIn`. CLAUDE.md updated in the same commit. | `PriceSaleLegCharacterizationTest` (duplicate guest emails, payment link with individual tickets, donation range, gift card per leg), a paid Stripe leg up to the redirect out (`ApiRequestor::setHttpClient`, reset in `tearDown`), `ApiSaleStoreErrorsCharacterizationTest` (the exact JSON errors are API contract) | T3, T4 | M / medium-high (money) |
| S1.3 | **Done.** E: `HomeController` next steps and pending actions to `Services\Dashboard\{NextSteps,PendingActions}`. | golden list of next-step keys for three owners (new, has an event, Pro); dashboard HTML snapshot | T5 | M / low |
| S1.4 | **Done.** E: `ApiEventController` carry-over (`ticketRow`, `addonRow`, `partRow`, `keepAttachments`) and the seven external-id helpers verbatim to `Services\Events\Api\{CarryOver,ExternalIds}` (Services, not Actions, as in S1.2). CLAUDE.md updated in the same commit. | ApiEventUpdateProtectionTest (27) already strong | T3, T4 | M / medium |
| S1.5 | **Done.** E: `RegisteredUserController::store` after validation (language, UTM chain, timezone, create) to `Actions\Accounts\RegisterUser`. Validation stays (it is built dynamically and fails rule 5(a)). | `RegisteredUserStoreCharacterizationTest`: hosted `! is_testing` blocks via `forceEnv`, UTM fallback order (session, cookie, `es_attribution`), setup branch with a temp env path | T3 | M / medium |

**Stage 2 - after the Participants work (#142) lands in RoleController, EventController, EventRepo and routes/web.php** (landed 2026-11-28 in `2de288f0f`; the precondition of Section 1 step 3 still applies to whatever is uncommitted when a step starts)

| Step | What | Nets first | T | Size / risk |
|---|---|---|---|---|
| S2.1 | **Done.** X: `AdminController` split by area (Users, Growth, Queue, Logs, Boost, Sales, Settings, Domains, AppUpdate). The re-auth pair stays. Practises the split recipe on low-churn admin code. | every moved GET requested by a test (S0.6 shows the gaps: queue retry/flush, logs clear/download, `app_update.check`) | T2 | M / low |
| S2.2 | **Done.** E: `ScheduleSaveGuard`. The `update()` prelude and `mailServerMovedWithoutPassword()`, keeping `$request->merge` and the position before the calendar blocks. | `RoleUpdateFieldGroupsCharacterizationTest`: one test per field group, first the ones no test names (`approved_subdomains_submitted`, `event_categories_submitted`, `gallery_known_ids`, `google_publish_rendered`, `microsoft_publish_*`, `notification_email_*`), demo mode, the `*_direction_rendered` guard, Stay22, curator defaults; plus direct guard tests | T4 | M / medium |
| S2.3 | E: `update()` sections. (a) **done:** private methods in place, in order; (b) `Actions\Schedules\UpdateSchedule` with `Sections\*`, returning an outcome that can say "refused after a partial save", and taking an input the API can build too (T12, used by S2.10). (b) **in progress:** the helpers to services and `update()` a door around `UpdateSchedule::handle(UpdateScheduleInput)` are done; the form's fields still ride in `ScheduleForm` (request semantics), to become the input's explicit fields section by section, then `Sections\*` and the guard into the Action. | S2.2's, plus an image refused after the settings were saved (they must persist), `groups_submitted` deletion, the custom-domain main address | T3, T2 | L (two sessions) / high |
| S2.4 | **Done.** E: `viewAdmin` per-tab loaders. (a) private methods in place, in order; (b) to page view-models `App\View\ScheduleAdmin\*Tab` (A6: these are reads, not use cases, so not `Actions\Schedules\AdminTabs`), gate to `ScheduleAdminTabs::mayOpen()` without moving it earlier. | HTML snapshots of every tab as owner and as viewer; thin tabs first (seating, videos, participants, promoters) | T4, T2 | M / medium |
| S2.5 | E: `viewGuest`: resolution to `Actions\Schedules\Guest\ResolveGuestPage`, assembly to `App\View\GuestSchedulePage`. `request()` tokens kept. | public feedback block, trailing slash, `?graphic=`, embed with tickets, carousel, past events, unclaimed schedule; ~10 guest URL snapshots, flat and hosted | T9, T2 | L / high |
| S2.6 | X: RoleController split: RoleGuest, RoleMerge, RoleClaim, RoleTeam, RoleAi, RoleMailTest controllers. Shared helpers in `app/Http/Controllers/Traits/`. | `RoleMergeCharacterizationTest` (all 11 tables `performMerge` writes, including `venue_map_marks`, `gallery_images`, `carpool_offers`, vendor-map occupants); route diff in 4 permutations (111 registrations, many twice: domain group and flat) | T2 | L / medium |
| S2.7 | E: (a) **done:** 21 sections of `saveEvent` as private methods of `EventRepo` in place, in order (Campaign Log); (b) **approved by the owner 2026-11-30, in progress** (step 1 done: the Action shell; step 2: the venue is a step, `Save\ResolveVenue` on a `Save\VenueChoice` part; step 3: the participants, `Save\ResolveParticipants` on `Save\ParticipantsChoice`; step 4: the ticket types, add-ons and promo codes, one collaborator `Save\SyncTicketSetup` on `Save\TicketSetup`; step 5: the schedules the event is on, `Save\SyncListings` on `Save\ListingChoice`; Campaign Log S2.7(b)1-5; every door on the Action, Campaign Log S2.7(b) form door, importer doors, last doors; the input carries no Request, `Save\EventFields` and the actor, Campaign Log S2.7(b) input), following the input proposal (`~/.claude/plans/refactor/proposals/save_event_input.md`: the parts and what null, `[]` and a value mean, CarryOver's merge moving into the save, which post-save steps join the use case, three owner decisions, the order of the steps): `saveEvent` decomposition into `Actions\Events\Save\*` behind one `Actions\Events\SaveEvent`, the facade kept; its input is one the API can build without pretending to be the form (T12, used by S2.10). Fresh seam map in the session (anchors: validatePassConfiguration, venue, members, custom fields, recurrence (L1), the one save, roles and curators, flyer, tickets, parts, post-save). After S2.3 has proven the discipline. | the 7 `EventSave*` characterization classes; new: hosted claim-invite block (`send_email_to_*`, `send_sms_*`, SMS token cache) and the synthesized-Request callers (L1) | T3, T4, T6 | L x2 / highest |
| S2.8 | **Done** (the split, then `App\Actions\Events\SubmitBookingRequest` in Stage 4). X: EventController split: `EventImportController`, `EventSubmissionController` (then `SubmitBookingRequest`), `EventFanContentController`, `EventPollController`; the event's own pages and its AI helpers stay. | polls and comment/photo/video moderation are Dusk-only or untested: PHPUnit tests first | T2 | L / medium |
| S2.9 | **Done.** X: TicketController split by what each route is for: `TicketCheckoutController`, `SaleAdminController`, `SaleImportController`, `TicketScanController`, `TicketHolderController`, `TicketPassController`; TicketController is gone. | S1.2's nets, plus every moved route requested by a test (S0.6: six were not) | T2 | M / medium |
| S2.10 | **Approved by the owner 2026-11-30 ("aligning the API with the app is the right direction"). Shared with the API (T12), not a pure refactor.** **The sale is done** (Campaign Log S2.10 sales); **the event save is done** (Campaign Log S2.10 events); schedules wait on S2.3(b). Defaults set with it: the API keeps its own error strings (contract); the schedule API starts with its current 12 fields; API sales take the web's pricing (promo codes, gift cards, add-ons, donations, volume discounts) and keep best-available seats. Order: events (after S2.7(b)), schedules, sales. The schedule save: `ApiScheduleController::update()` calls S2.3(b)'s `UpdateSchedule` with the fields the API allows (`ScheduleSaveGuard` then holds plan and owner rules for it too). The event save: the API builds S2.7's `SaveEvent` input directly, absent meaning unchanged, and `CarryOver` is deleted. The sale: `ApiSaleController::store()` goes through `Services\Ticketing\Checkout`. Each one changes what the API does, so R1 does not hold: each is its own commit, with a characterization of the API's current behaviour first and the owner's decision on what the API may change (above all for schedules). | `ApiScheduleCreateTest`, `ApiEventUpdateProtectionTest`, `ApiEventExternalIdTest`, `ApiSaleStoreErrorsCharacterizationTest`; new: the full API schedule update and the API sale rows read back | T3, T12 | M x3 / medium |

**Stage 3 - no longer optional: its items are phases P-A to P-D in 0.1b**

- **S3.1** `EventRepo` goes: its reads (`upcomingForGuest()`, the guest-page queries, 3307-3775 and the rest) move to query classes in `App\Queries` (or a `Services` domain folder), **first half done** (`App\Queries\Events\UpcomingEvents` and `GuestEventLookup`, Campaign Log S3.1(a)); EventRepo keeps one-line delegates for `getEvent()` and `upcomingForGuest()` until their last callers move, all in RoleController (`getEvent()` in `viewGuest()` twice, `upcomingForGuest()` three times in `viewGuest()`), after which a later step deletes the two delegates; and `saveEvent()` callers call `SaveEvent`, one file at a time. **Done 2026-11-30** (Campaign Log S3.1(b) helpers, S3.1(c) EventRepo goes): `app/Repos` is gone. Only after S2.7 and S2.10. Jobs are not a destination for this code: a job is for work that must run in the background, and the queue here is drained by the scheduler about once a minute.


Newsletter split; FormRequest and Policy waves (P17, P18); model `boot()` closures to Observers (P16: `Role` now has three `saving` closures, so it needs a rule for merging them in order); the frontend track (F1-F5: `event/edit` is now 12,739 lines, `role/edit` 11,949, the calendar partial 5,475); for-* consolidation (O1, now 44 pages).

### 6.2 Conventions to adopt (goes into CLAUDE.md once the other session's CLAUDE.md edits have landed)

- **Actions** live in `app/Actions/<Domain>/<VerbNoun>.php` (Schedules, Events, Ticketing, Accounts, Admin): `final`, one `handle()`, constructor injection.
- **A rule class** holds one CLAUDE.md invariant, and the bullet names the class rather than a controller method.
- **A controller** contains an auth check (exact failure shape), lookup, one Action or Service call and a response. A public method is 60 lines or less, a file 800 or less, held by `tests/size-baseline.php`.
- **Controller traits** stay in `app/Http/Controllers/Traits/`. New controllers stay flat with domain-prefixed names (`RoleTeamController`).
- **No global `request()`** in Actions or Services, except in code moved verbatim, with a comment.
- **An Action's input** (A3) is a `final readonly class <Verb>Input` beside its Action (`App\Actions\Ticketing\CheckOutInput`), plain values and models only, never a `Request`. Absent means unchanged: a property the door did not set is `null`, and a list that can be emptied is `?array`, where `null` is "not sent" and `[]` is "emptied" (the form's `*_submitted` markers become exactly that). Each door builds it in one place: a `toInput()` on its FormRequest, or a static on the API controller's side; the Action never reads which door it came from. A refusal the Action decides is returned as a value carrying a code (`CheckOutRefused::SOLD_OUT` and the like), and each door words it: the web door as a flash or redirect, the API in the strings it already promises (`ApiSaleStoreErrorsCharacterizationTest`). The first Action built this way (S2.9's checkout, Stage 4) is the pattern the schedule and event saves follow.
- **A move updates in the same commit:** the source-scanning tests' paths, CLAUDE.md's references (R7), and any QueryGuard baseline key naming the moved file or entry.
- **A direct test of an Action** runs inside `assertQueriesDoNotGrow()`.
- **Marketing copy in PHP lives in `app/Services/Marketing`** (or the controller), where `Tests\Support\MarketingSources` finds it: copy anywhere else is invisible to the price, analytics, trial and claim scans.

### 6.3 Ordering rationale

- **Nets before moves.** Stage 0 touches no hotspot and makes every later step checkable by machine.
- **E before X.** Decompose the three high-churn RoleController methods first; a split is then a mechanical move checked by the route diff.
- **Stage 1 before Stage 2** because Stage 2's files carry another session's uncommitted work today.
- **AdminController first among splits:** low churn and admin-only, so the recipe is proven where a mistake is cheapest.
- **saveEvent after `update()`:** both are fill-shaped saves with load-bearing order; the cheaper one proves the discipline.

### 6.4 Do-NOT list

Standing decisions - do not revisit them mid-phase:

- `MetaAdsServiceFake` stays in `app/Services/` (runtime fallback - L11).
- `app/helpers.php`: all 30 functions are used; several (`_base_domain()`, `marketing_url()`) are load-bearing in routes and CLAUDE.md. Optional tidying only, never removal.
- `RowDesign`'s GD helpers with different signatures stay in `RowDesign` (P3).
- `ListDesign::addText` override stays (it intentionally overrides the base).
- Divergent design-class method bodies are NOT unified - they differ on purpose (per-layout aspect handling).
- `ConvertsLocationToVenue` (app/Services/Concerns/) is NOT merged with saveEvent's venue dedup - different scoping (user-scoped vs global), ranking, and creation defaults.
- No SQLite anywhere; MySQL only. No `.env.testing`. No `testing` DB connection.
- The WP pricing feature lists and WP header/footer links are manually curated - never touched by any phase.
- (2026-11-28) Do not split RoleController before decomposing `update()`, `viewGuest()` and `viewAdmin()`: the churn would follow those methods into the new files.
- (2026-11-28) Do not move the `viewAdmin` tab gate or the `update()` mail-password check earlier. Order is behavior: an unauthorized viewer's queries, and a password sent to a new host.
- (2026-11-28) Do not turn `update()`'s "saved, then refused" paths into all-or-nothing transactions inside a refactor. The calendar choices are written (~6167, ~6198) before refusals (~6236, ~6255), and the schedule is saved (~6631) before the image refusals (~6937 on). Changing that is a fix, owner-approved, on its own (R4).
- (2026-11-28) Do not rename `saveEvent()` or change its signature.
- (2026-11-28) Do not adopt iaw's "no `fill($request->all())`" or "no route closures" rules: they fight the `*_submitted` marker design and the 469 route closures.
- (2026-11-28) Do not move `translateData()` until both cron rails read one registry: ~9 tests parse its text.
- (2026-11-28) Do not move existing controllers into subfolders for tidiness, and do not split `routes/web.php` (P6) yet: low payoff, and it would collide with every X step.

---

### 6.5 The July work orders

The phase work orders below are the July detail. Mine them for method lists, recipes and checks, but where they conflict with the roadmap (6.1) or Appendix F, the roadmap wins, and every line number and size in them is stale. Roadmap steps map onto them: S2.1 is O3, S2.2-S2.5 are P14, S2.6 is P7+P8, S2.7 is P12-P13, S2.8 is P9, S2.9 is P10, S1.2 is part of P15, S1.1 finishes P2.

### P0 - Test database isolation

**Goal:** `php artisan test` stops wiping the dev database, so every later phase can run the suite freely. Today `phpunit.xml` line 26 hardcodes `DB_DATABASE=eventschedule` (the live dev DB) and every Feature test runs `RefreshDatabase` (`migrate:fresh`).

**Targets:** `phpunit.xml`, `tests/TestCase.php`, `.github/workflows/test.yml`, `CLAUDE.md`.

**Steps:**

1. Ask the owner to create the database (R8):
   ```sql
   -- check the app user's host first: SELECT user, host FROM mysql.user WHERE user='eventschedule';
   CREATE DATABASE IF NOT EXISTS eventschedule_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   GRANT ALL PRIVILEGES ON `eventschedule_test`.* TO 'eventschedule'@'localhost';  -- or @'%' per the check
   FLUSH PRIVILEGES;
   ```
   Charset/collation match the `config/database.php` mysql defaults.
2. `phpunit.xml` line 26: `<env name="DB_DATABASE" value="eventschedule_test" force="true"/>`. The `force="true"` matters: PHPUnit `<env>` does not override an already-exported shell variable without it, so a stray `export DB_DATABASE=eventschedule` would silently re-point tests at dev.
3. Add a refuse-to-run guard to `tests/TestCase.php::setUp()`, BEFORE `parent::setUp()` (Laravel's setUp boots the app and fires `RefreshDatabase` -> a check after it is too late; `getenv()` works pre-boot because PHPUnit `putenv()`s the phpunit.xml values):
   ```php
   protected function setUp(): void
   {
       if (! str_ends_with((string) getenv('DB_DATABASE'), '_test')) {
           self::fail('Refusing to run: DB_DATABASE must be a dedicated *_test database (see phpunit.xml). Got: ' . getenv('DB_DATABASE'));
       }

       parent::setUp();

       $this->withoutVite();
   }
   ```
4. `.github/workflows/test.yml`, feature-tests job: change `MYSQL_DATABASE: eventschedule` to `eventschedule_test` and the matching `sed`/env line, since phpunit.xml now forces the new name. The dusk job (`laravel_test` DB) is untouched.
5. `php artisan config:clear && php artisan route:clear && php artisan view:clear`. Verify `bootstrap/cache/config.php` does not exist afterward - a cached config bypasses phpunit env values and is the classic way this isolation silently fails.
6. Verify isolation, then stability:
   ```bash
   mysql -u eventschedule -p -e "SELECT COUNT(*) FROM eventschedule.users;"   # before
   php artisan test                                                            # first run migrates eventschedule_test
   php artisan test                                                            # second run confirms stability
   mysql -u eventschedule -p -e "SELECT COUNT(*) FROM eventschedule.users;"   # after - MUST be identical
   ```
   Record any pre-existing test failures in the Campaign Log as "known reds" - later phases compare against this inventory.
7. Same commit: update CLAUDE.md. Replace the rule `- **Never run tests without asking first** - Tests will empty the database` with:
   ```markdown
   - **`php artisan test` is safe to run locally** - PHPUnit uses the dedicated `eventschedule_test` MySQL database (forced in `phpunit.xml`); it never touches the `eventschedule` dev database. `tests/TestCase.php` refuses to run against any non-`*_test` database.
   - **Never run `php artisan dusk` locally without asking first** - Dusk swaps `.env` with `.env.dusk.local` and wipes the database it points at. Browser tests run in CI.
   ```
   And rewrite the `## Testing` section's warning paragraph to match.

**Do NOT:** create `.env.testing` (a second, forgettable config source - phpunit.xml stays the single source of truth); add a `testing` connection to `config/database.php`; install paratest; touch `phpunit.dusk.xml` or `.env.dusk.local`.

**Follow-up (2026-08-03) - per-session schemas.** P0 isolated tests from the dev database but left every concurrent run sharing `eventschedule_test`, so two sessions running the suite at once dropped each other's tables mid-transaction and hung the suite on a `lock_wait_timeout`. `phpunit.xml` now bootstraps `tests/bootstrap.php` -> `tests/TestDatabase.php`, which runs after PHPUnit applies the `<env>` block and before Laravel boots, and redirects `DB_DATABASE` to `eventschedule_test_<token>` (token from `CLAUDE_CODE_SESSION_ID`, or `TEST_DB_TOKEN`). It also gives each run its own `LANG_OVERRIDES_PATH` and sets `TEST_TOKEN` so `Storage::fake()` roots itself per run. With neither variable set nothing changes, which is why CI is untouched. Runs that do share a schema serialize on an `flock`; schemas idle for `TEST_DB_PRUNE_DAYS` (default 3) are dropped by the next run.

Step 2's `force="true"` stays and still matters - the bootstrap derives the name from the forced value rather than trusting the shell, so an exported `DB_DATABASE=eventschedule` is still ignored. Step 3's guard was widened from `str_ends_with(..., '_test')` to `preg_match('/_test(_[a-z0-9]+)?$/', ...)` to admit the token suffix while still rejecting the dev database. The Do-NOT list above is unchanged and was respected. This needs a one-time root grant per machine:

```sql
GRANT ALL PRIVILEGES ON `eventschedule\_test\_%`.* TO 'eventschedule'@'localhost';
FLUSH PRIVILEGES;
```

The `\_` escapes are load-bearing: they make the underscores literal, so the pattern cannot match `eventschedule` or `eventschedule_test`.

**Dusk policy for the whole campaign:** never run `php artisan dusk` locally - it swaps `.env` with `.env.dusk.local`, which points at the dev DB, and `DatabaseTruncation` wipes it. Dusk verification happens in CI on each phase PR. If a local Dusk run is ever genuinely needed: ask the owner, create `eventschedule_dusk`, and repoint `.env.dusk.local` first.

**Verification:** step 6 counts identical; suite green twice; CI green. **Risk:** low - the named risk is Dusk config accidentally inheriting the change.

---

### P1 - Verification harness + Larastan

**Goal:** build every tool the postflight checklist references, capture first baselines, install the static-analysis net.

**Targets (all new):** `storage/refactor/` per Section 3.1; `phpstan.neon` + `phpstan-baseline.neon`; `BUGS_FOUND.md` stub (retired 2026-07-12); `tests/Support/NormalizesHtml.php`.

**Steps:**

1. Create `storage/refactor/` with its `.gitignore` (`baselines/`, `current/`).
2. Write `routes_snapshot.sh` (Section 3.6 spec: 4 permutations x 3 projections, refuses to run when config is cached) and a small diff helper or documented `diff`/`jq` one-liners.
3. Write `html_snapshot.php` (Section 3.3 spec: kernel dispatch, `putenv` array drivers pre-bootstrap, frozen clock, 2 normalizations, `urls.php` manifest with the 34 `for-*` URIs).
4. Write `graphic_baseline.php` (Section 3.4 spec: in-memory models, layout/count/locale/flag matrix, `manifest.sha256`, `--diff` triage mode). Verify the `EventGraphicGenerator` constructor signature against `GraphicController` before writing.
5. Write `js_smoke.sh` (Section 3.5 spec: headless Chrome dump + marker/mustache greps; page list supplied per phase).
6. Run all snapshot scripts once against the clean tree; diff each against itself regenerated (must be empty twice in a row - proves determinism on this machine). If a page or image is NOT stable across two runs on identical code, find the variance source and pin it (fixture, frozen clock, or a documented normalization) before declaring P1 done.
7. Ask the owner (R8), then `composer require --dev larastan/larastan`. Create `phpstan.neon`:
   ```neon
   includes:
       - phpstan-baseline.neon
   parameters:
       level: 5
       paths:
           - app
           - routes
           - database/seeders
   ```
   Then `vendor/bin/phpstan analyse --memory-limit=2G --generate-baseline` and commit both files. No `excludePaths` without a justifying comment.
8. Create `BUGS_FOUND.md` with the Appendix B template at top and no entries. (Retired 2026-07-12: the ledger was removed once its sole entry, BUG-001, was fixed; see Appendix B.)
9. Create `tests/Support/NormalizesHtml.php` (same two normalizations as the snapshot script) for use inside Feature tests.

**Verification:** every script runs green on the untouched tree; self-diff empty; `phpstan analyse` exits 0; `php artisan test` green. **Risk:** low - the named risk is snapshot scripts that pass by accident (empty output diffs empty); assert each script produced a nonzero file count.

---

### P2 - MarketingController data extraction

**Goal:** move ~3,100 lines of hardcoded data arrays out of `app/Http/Controllers/MarketingController.php` (5,405 lines): `getComparisonData()` (~2,218 lines at ~line 1455) and `getReplacementData()` (~866 lines at ~line 3673). Pure data relocation; proves the campaign workflow end to end.

**Tests first:**

1. Golden-fixture tests: call each method (via reflection if not public), `json_encode` the FULL return value with `JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`, and compare to committed fixtures `tests/fixtures/comparison_data.json` and `tests/fixtures/replacement_data.json`. Generate the fixtures from the UNMODIFIED code (golden-file pattern: write the fixture when absent, assert against it when present), inspect them, commit.
2. Feature smoke: GET every `marketing.compare_*` and `marketing.replace_*` route (flat-registered under the phpunit env), assert 200 + one distinctive per-competitor string.
3. HTML snapshot baseline for two representative pages (e.g. `/eventbrite-alternative`, one replacement page) via `html_snapshot.php`.

**Steps:**

1. Create `app/Services/Marketing/ComparisonData.php` and `ReplacementData.php`: plain classes, `public static function all(): array` (verbatim array cut-paste), plus whatever keyed accessor the controller call sites need.
2. The two controller methods become one-line delegates (they stay: CLAUDE.md and call sites reference them by name - R7).
3. Re-run fixture tests (byte-identical JSON), route smokes, and the HTML snapshot diff (empty).

**Verification:** gates 1-3, 5 (controller touched), 6, 11-14. **Risk:** low - arrays contain no code. **Manual QA:** open two comparison and one replacement page, view-source spot check.

---

### P3 - Event-graphic designs dedup

**Goal:** remove ~1,000 lines of copy-pasted GD helpers from `app/Services/designs/GridDesign.php` (906), `ListDesign.php` (835), `RowDesign.php` (578), which extend `app/Services/AbstractEventDesign.php` (2,126) yet duplicate helpers the base lacks (`addEventFlyerImage`, `loadAndDisplayEventImage`, `resizeAndDisplayImage`, `applyRoundedCorners`, `applyMaskToImage`, `createPlaceholderBackground`, `addEventQRCode`, ...).

**Verified facts that shape the work:** `applyRoundedCorners` and `applyMaskToImage` are byte-identical between Grid and List; Row carries VARIANTS with DIFFERENT SIGNATURES for several helpers (e.g. Row's `addEventFlyerImage(Event $e, $x, $y, $width, $height)` vs Grid/List's `(Event $e, $x, $y)`). An incompatible child override of a concrete base method is a PHP fatal - those helpers must NOT go to the abstract base.

**Tests first:**

1. Golden images: run `graphic_baseline.php` to capture the baseline manifest (session-local, not committed).
2. Committed structural unit tests: for fixed inputs, each of the 3 layouts generates without exception and returns expected dimensions/event counts. Plus a smoke test that simply instantiates all three design classes (catches signature-collision fatals that nothing else compiles).

**Steps:**

1. Build the evidence table first: for each duplicated helper, machine-diff the three bodies (`diff <(sed -n 'a,bp' GridDesign.php) <(sed -n 'c,dp' ListDesign.php)` etc.). Classify: identical-in-3 / identical-in-2 (Grid+List) / signature-conflicts-with-Row / divergent. Paste the table into the Campaign Log.
2. Identical-in-3 with identical signatures -> hoist to `AbstractEventDesign` (protected), delete from all three children. One helper (or one tight cluster) per commit.
3. Identical-in-2 (Grid+List), or anything whose Row variant has a conflicting signature -> new trait `app/Services/Concerns/RendersGdImages.php`, used by Grid and List only. Row untouched.
4. Divergent bodies stay where they are (Do-NOT list). `ListDesign::addText` override stays.
5. After each commit: regenerate `current/` golden manifest and diff - must be identical.

**Verification:** gates 1-3, 7, 11-14. ANY manifest hash change = the hoist changed behavior; fix it, never relax the comparison. **Risk:** medium - signature-collision fatals on code paths tests do not compile (mitigated by the instantiation smoke + golden matrix). **Manual QA:** open the event-graphic designer in the AP, generate and download each of the three layouts once.

---

### P4 - notDeleted() scope + RoleType enum

**Goal:** kill the two widest string repetitions: `->where('is_deleted', false)` (84 sites) and the `'venue'`/`'talent'`/`'curator'` literals (131/87/22 sites), per rules 5(c) and 5(d).

**Tests first:** Unit tests only (this phase is token-mechanical; the full suite is the characterization): `Role::notDeleted()->toSql()` equals `Role::where('is_deleted', false)->toSql()`; enum case values equal the exact current strings.

**Steps:**

1. New `app/Enums/RoleType.php` (rule 5(d)) and `app/Models/Concerns/HasNotDeletedScope.php` with `scopeNotDeleted($query)` returning `$query->where('is_deleted', false)`.
2. Grep for which models the filter is applied against; attach the trait to exactly those (survey says Role, Event, Sale, User, NewsletterSegment - verify).
3. Mechanical replacement, ONE pattern per commit, with grep-count bookkeeping recorded in the commit message (replacement count before == after):
   - `->where('is_deleted', false)` -> `->notDeleted()` only where the receiving builder's model is known and carries the trait (direct `Model::...`, relation builders, `whereHas` closures on trait-carrying models). Skip qualified columns (`'roles.is_deleted'`) and raw `DB::` sites.
   - `'venue'`/`'talent'`/`'curator'` -> `RoleType::X->value` in PHP comparisons/assignments/`where('type', ...)`, respecting the NEVER-touch list in 5(d). Blade files are NOT touched in this phase.
4. Re-grep: remaining literal counts must equal the documented skip inventory.

**Verification:** gates 1-3, 11-14; plus a route-surface self-check (cheap sanity - nothing should change). **Risk:** low - the named risk is replacing a literal inside a validation rule string or data array (forbidden by 5(d); the per-pattern commits keep review tight).

---

### P5 - Encoded-ID finder trait

**Goal:** collapse the `UrlUtils::decodeId` decode-or-404 preamble (231 controller call sites) per rule 5(e).

**Tests first:** 404-parity triples on two representative routes (e.g. `event.edit`, `newsletter.edit`): valid hash -> 200; garbage hash -> 404; hash of a nonexistent id -> 404. Plus one nullable-`find` site test (e.g. `venue_id` in an event-store payload) proving an invalid hash follows the existing null path, not a 404.

**Steps:**

1. New `app/Models/Concerns/HasEncodedId.php`:
   ```php
   public static function findByHashOrFail($hash) { return static::findOrFail(UrlUtils::decodeId($hash)); }
   public static function findByHash($hash) { return static::find(UrlUtils::decodeId($hash)); }
   ```
   (Delegating to `decodeId` preserves the dual Sqids/base64 path - L12.)
2. Attach to the models grep shows being resolved this way (Event, Role, Sale, Newsletter, NewsletterSegment, Webhook, Carpool models, EventPart, ...).
3. Replace ONLY the exact shapes listed in rule 5(e), one controller per commit. Leave chained builders and reused decoded ids.
4. Re-grep `UrlUtils::decodeId` in controllers; remaining count must equal the documented leave-list.

**Verification:** gates 1-3, 11-14. **Risk:** low - the named risk is replacing a site where the decoded id is reused later in the method (forbidden by 5(e)).

---

### P6 - routes/web.php physical split

**Goal:** `routes/web.php` (1,383 lines) becomes an order-preserving manifest of `require` statements over new files in `routes/web/`. Registration order is behavior (L8) - this phase's entire risk is ordering.

**Tests first:** none new - the P1 route snapshots plus `tests/Feature/RouteLoadTest.php` are the oracle. Capture fresh baselines (all 4 permutations, all 3 projections) at phase start.

**Steps:**

1. Cut the file into requires IN THE EXACT CURRENT SEQUENCE. Survey-derived map (re-derive the ranges by content before cutting):
   ```php
   // routes/web.php (manifest - ORDER IS LOAD-BEARING, see L8)
   Route::get('/robots.txt', ...);               // stays inline, first
   require __DIR__.'/web/hosted-guest.php';      // the hosted-subdomain group + its else branch - the if/else moves TOGETHER
   require __DIR__.'/web/app-update.php';        // (or leave these few lines inline)
   require __DIR__.'/auth.php';                  // position unchanged
   require __DIR__.'/web/public.php';            // sitemap, unsubscribe, tracking, webhooks, public ticket/feedback
   require __DIR__.'/web/app.php';               // the entire auth+verified+app_subdomain group incl. admin (~400 lines - one middleware group, do NOT re-group its interior)
   Route::get('/tmp/event-image/{filename?}', ...);   // stays inline, position between groups matters
   Route::get('/map-image/{id}', ...)->name('map.image');
   require __DIR__.'/web/marketing.php';         // the whole is_nexus if/else (all variants + non-nexus redirects)
   require __DIR__.'/web/blog.php';
   require __DIR__.'/web/selfhosted-guest.php';  // path-based {subdomain} counterparts
   Route::get('/{slug?}', [HomeController::class, 'landing'])->name('landing');  // LAST - catch-all
   ```
2. Each new file gets its own `<?php` + `use` imports (imports are per-file; copy the block, trim only what the file provably does not use - route:list catches mistakes).
3. NEVER wrap a `require` in a condition (it would split an if/else pair) and NEVER convert to `Route::group(fn () => require ...)` (adds group nesting attributes). Conditionals stay INSIDE their files exactly as-is; requires are unconditional.
4. Optionally split `marketing.php` further into per-branch files required from inside its if/else arms - same order guarantee.

**Verification:** gates 1-3, 5, 11-14 - and specifically: the UNSORTED `order.<env>.json` must be byte-identical for ALL FOUR permutations, plus `route:cache`/`route:clear` smoke. Also boot the branch tests never load: `IS_HOSTED=true APP_TESTING=false php artisan route:list | head` (L13). **Risk:** medium - ordering; entirely covered by the unsorted snapshots.

---

### The controller-split recipe (used by P7-P10, O3)

1. Fresh route baselines (Section 3.6).
2. Create `app/Http/Controllers/<New>Controller.php` extending the same base `Controller`, replicating EXACTLY any constructor injection and `$this->middleware()` calls relevant to the moved methods (the middleware column of the route snapshot verifies this).
3. For each method to move, grep its body for `$this->` FIRST: every private/protected helper it calls either moves with it (if used only by moved methods) or goes to a shared trait under `app/Http/Controllers/Concerns/` used by both controllers. NEVER duplicate a helper.
4. Cut methods VERBATIM (R3). Move the `use` imports they need.
5. In the routes file: change ONLY the class in the action array (`[RoleController::class, 'viewGuest']` -> `[RoleGuestController::class, 'viewGuest']`) plus the import. URIs, `->name()`, `->middleware()`, `->where()`, parameter names, and ORDER untouched.
6. Delete moved methods from the old controller outright - no `@deprecated` shims (routes are the only dispatch path into actions). Before deleting, grep the repo for `action(`, `redirect()->action`, and the old `Controller::class` outside routes and tests.
7. Delete the old controller file only when it is empty.

**Split verification (the oracle):** `surface.<env>.json` diffs empty for all permutations; `full.<env>.json` diffs touch ONLY `action` values, and the changed set matches the planned method list exactly - review it line by line. Then the full suite + `RouteLoadTest`.

---

### P7 - RoleController split A (guest/public surface)

**Goal:** move the unauthenticated/guest-facing methods out of `app/Http/Controllers/RoleController.php` (6,046 lines, 84 methods).

**Planned move set (verify the inventory by grepping the routes files before starting):**
- -> `RoleGuestController`: `viewGuest`, `listPastEvents`, `calendarEvents`, `request`, `follow`, `unfollow`, `checkEventPassword`, `guestSearchYouTube`, `showUnsubscribe`, `unsubscribe`, `unsubscribeUser`.
- -> `RoleFollowerController`: `following`, `bulkUnfollow`, `qrCode`, `previewLink`.

**Tests first:** per moved method lacking coverage, a route-level characterization (status, redirect target, one content assertion) in the path-based style the suite uses. `viewGuest` minimum set: schedule home 200; event-by-slug 200; event-by-id 200; event+`?date=` 200; unknown slug 404; embed variant 200.

**Steps:** the split recipe above. **Verification:** split oracle + gates. **Risk:** medium - missed `$this->helper()` coupling (step 3 of the recipe is mandatory, method by method). **Manual QA:** open one schedule guest page, one event page, follow/unfollow once.

---

### P8 - RoleController split B (admin/team/AI)

Same recipe, prereq P7. Planned move set: -> `RoleTeamController` (`createMember`, `storeMember`, `removeMember`, `updateMemberLevel`, `resendInvite`); -> `RoleMergeController` (`mergePreview`, `mergeInto`, the `mergeVenues*` cluster, `dismissVenueMergeSuggestion`); -> `RoleAiController` (the `generateStyle*`/`generateScheduleDetails*`/`getStylePrompt*`/`pollStyleImage*` clusters, `searchYouTube`, `saveVideo(s)`, `getTalentRolesWithoutVideos`, `testImport`). Core CRUD + verification + phone + audit-log + timezone methods stay in `RoleController`. Tests first: route characterization for each moved method lacking coverage (team-member add/remove and one merge flow at minimum). **Manual QA:** add/remove a team member, run one AI-style generation if configured, one merge preview.

---

### P9 - EventController split

Same recipe. `app/Http/Controllers/EventController.php` (4,252 lines, 68 methods):
- -> `EventGuestSubmissionController`: guest import/submit/parse (`showGuestImport`, `showGuestSubmit`, `guestImport`, `checkEmail`, `guestParse`, `guestUploadImage`), booking requests (`showBookingRequest`, `bookingRequest`), fan content (`submitVideo`, `submitComment`, `submitPhoto`), `votePoll`, `suggestPollOption`, `curate`.
- -> `EventModerationController`: the approve/reject pairs (video/comment/photo/poll-option), poll CRUD (`storePoll`, `updatePoll`, `deletePoll`, `togglePoll`), `downloadPhotos`, `clearVideos`.
- -> `EventImportController`: `showImportHub`, `showImport`, `import`, `parse`, `parseEventParts`, `scanAgenda`, `saveEventParts`.
- Stays: CRUD, accept/decline, publish/cancel/restore, flyer + AI-details endpoints.

Note: `EventController` uses the `ConvertsLocationToVenue` trait - the trait import follows whichever controller ends up owning the methods that call it. **Tests first:** guest-import happy path, curate flow, one moderation approve/reject pair, poll vote (some exist in `EventTest` - extend, don't duplicate). **Manual QA:** submit a guest event, approve one fan photo.

---

### P10 - TicketController split

Same recipe. `app/Http/Controllers/TicketController.php` (3,340 lines, 38 methods):
- -> `CheckoutController`: `checkout` (~line 840), `rsvp` (~1448), `success`, `cancel`, `paymentUrlSuccess`/`paymentUrlCancel`, `cancelRsvp`, `release`.
- -> `SaleAdminController`: `sales`, `handleAction`, `resendEmail`, `resendFeedbackEmail`, `sendFeedbackNow`, `cancelFeedback`, `importAttendees*`, `exportSales`.
- -> `PassController`: `passBook`, `passCancelBooking`, `resendPassLink`, `qrCode`, `view`, `scanned`, `scan`, `tickets`.

Existing `TicketingTest` + `PassBookingTest` are the characterization backbone - add only missing route smokes. Move code verbatim; payment flows get zero "improvements" in this phase. **Manual QA:** one free checkout, one QR scan, plus the paid-Stripe manual item from Appendix C.

---

### P11 - saveEvent characterization matrix (TESTS ONLY)

**Goal:** the full safety net for P12/P13, before touching `app/Repos/EventRepo.php::saveEvent()` (one ~1,538-line method, lines ~324-1860). A tests-only phase is legitimate: this matrix is a session of work by itself.

**Build:** `tests/Feature/Characterization/EventSaveCharacterizationTest.php` (split into several classes if it grows past ~600 lines), driven through the real `event.store`/`event.update` routes; direct `EventRepo::saveEvent` calls only for non-HTTP callers' shapes (WhatsApp/Eventbrite synthesized requests). Extend `CreatesScheduleData` with the helpers Section 3.2 names. Keep fixture language `en` so the Gemini translation path never fires (no external calls).

**The matrix - one test per cell, asserting COMPLETE resulting rows across `events`, `roles`, `event_role`, `tickets`:**

- Create x venue paths: (1) no venue; (2) `venue_id` of an existing venue; (3) venue fields creating a NEW venue - assert subdomain generated, gradient set, follower attach when `$followNewRoles`; (4) venue fields matching an existing venue via normalized lookup - assert NO new `roles` row; (5) `venue_id` + unclaimed venue + `venue_details_editable=1` and a blank field clears it; (6) same but flag absent - blank does NOT clear (`has()` vs `filled()`); (7) `claim_venue_ownership` sets owner + `default_role_id`.
- Members: new member creates a talent schedule (a `Role` row); owner auto-match by email; existing unclaimed member hash updates name/email; a CLAIMED member is NOT updated.
- Update-switching-venue: event moves from venue A to B; assert pivot rows.
- Recurrence: weekly + `days_of_week` persisted; recurrence end date; include/exclude dates; switching recurring -> one-time clears the fields.
- Timezone: schedule timezone `America/New_York`, wall-clock input -> stored UTC `starts_at`; the `timezoneOverride` parameter path.
- Tickets/addons/promos/parts: enable with 2 ticket types; update prices/quantities on existing; add + edit + delete in ONE update payload; event parts add/remove.
- Curators: `curators[]` attach with pivot values (`is_accepted`, `group_id`); a previously-attached schedule absent from `curators[]` is detached; venue/member attachments preserved when the curator tab flags are absent from the payload.
- Draft -> publish transition; update of a non-draft with a material change (venue swap) bumps `ical_sequence` (via `saveQuietly`) and dispatches attendee notification ONLY when `notify_attendees` is set (`Notification::fake`).
- Flyer: upload (`Storage::fake`); `clone_flyer_image` copies to a fresh path.
- Audit-log row on create and on update.
- `followNewRoles=false` (Eventbrite/WhatsApp path) attaches no follower.

**Verification:** the new suite green on UNMODIFIED code, committed. Any latent bug found -> R4. **Risk:** low.

---

### P12 - saveEvent extract-method decomposition

**Goal:** decompose `saveEvent` into private methods on `EventRepo` - extract-method ONLY, no collaborator objects (that is P13), no logic edits.

**The seam map** (survey-verified; re-locate by content - the P11 matrix runs after every commit):

| # | Extract as (private) | Survey lines | Responsibility / notes |
|---|---|---|---|
| 1 | `resolveVenue(...): ?Role` | 340-518 | venue_id decode; normalized dedup lookup; venue creation (subdomain, gradient); ownership claim + owner auto-match; follower attach; unclaimed-venue field edits (`has()`/`filled()` dance). Contains the chained `where('is_deleted', ...)->findOrFail` at ~341 - leave it (5(e)) |
| 2 | `resolveMemberRoles(...): array` | 520-623 | members[] -> new talent roles / unclaimed updates; owner auto-match; follower attach |
| 3 | `normalizeCustomFields(...)` | 634-716 | decodes JSON, name translation, `$request->merge(...)` - later code READS the merged values; keep the merge, do not return arrays instead |
| 4 | `filterCustomFieldValues(...)` | 718-748 | drops empties, option whitelisting |
| 5 | `applyEventAttributes(...)` | ~750-830 | `fill($request->all())`, NOT NULL boolean re-coercion (L6), category default, enterprise gate, local->UTC, slug |
| 6 | `applyRecurrenceConfig(...)` | ~831-905 | uses the GLOBAL `request()` helper (L1) - preserve tokens |
| 7 | `applyScheduleDefaultFields(...)` | ~906-931 | venue-membership gate, nullable flags |
| 8 | `applySponsorLogos(...)` | ~932-1010 | Pro sponsor logos |
| 9 | `snapshotChangeState(...): array` | 1011-1035 | draft-transition + old-values snapshot. MUST run BEFORE `save()` (dirty tracking); the inline comments there are the spec |
| - | `$event->save()` STAYS INLINE | ~1036 | the anchor - never extract, never reorder across it |
| 10 | `syncEventRoles(...)` | 1038-1186 | post-save venue handling, curator authoritative-tab detach, `roles()->sync`, per-role loop |
| 11 | `storeFlyerImage(...)` | 1187-1259 | upload > ai_flyer_image > clone_flyer_image priority order |
| 12 | hosted-publish block | 1260-1306 | read it in-session, then name it accurately |
| 13 | `syncTickets(...)` | 1307-1538 | |
| 14 | `syncAddons(...)` | 1539-1669 | |
| 15 | `syncPromoCodes(...)` | 1670-1719 | |
| 16 | `syncEventParts(...)` | 1720-1755 | includes the `whereNotIn(...)->delete()` + reload |
| 17 | `dispatchPostSaveEffects(...)` | 1757-1852 | external sync + webhooks (non-draft), audit chokepoint, `ical_sequence` saveQuietly bump, attendee notify |

**Procedure:** extract top-down, 1-3 seams per commit, running the P11 matrix after EVERY commit. Pass dependencies explicitly as parameters/returns; where the original wrote to a local reused later, return it. `saveEvent` ends as a ~60-line narrative around the inline `save()`.

**Traps:** L1 tokens preserved verbatim; never reorder anything across the `save()` anchor (seam 9 before, seam 10 after - their comments document why); seam 3's `$request->merge` is load-bearing; do not "clean" anything on the way through (R4 if you find bugs).

**Verification:** gates 1-3, 11-14; P11 matrix green after every commit. **Risk:** high - this is the campaign's riskiest phase; the matrix is the only thing that makes it safe. Do not start it without P11 merged.

---

### P13 - saveEvent collaborator extraction (optional)

**Goal:** promote P12's private methods into standalone classes ONLY where a method is self-contained or a second consumer exists: `app/Services/VenueUpserter.php` (from seam 1) and `app/Services/EventTicketSync.php` (seams 13-15). Everything else stays private on `EventRepo`.

**Rules:** constructor-inject or instantiate exactly as the repo's existing services do; method bodies verbatim; the P11 matrix stays green after each move. Do NOT merge `VenueUpserter` with `ConvertsLocationToVenue` (Do-NOT list - different scoping, ranking, and creation defaults). **Risk:** medium. **Manual QA:** create + edit one real event with a venue in the AP.

---

### P14 - RoleController update()/viewGuest() decomposition

**Goal:** after P7/P8 the two god methods live in smaller files - decompose them with the P12 discipline (extract-method only, seam map built in-session, 1-3 extractions per commit, suite after each).

- `update()` (~826 lines; already behind `RoleUpdateRequest` - the problem is post-validation logic): map the top-level statement blocks first (name/slug handling, image uploads, style/accent, links, payment settings, custom domain...), then extract block by block.
- `viewGuest()` (~466 lines): same treatment.

**Tests first (extends the P7 set):** custom-domain host variant, embed variant, password-protected event, curator schedule listing other schedules' events, `?date=` recurring instance; for `update()`: a full settings-save round trip pinning the resulting `roles` row column map, plus image upload (`Storage::fake`).

**Risk:** high - same class as P12; the seam map must be built by reading, not assumed. **Manual QA:** edit a schedule's settings end to end (name, image, links), reload, verify.

---

### P15 - TicketController checkout()/rsvp() decomposition

**Goal:** decompose `checkout` (~608 lines) and `rsvp` (~271 lines) inside the post-P10 `CheckoutController`, P12 discipline.

**Tests first (extends TicketingTest):** promo-code applied to a PAID sale (not just validated), volume discount (`TicketVolumeDiscount`), sold-out rejection, and each payment-method branch that is testable offline - otherwise characterize up to the redirect-out (assert the redirect URL shape and the pending `sales` row).

**Risk:** high - money paths. Extraction only, tokens preserved, no error-handling "improvements". **Manual QA:** the Appendix C Stripe test-mode purchase.

---

### P16 - Model boot() closures -> Observers

**Goal:** move `Event::boot()` (~lines 143-290: saving + deleting closures) and `Role::boot()` (~lines 194-350: saving + deleting + updating closures) into `app/Observers/EventObserver.php` / `RoleObserver.php` per rule 5(f).

**Tests first - pin each closure behavior:** markdown `*_html` fields populated on save; `*_normalized` recomputed when name is dirty; email lowercased; `starts_at` change re-keys the `sold` JSON and sale `event_date`; name-dirty resets `name_en`/translation attempts; Role email change nulls `email_verified_at` and sends verification (hosted config on, `Notification::fake`); deleting cancels active boost campaigns (Meta unconfigured -> `MetaAdsServiceFake` path, status still updated).

**Steps:** one model per commit; `#[ObservedBy(EventObserver::class)]` on the model; one closure -> one observer method, body verbatim; delete the emptied `boot()` override. Optional same phase: the Event/Role `deleting` boost-cancellation bodies are near-identical copy-paste differing in log keys - a shared `CancelsBoostCampaigns` concern is allowed ONLY if the per-model log context keys are preserved exactly.

**Verification:** gates 1-3, 11-14. **Risk:** low-medium (rule 5(f) makes it mechanical). **Manual QA:** save an event and a schedule in the AP; delete a throwaway event.

---

### P17 - FormRequest conversion wave

**Goal:** convert the inline `$request->validate()` sites that pass ALL FOUR gates of rule 5(a) - roughly half of the 124. One controller per commit, starting with `NewsletterController` (12 sites), then the post-split Role/Event/Ticket controllers.

**Tests first, per converted action lacking coverage:** happy path + one validation failure pinning the CURRENT failure semantics (redirect target + `assertSessionHasErrors` keys, or the 422 JSON shape for AJAX).

**Steps:** per site: verify the 4 gates -> create the FormRequest (rules literal verbatim, `authorize()` returns true) -> swap the type-hint -> DELETE the inline call -> keep all `$request->all()`/`input()` reads untouched. Sites failing any gate are recorded in the Campaign Log inventory as kept-inline with the reason.

**Verification:** gates 1-3, 11-14. **Risk:** medium - validation-ordering semantics; the 4 gates are the whole defense. **Manual QA:** trigger one validation failure per converted form, confirm identical message and redirect.

---

### P18 - Policy consolidation (optional)

**Goal:** fill the two stub policies (`app/Policies/EventPolicy.php`, `RolePolicy.php`) with real logic for the ~28 EXISTING `authorize()`/Gate call sites only, per rule 5(b). No mass conversion of inline checks.

**Tests first:** for each authorize() site, an allowed + a denied case pinning the current status code. **Risk:** low. **Manual QA:** none beyond the tests.

---

### F1 - event/edit JS extraction to Vite

**Goal:** stage-A verbatim relocation of the inline JS in `resources/views/event/edit.blade.php` (7,942 lines, ~3,904 of JS). IMPORTANT correction to folklore: this page is ALREADY a Vue app (`createApp` around line 4837 using the global build `public/js/vue.global.prod.js`, `@json` data passing, only ~8 Alpine `x-data` islands). The work is moving it into the Vite build, not rewriting it.

**The shared stage-A recipe (F1, F2a, F3, F4):**

1. **Behavior inventory first** (Section 3.5 layer 1) - the port-and-tick checklist.
2. New entry `resources/js/pages/<view>.js` (e.g. `event-edit.js`); add it to the `input` array in `vite.config.js`; add `@vite('resources/js/pages/event-edit.js')` in the view where the old `<script>` sat. Config edit only - no new npm deps (R8).
3. **Data island:** ALL server-interpolated values (`@json($x)`, `{{ $flag ? 'true' : 'false' }}`, `__()` strings) stay in ONE small nonce'd inline script ABOVE the entry:
   ```blade
   <script {!! nonce_attr() !!}>
     window.EventEditConfig = { event: @json($event), venues: @json($venues), i18n: { save: @json(__('messages.save')) }, ... };
   </script>
   ```
   In the moved code each former interpolation becomes a `window.EventEditConfig.x` read. Inline scripts execute in document order and Vite entries are deferred modules, so the island is guaranteed to run first.
4. **Blade `@if` around JS blocks:** emit the flag into the island and convert the guard to runtime `if (EventEditConfig.flag) {...}`; for a large plan-gated block, a conditional `@vite` of a second entry is also acceptable - pick per block and note the choice.
5. **Strict-mode audit** (L4): inventory every top-level binding shared across script-block boundaries; pin shared ones to `window.` explicitly. For this page that includes the implicit global `app = createApp(...)`.
6. **Vue import:** `import { createApp, ref } from 'vue/dist/vue.esm-bundler.js'` (L5). Remove the `vue.global.prod.js` script tag only when EVERY Vue consumer on the page has moved. `sortable.min.js` / intl-tel-input tags stay (they set globals the moved code reads).
7. Add the `data-vue-mounted="1"` marker in `mounted()` (Section 3.5 layer 3).
8. Existing `v-pre`/`<x-user-text>` guards in the markup are untouched (L3).

**F1 specifics:** move the main `createApp` block (~4836) and the shared-helper block (~197, e.g. `var use24hr`) first; a tiny scroll-guard block (~163) may stay inline with its nonce. Partial extraction is acceptable - behavior first, completeness second.

**Verification:** gates 1-3, 4, 8, 9, 10, 11-14; plus create + update an event end to end via the suite AND once in the browser. **Risk:** medium (L4/L5 class). **Manual QA:** full event-edit click-script - date/time pickers, venue selector, ticket rows add/remove, recurrence UI, image upload preview - in light + dark + one RTL locale.

---

### F2a - role/edit JS extraction to Vite

Same recipe. `resources/views/role/edit.blade.php` (7,953 lines, ~4,470 of JS, 75 jQuery + 59 Alpine occurrences - this is the jQuery-heavy page; the global `jquery.min.js` include in `layouts/app.blade.php` can only be dropped after F2b finishes and a repo-wide grep shows zero jQuery consumers). Move the main monolith block (~4358-7692) and the early block (~119-877) into `resources/js/pages/role-edit.js`. jQuery code moves AS-IS in stage A (the bundle can reference `window.$` while the global include remains). **Manual QA:** schedule-settings click-script (links editor drag/reorder, image croppers, color pickers, save/reload) in light + dark + RTL.

---

### F2b - role/edit jQuery/Alpine -> Vue per widget

**Goal:** stage B - convert the moved role-edit JS one WIDGET per commit (sortable link list, image croppers, color pickers, ...) from jQuery DOM-poking to Vue components mounted on the same markup; Alpine islands convert opportunistically (CLAUDE.md migrate-when-touching rule).

**Rules:** never mix a stage-B conversion into a stage-A move commit; one widget per commit so reverts are surgical. This is the ONE phase class verified primarily by interaction checklist rather than diffs: per widget, write the checklist (from the F2a behavior inventory), convert, tick every item in the browser, and run Dusk in CI. When the LAST jQuery consumer in the repo is gone (grep `\$(`/`jQuery(` across resources/), drop `jquery.min.js` from `layouts/app.blade.php` in its own commit. **Risk:** high - behavioral fidelity of ported handlers (delegation order, event timing). **Manual QA:** the per-widget checklists, Safari + one mobile pass.

---

### F3 - Calendar partial JS extraction (6 consumers)

**Goal:** `resources/views/role/partials/calendar.blade.php` (3,972 lines, ~2,051 of JS, Vue global build) is `@include`d by FIVE views (the event page's copy went in 2026-10): `home`, `role/show-guest`, `role/show-guest-embed`, `role/show-admin-schedule`, `role/show-admin-availability`. Extract its JS into ONE shared entry `resources/js/pages/schedule-calendar.js` via the stage-A recipe.

**Key point:** the consumers pass different include parameters (`route`, `tab`, `category`, ...) - the PARTIAL keeps emitting its own per-page config island, so it keeps owning its data contract; the shared entry reads the island.

**Verification:** all stage-A gates, and the mount smoke + manual pass must exercise ALL SIX consumer pages, embed variant included. Dusk: calendar month navigation + event click-through on 2 consumers. **Risk:** high - blast radius; do this only after F1 or F2a has proven the pattern. **Manual QA:** click through the calendar on all six pages, light + dark, one RTL locale, plus the embed on a third-party-style test page.

---

### F4 - event/import + graphic/show JS extraction

Same stage-A recipe, smaller: `resources/views/event/import.blade.php` (~1,754 JS lines) -> `resources/js/pages/event-import.js`; `resources/views/graphic/show.blade.php` is no longer part of this: it was rebuilt on 2026-10-08 as one Vue mount with one copy of every field (about 450 lines of script where there were 1,554), held by `tests/Feature/GraphicPageTest.php`. No Dusk additions - the import page is manual QA (import wizard run with a text paste + an image). **Risk:** medium.

---

### F5 - event/show-guest server-side detangle (optional)

**Goal:** `resources/views/event/show-guest.blade.php` (2,354 lines) is a server-side tangle: 37 `@php` blocks + 194 conditionals. Extract the `@php` logic into a view-model class (an `app/View/` directory already exists) built in the controller (post-P14 `viewGuest`), passed to the view; the template keeps identical output.

**Tests first:** normalized-HTML snapshots (Section 3.3) of a fixture event page in 4 states: tickets on / tickets off / recurring / RTL locale. **Steps:** one `@php` block per commit -> move computation into the view-model, replace the block with property reads; snapshot diff after each. **Risk:** medium. **Manual QA:** view one real event page in all 4 states.

---

### O1 - for-* marketing consolidation (stretch)

**Goal:** the 34 `resources/views/marketing/for-*.blade.php` pages (31,311 lines) share an identical skeleton (`<x-marketing-layout>` + slots + `<x-sub-audience-card>` grid) and differ only in copy/JSON-LD. Consolidate into ONE data-driven template + per-page data files.

**Hard gate:** normalized-HTML snapshots of ALL 34 pages must be BYTE-IDENTICAL before and after (the SEO copy is load-bearing and CLAUDE.md forbids altering curated WP content). If identical output cannot be achieved, ABANDON the phase - do not ship approximate.

**Steps:** snapshot all 34 -> build the template + extract one page's data -> route it through the new template -> diff -> repeat page by page (each page its own commit). Routes, controller method names, and `getDocSearchIndex()` untouched (R7). **Risk:** medium, contained entirely by the gate. **Manual QA:** eyeball 5 of 34 pages + view-source one.

---

### O2 - NoFakeEmail blocklist -> data file (optional)

**Goal:** `app/Rules/NoFakeEmail.php` (3,664 lines) is a domain blocklist as code. Move the array to `app/Rules/data/fake-email-domains.php` (a `return [...]` file), `require`d once and cached in a static property.

**Tests first:** N known-blocked domains rejected, N allowed domains pass, and the loaded array COUNT equals the current count (pin the number). **Risk:** low.

---

### O3 - AdminController + NewsletterController splits (optional)

Same controller-split recipe. `AdminController` (3,146 lines, 48 methods) -> by admin area (e.g. `AdminScheduleController`, `AdminLogController`, `AdminSupportController` - derive the grouping from the route names in-session); `NewsletterController` (1,424 lines) -> user vs admin surfaces if route analysis supports it. **Manual QA:** click one flow per moved admin area.

---

### O4 - Marketing route-block dedup (stretch)

**Goal:** routes/web.php's marketing section registers near-duplicate blocks (a flat `is_testing` block and a domain-scoped block). VERIFIED: they are NOT byte-identical (`/analytics` and `/newsletters` root redirects exist only in the domain block; `/wp/*` placement differs).

**Hard gate:** first produce an explicit diff table of the two blocks. If the table exceeds ~10 lines, SKIP the phase. Otherwise parameterize the differences into a shared registration function and prove equality with the UNSORTED per-permutation route snapshots. **Risk:** medium; L8 and L13 both apply in full.

---

## 7. Appendices

### Appendix A - Session-notes template

Keep per-phase notes (scratch, not committed) in this shape; the durable summary goes to the Campaign Log.

```
Phase: P__  Branch: refactor/p__-____  Started from: <sha>
Baselines generated: routes[ ] html[ ] graphics[ ]
Characterization commit: <sha>
Behavior inventory / seam map: ...
Skip/keep inventory (with reasons): ...
Postflight: 1[ ] 2[ ] 3[ ] 4[ ] 5[ ] 6[ ] 7[ ] 8[ ] 9[ ] 10[ ] 11[ ] 12[ ] 13[ ] 14[ ]
Bugs found: BUG-___ ...
```

### Appendix B - Bug ledger (retired)

Retired 2026-07-12: the standalone `BUGS_FOUND.md` ledger was removed once its sole
entry, BUG-001, was fixed. Bugs surfaced during characterization are now pinned in-test
(R4 step 2) and reported privately to the owner (R4 step 3); the owner schedules the fix
as a standalone commit that flips the pinned test (R4 step 5).

### Appendix C - Manual-QA menus

Automation cannot cover these (Section 3.5); present the relevant items to the owner at gate 13.

**Every phase:** the pages/flows the phase touched, opened once in light AND dark mode.

| Phase type | Owner checklist |
|---|---|
| P2 / O1 (marketing) | Visual pass on affected pages (O1: 5 of 34) + view-source spot check |
| P3 (graphics) | Open the AP graphic designer, generate + download all three layouts |
| P11-P13 (saveEvent) | Create + edit one real event with venue and tickets in the AP |
| P7-P10 / O3 (splits) | Click one flow per moved area; Carpool + Boost click-throughs if their routes moved; paid Stripe TEST-MODE purchase end to end (buy, sale row, email, check-in) when ticket/checkout code moved; Google Calendar OAuth connect/sync if its controllers moved; 2FA login if auth/profile moved |
| P16 (observers) | Save an event + a schedule; delete a throwaway event |
| P17 (FormRequests) | Trigger one validation failure per converted form - identical message and redirect |
| F-phases (JS) | The phase's full click-script (drag-drop, pickers, previews, autosave) in light + dark + one RTL locale; Safari + one mobile pass; embed page for F3 |
| Anything emailing | Send via existing test-send affordances to a real inbox; check Gmail + one dark-mode client |
| Anything date-heavy | Create an event across a DST boundary in a non-UTC schedule |

### Appendix D - Corrections to folklore

Facts verified against the tree that contradict what a fresh session might assume. Do not "fix" these assumptions back.

1. `event/edit.blade.php` is ALREADY a Vue app (global build, `createApp` ~4837); its "178 Alpine directives" were mostly Vue `@click` shorthand miscounted. Only ~8 real `x-data` islands. `role/edit.blade.php` is the jQuery-heavy page (75 uses).
2. `RoleController::update` and `TicketController::checkout` already use FormRequests (`RoleUpdateRequest`, `TicketCheckoutRequest`) - their problem is post-validation size, not inline validation.
3. `ConvertsLocationToVenue` lives at `app/Services/Concerns/` and matches against the importing user's OWN venues; `saveEvent`'s venue dedup is global with different creation defaults. Same concept, different behavior - never unify.
4. The two nexus marketing route blocks are NOT copies of each other (O4's gate exists because of this).
5. The GD graphics pipeline is fully deterministic (no randomness, no wall-clock reads) - byte-identical golden images are a valid oracle on one machine.
6. Inline `on*=` handlers: the codebase is already clean (0 real occurrences) - no cleanup phase needed.

### Appendix E - Campaign Log

Update the row when a phase merges (and add known-reds/inventories as indented notes). This table is the cross-session state - keep it accurate.

Rows below the July phases are the 2026-11-28 roadmap steps (Section 6.1). The Branch column is historical: work is on main now.

| Phase | Status | Branch | Merged sha | Date | Notes |
|-------|--------|--------|-----------|------|-------|
| Refresh | done | main | 12d62c5c4 | 2026-11-28 | Playbook refreshed against today's tree: Section 0 (target state, domains), the shared-checkout rules, Section 3.9, the Stage 0-3 roadmap, Appendix F. |
| S0.1 | done | main | 77e7016c3 | 2026-11-28 | `storage/refactor/routes_snapshot.php` + `RouteSurfaceSnapshotTest`. Proven by plants in a worktree with its own vendor: two routes swapped (order differs in all four), middleware on the domain-group home route (surface differs in the two hosted only), an action moved (fails without `--split`, prints `HomeController@home -> MarketingController@home` with it), `HasMiddleware` on HomeController (surface differs in all four), a cached config (refused), the env not passed (the test fails). The swap and the `HasMiddleware` plant were MISSED by the first version (a URI-sorted list; a symlinked vendor that loaded the shared checkout's HomeController), which is why each net is proven by a plant. |
| S0.3 | done | main | 1f5c48a0b | 2026-11-29 | 99 methods over 150 lines seeded (top: saveEvent 2,149, update 1,431, viewGuest 844, getDocSearchIndex 839, translateData 650). Plants in a worktree with its own vendor: a listed method grown by one line, a new 152-line method, a rename (both the new key and the stale one reported), a duplicate key, a stale entry for a 38-line method (all fail); a shrink with SIZE_BASELINE_WRITE=1 lowered 390 to 389 and dropped the stale entry; braces in strings, heredocs, closures and anonymous classes measured right. Found on the way: opcache serves a rewritten baseline stale within 2 s, so the test invalidates it before each read. |
| S0.5 | done | main | 30aa3a0e8 | 2026-11-29 | `Tests\Support\MarketingSources` behind the eight marketing scans. Proven by a new, unnamed `app/Services/Marketing/ZzPlantedCopy.php`: one banned phrase per scan, all eight failed (GA, trial, plan price, priceCurrency, tier allowance, nothing-mailed, link reading, recipients a month, notify-me phrasing); before this commit all eight would have passed it. `PlanFigures.php` is now scanned too and is clean. |
| S0.2 | done | main | f4776322e | 2026-11-29 | Two runs of an unchanged tree identical (flat and hosted). Plants in a worktree with its own vendor: one word in `show-admin-team` changed exactly `admin-team-as-owner` and `-as-admin` (the viewer's is a redirect); a line in `role/show-guest` changed the seven flat and five hosted guest pages and nothing else; the schedule's name altered in `viewAdmin()` changed every admin tab that renders. Found, not fixed (pre-existing, no test reaches them): the event page lazy loads `Role::subscriptions` once per schedule the event is on (`RoleBillable.php:39` via `event/show-guest`); the dashboard runs one `roles` query 12 times (`User.php:1114` via `HomeController::home`). Both belong in `PageQueryScalingTest` with their fix. |
| S0.4 | done | main | 31c753f19, blocking from the next commit | 2026-11-29 | Plants in a worktree, all caught at level 0: a moved block calling a helper left in the controller (`method.notFound`), a variable defined above the cut (`variable.undefined`), a `use` line left behind (`class.notFound`), an old signature (`arguments.count`). Found: `app/Http/Kernel.php` is dead (Laravel 12 registers middleware in `bootstrap/app.php`, and nothing references the Kernel) and names two classes that do not exist; a session reading it would think middleware lives there. Removing it is its own small commit. |
| S0.6 | done | main | 825cb3753 | 2026-11-29 | `TestShardsTest`: two shards that each miss a route the other requested report only the route neither did, and the report leaves the exit code alone. End to end in a worktree: a RouteLoadTest-only shard recorded 1,125 routes (the testing permutation's count in S0.1) and 257 requested; the merge refused it as incomplete, as it should, and printed the list once marked complete. The whole-suite number comes from CI's query-guard job summary. |
| S0.8 | half done | main | d5ec16206 | 2026-11-29 | The switch, off by default. The run that counts the tests reaching out has not been made. |
| S1.1 | done | main | 6679ab82e | 2026-11-29 | `getDocSearchIndex()` (839 lines) and `docFeaturesOffered()` moved verbatim to `App\Services\Marketing\DocSearchIndex::entries()` / `featuresOffered()`; the controller keeps both names as one-line delegates, so `docsSearchIndex()` and the six reflection tests run unchanged through the old entry points. The moved text differs from the original in exactly four lines (two signatures, `$this->docFeaturesOffered()`, `$this->planPrice` x2 on one line). Proven: the index dumped through the controller under hosted AND selfhost identical before and after; all 93 page snapshots (now with `hosted-docs-search-index`) identical; PHPStan clean; GA, trial and price copy planted in the new file failed their three scans; 283 tests by path green; `sitemap:lastmod` unchanged (no page dates from this method). NotifyMeCardClaimTest no longer cuts the index out of the controller: it is a file of its own, now scanned on its own and clean. Size-baseline key moved; CLAUDE.md, config/docs.php, DocsUtils and two skills name the new class. MarketingController: 3,016 lines (9,956 before P2). |
| S0.2 fix | done | main | 3f1c7882e | 2026-11-29 | The harness drew every page after the first signed-in one with that first user's schedules: `app('userRoles')` is a singleton, which lives one request in production and the whole test in a test app. A viewer of Snap Talent alone saw the owner's venue and curator on their dashboard. Each page now starts with `forgetInstance('userRoles')` and `AdminAlertService::flush()`; 17 pages changed (all as admin, viewer or platform admin), two runs identical. S1.1's comparison stands (both sides had the same artifact). **Finding for the suite (not fixed):** any feature test that requests as two users in one body has the same trap; `TestCase::call()` could forget `userRoles` per request, which would need a full run to see which tests lean on it. |
| S1.3 | done | main | (this commit) | 2026-11-29 | `getNextStepItems()` to `App\Services\Dashboard\NextSteps::items()` (an instance: its `nextStepsDismissedBefore` flag is read after the call), `getPendingActionItems()`, `incomingTransfers()` and the sort to `App\Services\Dashboard\PendingActions` (static). Moved lines differ only in signatures, `$this->` to `self::`, and the property made public; the three call sites in HomeController changed, no delegates (no test reflects them). HomeController 1,830 to 1,100 lines. Proven: the dashboard's view data (next steps, pending actions, the flag) for five owners (new; busy with a request and a dismissed step; Pro with an incoming transfer; free with priced tickets; an admin member) identical before and after; 93 page snapshots identical; PHPStan clean; 453 tests by path green. The size ratchet caught `home()` growing one line from the move; kept at 277. References in comments, three views' `@php` notes and two tests renamed; size-baseline keys moved. Pint also dropped an import of `Sale` that was already unused. |
| S1.2 | done | main | (this commit); nets f3185352c | 2026-11-29 | Nets first, on their own commit: `PriceSaleLegCharacterizationTest` (7 tests reading back every row an order writes: individual tickets with volume, promo, an add-on and a card split seat by seat; one attendee; a guest list that does not fit, which writes nothing; one sale with answers by field index and a card that pays it all; payment-link mode; a Stripe cart across two schedules of one owner, sorted legs, one card drawn down under the 50-cent floor, the Stripe session's payload and the followers it makes) and `ApiSaleStoreErrorsCharacterizationTest` (ten refusals of `POST /api/sales`, word for word). Seven mutations planted in the controller (last-seat rounding, the card's floor, the opt-in's confirm, the leg sort, the answers' fallback index, the card's seat order, payment-link zero) each failed it. Then ten methods moved verbatim: `resolveCheckoutLegs`, `cartEligibilityError` to `Services\Ticketing\Checkout\ResolveLegs`; `claimSeatsForLeg`, `assertLegTicketsAvailable`, `newSaleForLeg` to `OpenLegSale`; `resolveOrderGiftCard`, `priceSaleLeg` to `PriceLeg`; `assertSaleDateIsTheEvents` to `Services\Ticketing\SaleDate::assertIsTheEvents()`; `captureAudienceOptIn(For)` to `Services\Ticketing\AudienceOptIn`. All static, original names but the one; `refuseCartLeg` stays (it builds a response). Moved lines differ only in signatures and `$this->` to `self::`/`SaleDate::`. Not `app/Actions`: 6.2 says an Action has one `handle()`, and these are groups of helpers, so the first Actions would have broken the convention. TicketController 4,190 to 3,322 lines; the size key for `priceSaleLeg` moved. Comments naming the old place renamed in app, tests, two Blade comments and CLAUDE.md, except `event/tickets.blade.php:988`, a `//` comment inside a script the browser receives, kept so the page's bytes do not change. Found: a negative or non-numeric donation never reaches `resolveCheckoutLegs()`'s guard, the form request refuses it first; and two event custom fields that land on one index (an explicit `index` and a later field's fallback position) keep the later answer only (pinned, not a bug report: it needs an owner to set an index by hand). |
| S1.4 | done | main | (this commit); nets 51ab3ece1 | 2026-11-29 | `ticketRow()`, `addonRow()`, `partRow()` and `keepAttachments()` to `App\Services\Events\Api\CarryOver`, and `externalIdFrom()`, `upsertAsked()`, `eventWithExternalId()`, `externalIdConflict()`, `externalIdLockKey()`, `isDuplicateExternalId()` and `takeExternalId()` to `App\Services\Events\Api\ExternalIds`, all static (Services, not Actions: helper groups, as in S1.2). Moved bodies differ from the originals only in signatures and `$this->` to `self::`/the class; `keepAttachments()`'s docblock, which sat above `takeCustomFieldValues()`'s, went with it. ApiEventController 1,944 to 1,651 lines. Nets first: 28 planted breaks in the moved code, 22 caught by the existing API tests; of the six, the add-on's description and the duplicate-key race are now held (51ab3ece1), `seating_band` and a part's description and end time are kept by `saveEvent()` too (the tests pin the outcome), and an empty `external_id` is turned into null by the middleware before the helper sees it. Found and left as it is (R4, noted in the new test): an add-on row sent back with its id but without `type` is refused by validation, though the update would lay the stored row under it. |
| S1.5 | done | main | (this commit); nets 879c64a9f | 2026-11-29 | The 195 lines of `store()` after its validation and the emailed-code check, verbatim, to `App\Actions\Accounts\RegisterUser::handle()`, the first class in `app/Actions` and shaped as 6.2 says (`final`, one `handle()`, nothing to inject); `store()` takes it by method injection and calls it in their place. Two comments that said "a few lines up" / "this controller" about the code check now say where it is. The validation, the code wall and the setup branch stay in the controller, so the plan's `forceEnv` and temp `.env` nets were not needed for this move. `store()` 372 to 178 lines; `handle()` is 200 and listed in the size baseline with that reason. Nets first: 54 planted breaks in the half that moved, 17 caught by the existing sign-up tests; `RegisteredUserStoreCharacterizationTest` (21 tests) catches 32 of the other 37, and the 5 left are held by a second copy (`CaptureUtmParameters` seeds the session from `es_attribution` before `store()` runs; `User`'s saving hook lowercases the address). Pint also shortened five `\App\Models\PageView::` calls in the controller to the imported name. Thirteen comments in other files (code, two tests, docs/CACHING.md) that named the controller for behaviour that moved now name the Action. |
| S2.1 | done | main | (this commit); nets 61aaa421e | 2026-11-29 | The controller-split recipe, one controller per admin page: `AdminUserController` (users), `AdminRevenueController` (revenue, cancel orphaned subscription), `AdminAnalyticsController`, `AdminUsageController` (usage, and the translation retry its page posts), `AdminGrowthController` (with `GROWTH_LIVE_HEADER`), `AdminReferralController`, `AdminScheduleController` (list, edit, plan, details, take down, restore, verify email and phone), `AdminQueueController`, `AdminLogController` (the log viewer and the audit log), `AdminBoostController` (boost, credit, limit, boost approve and refund, promotion approve and reject), `AdminSaleController` (approve, refund), `AdminSettingsController`, `AdminDomainController`, `AdminAppUpdateController`. `getDateRange()` and `getTrendData()`, which six of them read, went to the trait `Traits\AdminReportPeriods` (never duplicated); every other helper went with its only callers. `AdminController` keeps the re-auth pair. All 66 methods and the constant are in exactly one new file, byte for byte with their docblocks; routes/web.php changed only the class in 53 action arrays, one comment and the imports. Nets first: the 15 routes no test requested (S0.6) are each requested once (`AdminUnrequestedRoutesCharacterizationTest`; flush-pending stopped before its TRUNCATE, which would commit the test's transaction). Nine size-baseline keys moved. The one comment left naming `AdminController::growth()` is a `//` inside the growth page's inline script, which reaches the browser (R1). |
| S2.2 | done | main | (this commit); nets 7f80994e7 | 2026-11-29 | The 163 lines at the top of `RoleController::update()` (demo mode, the calendar directions drawn on the page, the Pro and Enterprise gates, the list markers, the owner's calendar fields, curator defaults, `sponsor_logos`, Stay22, gift card amounts) verbatim to `App\Services\Schedules\ScheduleSaveGuard::apply()`, and `mailServerMovedWithoutPassword()` (update() and the Test email button both ask it) to the same class, static (a group of rules, not an Action: Services, as in S1.2). The one line not carried is `$isOwner = ...`, which update() still needs after the guard: it is computed just before the call and passed in. The guard still runs before the calendar blocks that save as they go, and the mail check right after it. update() 1,431 to 1,272 lines; apply() is 166 and listed in the size baseline with that reason. Nets first: 44 planted breaks, 19 caught by the 63 schedule-save test files; `RoleUpdateFieldGroupsCharacterizationTest` (11 tests) catches 22 of the other 25, and the 3 left are held twice (validation refuses a gift card amount that is not positive; the sponsor block asks for Pro and no demo mode itself; the third is the finding below). Found and pinned, not fixed (R4): demo mode's `$request->files->remove('profile_image')` (and header, sponsor logos) does not stop the upload, because the form request already holds its own copy of the uploaded files, so a demo visitor's new profile image is stored. CLAUDE.md names the new home of the mail check. |
| S2.3(a) | done | main | (this commit); nets cc82b0daa | 2026-11-29 | Nine sections of `RoleController::update()` became private methods right after it, in the order they ran, each block byte for byte (its leading comment included): `applyCustomFields`, `applyCustomLabels`, `normaliseEventCategories`, `recordEventCategoryChanges`, `provisionCustomDomain`, `syncGroups`, `saveUploadedImages` (returns the refusal its three early returns gave, `?RedirectResponse`), `applyAiImages` (returns `$aiImageRejected`, the one value a section handed on) and `saveSponsors`. Each call passes exactly what the section read from before it (`~/.claude/plans/refactor/blockvars.py`: first use inside is a read; and nothing it set is read after, but for that one flag); the only new lines are the nine calls, the signatures and two returns. update() 1,272 to 588 lines; `applyCustomFields` is 154 and listed. Nets first: 33 planted breaks, 14 caught by 64 schedule-save files (no test had posted `event_categories` at all); `RoleUpdateSectionsCharacterizationTest` (11) catches 14 of the other 19, the 5 left explained in its docblock. Found and pinned, not fixed (R4): the "N events updated" flash after a category rename is overwritten by the redirect's "Schedule updated". |
| S2.9 | done | main | (this commit); nets 411781138 | 2026-11-29 | The controller-split recipe, one controller per thing the routes are for: `TicketCheckoutController` (checkout, `refuseCartLeg`, rsvp, the purchase landing pair, success, cancel, the payment-link pair, release, cancel RSVP), `SaleAdminController` (the Sales tab, `SALES_PER_PAGE`, its four data helpers and `salesQuery`, feedback now and cancel, export, `handleAction` with the `HandlesSaleStatusActions` trait it alone uses, resend ticket and resend feedback), `SaleImportController` (the import page, its save, `customFieldIndicesFor`), `TicketScanController` (scan, scanned, `scannerEvent`), `TicketHolderController` (My tickets, the ticket page, QR, status, both wallet passes, the order page) and `TicketPassController` (book, cancel booking, resend link, `passBookingStatusMessage`). Not P10's three: its PassController mixed the door scanner and the holder's pages with the pass bookings, and the import page and the door are pages of their own, as S2.1 split by page. No helper has callers in two of them, so no new trait. All 40 methods and the constant are in exactly one new file, byte for byte with their docblocks (checked by script); TicketController.php is deleted; routes/web.php changed only the class in 35 action arrays (29 methods) and the imports; the route surface is the same in all four permutations, `full` changes only those 29 actions and `order` only them and closure lines (+5, the imports). HTML snapshots identical, with 13 ticket pages added for the run. Nets first: the six routes no test requested (S0.6: feedback now and cancel, resend ticket and feedback, the QR image, the pass link) are each requested once (`TicketUnrequestedRoutesCharacterizationTest`); 8 plants, 7 caught, the eighth (qrCode's own nosniff header) invisible under SecurityHeaders, which sets it on every response. Six size-baseline keys moved. Comments naming TicketController renamed in app, tests, docs and five Blade comments in four non-marketing views; left as written: history ("moved out of TicketController"), a migration, the promo film's script, the `//` comments inside event/tickets' inline script (R1), and the thirteen comments in marketing views, because editing them re-dates 112 pages in `config/sitemap_lastmod.php` (the pricing-nudge partial alone is on about sixty). Found, not fixed: feedback now and cancel lazy load `Event::creatorRole` once per sale that reaches the end-time check (QueryGuard fails it with two such sales; the test keeps to one). |
| S2.8 | done | main | (this commit); nets ac287fd79 | 2026-11-29 | The controller-split recipe, by what the routes are for: `EventImportController` (the import hub, the AI import page, parse and `parseLink`, import, Done and Undo with `importedEvents`, the agenda scan: `parseEventParts`, `scanAgenda`, `saveEventParts`), `EventSubmissionController` (what a visitor sends a schedule: the submit and import request pages, the Google button, `guestParse`, `guestImport` and `guestImportWithAccount`, the booking request page and its post, `checkEmail`, `createAndLoginUser`, `guestUploadImage`, `clearPendingRequest`, `countGuestSubmit`, `REQUEST_NOTICE_MINUTES` and `tellOwnersOfPendingRequest`, `attachGuestFlyerImage`), `EventFanContentController` (submit, approve and reject a video, a comment and a photo, `clearVideos`, `downloadPhotos`, `photoGallery`, `fanContentAuthRedirect`, `guestSubmitterAttributes`) and `EventPollController` (create, edit, delete, close and reopen, vote, suggest, approve and reject a choice, `pollParticipationRefusal`). `EventController` keeps the event itself: create, edit, save, clone, delete, cancel, restore, publish, accept and decline, curate, the iCal file, the image upload and delete, the AI flyer and details. `deleteEventRecord()`, which `delete()` and `importUndo()` both call, went to the trait `Traits\DeletesEventRecords` (never duplicated); every other helper went with its only callers. The constructor's `EventRepo` injection is replicated in the two controllers that read `$this->eventRepo` (import, guest import); the class traits followed their methods (`ValidatesCouponDiscount` to import and submission, `RendersGuestNotFound` to fan content). All 51 members are in exactly one file, byte for byte with their docblocks (checked by script); routes/web.php changed only the class in 58 action arrays (39 methods) and the imports; the route surface is the same in all four permutations, `full` changes only those 39 actions and `order` only them and closure lines (+4, the imports). HTML snapshots identical, with 14 pages added for the run (the import hub and AI page, the agenda scan, the booking request, the submit and import request pages, the photo gallery, and the event page and its edit form with a poll, photos, comments and a video). EventController 5,688 to 2,402 lines. Nets first: the 19 routes no test requested (CI's route records) are each requested (`EventPollRoutesCharacterizationTest`, `EventFanContentRoutesCharacterizationTest`, `EventUnrequestedRoutesCharacterizationTest`); 15 plants in polls, moderation and the AI endpoints all caught; 3 plants in the trait's helper, 2 missed (whose name the audit row carries, whether it is written) and now held by `EventDeleteRecordCharacterizationTest`. Four size-baseline keys moved. Comments naming moved methods renamed in app, tests, docs, CLAUDE.md and four non-marketing views (CLAUDE.md's `EventController::createAccountWithCode()`, stale since that method went to `GuestAccountService::createWithCode()`, corrected too); left as written: `EventRepo` (lane 2's) and `RoleController` (two comments on `clearVideos`), a migration, history ("were EventController's"), and the comments in marketing views (re-dating pages in `config/sitemap_lastmod.php`), above all `marketing/ai.blade.php`, which PRINTS `EventController::parseEventParts` on `/features/ai` (R1). |
| S4 events (a) | done | main | (this commit); nets 67f960b06 | 2026-11-29 | Stage 4's first event Action, `App\Actions\Events\DeleteEvent` (with `DeleteEventInput`, `DeleteEventOutcome` and `DeleteEventRefused`, the 6.2 input convention), called by the three doors that delete an event: `EventController::delete()`, `EventImportController::importUndo()` and `ApiEventController::destroy()`. Each door keeps its authorisation and its words and codes exactly (the form's flashes and redirects, the API's JSON strings, its 422 and its pretty-printed success); the Action holds the rules they each repeated, in the order they ran: a booking is not deleted, an event with sales is refused, a feed's item is dismissed, then `EventLifecycleService::delete()`. The doors did not apply them alike, so the input carries the difference as three flags each door sets, and nothing was unified: a booking is cancelled by the form and the API and refused (kept) by the import undo; the cancel's audit row is written before the cancel by the form and after it by the API; a feed's item is dismissed by the form and the API and left by the undo (reported to the owner as decisions). `Traits\DeletesEventRecords` is gone (nothing else used it). Nets first: `EventDeleteDoorsCharacterizationTest` pins each door rule by rule (the audit order with a cancel made to throw); 15 plants across the doors, 13 caught at once and the other two (the form's sales refusal, the undo's booking rule shadowed by the booking's own sale) caught after two more cases. `tests/Feature/Actions/DeleteEventTest` tests the Action directly, the refusal inside `assertQueriesDoNotGrow()`. |
| S2.4(a) | done | main | (this commit); nets e492a4115 | 2026-11-29 | Fourteen loaders of `RoleController::viewAdmin()` became private methods right after it, in the order they ran, each block byte for byte (its leading comment included; a block that was a branch of the tab chain loses that branch's four spaces and nothing else): `loadTeamMembers`, `loadAudience`, `loadOpenTransfer`, `loadRequests`, `loadVendorMapWaiting`, `loadCalendarTab` (schedule and availability), `loadFollowersTab`, `loadSeatingPlans`, `loadCuratorNotices`, `loadFederationPrompts`, `loadFeeds`, `loadImportOptions`, `loadPromotersTab`, `loadParticipantsTab`. Each returns every name it sets that is read after it, `compact()` included, as a keyed array taken back by keyed destructuring, so the view data is built as before; `$followerSortBy` is still set only on the Followers tab, which the `isset()` after the chain reads. What stays in viewAdmin(): the membership and plan checks, the defaults, the tab redirects, the templates and appointments branches (one line each), the sort hand-off, the viewer gate in the same place, and the view. viewAdmin() 451 to 154 lines (the `compact()` is 44 of them). Proven by `~/.claude/plans/refactor/check_s24a.py`, which puts every loader back where its call stands and gets the old file byte for byte; HTML snapshots identical (flat, hosted, and the new `admin` run of 86 pages). Nets first, on their own commit: the `admin` snapshot run (every tab given something to show) and `ScheduleAdminTabsCharacterizationTest` (6); 99 planted breaks, 95 caught, 4 that no page can show, explained in the nets commit. Found and pinned, not fixed (R4): the Team tab's sort only orders a tie, because `Role::members()` orders by name first. |
| S2.7(a) | done | main | (this commit); nets 48bad8d58 | 2026-11-29 | Twenty-one sections of `EventRepo::saveEvent()` became private methods right after it, in the order they ran, each block byte for byte (its leading comment included): `resolveVenue` (returns `$venue`), `resolveMembers` (returns `[$roles, $roleIds, $reusedMemberIds]`), `applyOrderCustomFields`, `applyCustomFieldValues` (returns the keep-the-other-schedule's-answers flag), `coerceBooleanFlags`, `guardSeatingPlan`, `scrubTicketExtras`, `applyVisibility`, `anchorStartsAt`, `applySlug`, `applyRecurrence` (its `request()` tokens kept, L1), `applyFanSettings`, `applySponsors`, `syncSchedules` (returns `$roles`, which the invitations read), `saveFlyerImage`, `inviteUnclaimedSchedules`, `syncTickets`, `syncAddons`, `syncPromoCodes`, `syncParts`, `afterSave`. Each call passes what the section read from before it (`blockvars.py`); none returns or throws early. Left in `saveEvent()` on purpose: the prelude (ticket visibility, presets, the pass check, the creation cap), the `venue_id` lookup, the guest stand-in, the claim flags, the new-event block, `fill()`, the translation edits, the preset link (it sets `$presetToConfirm` in one branch only, read after the ticket sections), the answers' owner, the default category, the snapshot before `save()` (five values, and its comments are the spec), `save()` itself, the seat-map rekey and the usage count, and the preset confirmation. saveEvent() 2,149 to 293 lines; `resolveVenue` (174), `syncSchedules` (266) and `syncTickets` (340) are listed in the size baseline with that reason. Proven by putting every body back at its call: the file is then byte-identical to the one before. Nets first: 268 planted breaks, 118 caught by the existing tests; ten new `EventSave*CharacterizationTest` classes catch 146 more, including the hosted claim invitations and the synthesized-Request half of L1; the 4 left are explained in the nets commit (a second copy in `Role`'s saving hook twice, a value only a refused write would use, `fill()` writing the same value as the Pro gate). Pinned as it behaves (R4): a participant named in `members[]` with neither `members_submitted` nor a tick is taken off; no door sends that. |
| S4 ticketing (a) | done | main | (this commit); nets fc7217951 | 2026-11-29 | The web checkout becomes a door around a rule class and an Action, the first built to 6.2's input convention. `Services\Ticketing\Checkout\LegGate::check()` holds the pre-transaction leg checks, each as it was (visibility, a cart's per-attendee leg, selling at all, the per-row plan gate, the donation, the cart's one-payment rule as codes, the sort by event id) and returns the legs or a `CheckOutRefused`; the door runs it before a stub account is opened, because visibility depends on who asks. `Actions\Ticketing\CheckOut::handle(CheckOutInput)` takes the payment-link seating refusal, the one transaction (gift card, stock, sale, price, seats, order id, opt-in), the audit row, the sale.created webhooks and the free settlement, and returns a `CheckOutOutcome` or a `CheckOutRefused` (a code; a BusinessException from inside the transaction rides as RULE with its message, until a second door words those, S2.10). `CheckOutInput` is built only by `TicketCheckoutRequest::toInput()`, after the stub account, which is why a sale beside a new account still takes the cookie's attribution. `TicketCheckoutRequest::legs()` replaces `ResolveLegs::resolveCheckoutLegs()`; `OpenLegSale`'s identity and seat claim are the Action's private steps and its stock check is `LegStock` unchanged; `PriceLeg` and `AudienceOptIn` take values; ResolveLegs and OpenLegSale are deleted. The door keeps the honeypot, the cart flash, the stub account, the funnel count, the installment plan and the gateway handoff, and words every refusal in `refused()`. checkout() 351 to 136 lines, its size entry gone. Not byte for byte, and three things now happen at another moment, none of them visible: the funnel count after the webhooks rather than before; the promoter link and the marketing consent read before the transaction rather than in it; and the seat-hold token asked for (`tokenFor()`, which gives a visitor without one a fresh token) whenever a leg is seated, so a visitor with no token who is refused before the seat claim now leaves with one. Proof: the route surface unchanged in all four permutations; HTML snapshots identical with five ticket pages added for the run; 108 test files by path. Nets first, on their own commit: `CheckoutDoorCharacterizationTest` (19) and `RsvpDoorCharacterizationTest` (11), a cart-plan test in `PriceSaleLegCharacterizationTest`; 134 plants in checkout(), rsvp() and the pipeline, 125 caught, the nine left explained in the door test's docblock. |
| S2.4(b) | done | main | (this commit); nets e492a4115 | 2026-11-29 | Thirteen of S2.4(a)'s loaders moved verbatim to page view-models in `App\View\ScheduleAdmin` (A6), each `final` with one `load()` whose body is the loader's byte for byte, called as `(new X)->load(...)` with the same arguments and taken back by the same keyed destructuring: `TeamTab`, `AudienceSummary` (the strip's counts and the Followers tab's defaults), `TransferPanel`, `RequestsTab`, `VendorMapCount`, `CalendarTab` (Schedule and Availability), `FollowersTab`, `SeatingTab`, `FederationPrompts`, `FeedsTab`, `ImportOffer`, `PromotersTab`, `ParticipantsTab`. Six still read `request()`, `session()`, `auth()` or `is_demo_mode()` themselves, said in each docblock; passing them in is the Stage 4 pass (A1). `loadCuratorNotices` stays in the controller: it calls `venueDuplicateGroups()` and `offTimezoneEvents()`, which the curator's merge and timezone pages call too, and the Appointments branch still calls `appointmentsTabData()`; both move with those helpers. The viewer gate is `App\Services\Schedules\ScheduleAdminTabs::mayOpen()` (its comment with it), asked from the same line: `! (A || B)` for `! A && ! B`, `isEditor()` still asked only for a tab outside the three. viewAdmin() 154 to 146 lines, off the size baseline; RoleController 9,636 lines. Proven by `~/.claude/plans/refactor/check_s24b.py`, which rebuilds the S2.4(a) file from the classes and gets it back byte for byte but for the `use` lines; HTML snapshots identical (flat, hosted, admin). CLAUDE.md's team bullet and `AppointmentHostService` name `mayOpen()`. |
| S4 ticketing (b) | done | main | (this commit); nets fc7217951 | 2026-11-29 | The RSVP, CheckOut's sibling on the same pieces. `Actions\Ticketing\Rsvp::handle(RsvpInput)` holds the transaction (the event row locked, the sale's date, the house, a second registration, a party with one address twice, the rows, the opt-in, the RSVP count), then the audit row, the day's count, the sale.created and sale.paid webhooks and the confirmation mail, and returns the sale or a `CheckOutRefused`. `RsvpInput` is built in one place at the door, `TicketCheckoutController::rsvpInput()`, after the stub account (rsvp() validates inline, before its honeypot is passed, and a FormRequest would validate first, so it has none). The attribution and the event's own answers were written twice, once per door, and are `Services\Ticketing\SaleIdentity::attribute()` and `answers()` for both Actions now. The door keeps the honeypot, validation, Turnstile, the event's visibility, a closed registration, the stub account and the funnel count, which now comes after the mail rather than before the analytics count. rsvp() 293 to 122 lines, its size entry gone. Proof as (a). |
| S4 events (b) | done | main | (this commit); nets 22662df21 | 2026-11-29 | S2.8's tail: `App\Actions\Events\SubmitBookingRequest` (with `SubmitBookingRequestInput` and `SubmitBookingRequestOutcome`), the second half of `EventSubmissionController::bookingRequest()` from the sign-in on, moved as it was: the venue the request names, the start in the schedule's zone, the event built by hand, its count toward the daily cap, its place on the schedule and the venue, the owners told, the default curators. Its only edits are the input read where the request was (`$request->venue_name` to `$input->venueName` and the like; `filled()` becomes "the door passed it"), one comment's "further up" to "at the door", and the notice call. The door keeps the honeypot, the schedule's gates and its daily cap, the validation by the schedule's own form, the account and the sign-in, the session, the funnel counter and the JSON answer, word for word. `tellOwnersOfPendingRequest()` and `REQUEST_NOTICE_MINUTES`, which all three request forms call, moved verbatim to `App\Services\Events\PendingRequestNotice::tell()`. bookingRequest() 340 to 214 lines; `handle()` is 161 and listed in the size baseline with that reason. Nets first: 33 plants, 20 caught by the 22 files that post a booking request; `BookingRequestSubmitCharacterizationTest` catches 11 of the other 13, and the two left are explained in its docblock (a venue schedule that is not its own venue changes nothing; Role's saving hook lowercases a country again). `tests/Feature/Actions/SubmitBookingRequestTest` tests the Action directly, filing inside `assertQueriesDoNotGrow()`. Not a use case the API shares yet: the API has no request door. |
| S2.4 follow-up | done | main | (this commit) | 2026-11-29 | `CodeSizeBudgetTest` measures `app/View` too (the page view-models; nothing there is over 150, the longest `AppGuestLayout::__construct` at 125), and CLAUDE.md and A9 say so. The admin tab strip asks the rule the page refuses by: `$isEditorHere` is gone, each tab asks `ScheduleAdminTabs::opener()`, which asks `isEditor()` once a page and never for a tab a viewer opens (`mayOpen()` is that closure called once). HTML snapshots identical, flat, hosted and admin. Plants: a tab asked under another tab's name (a viewer was shown Team, 10 admin pages differ); the once-a-page memo removed (`ScheduleAdminTabsCharacterizationTest` and QueryGuard fail). The seating tab's comment no longer says a viewer can open it. |
| S3.1(a) | done | main | (this commit); nets 2a6783992 | 2026-11-29 | EventRepo's guest reads moved verbatim to two query classes (A6). `App\Queries\Events\UpcomingEvents`: `UPCOMING_SERIES_LIMIT`, `leadOf`, `leadRowsOf`, `occurrenceAfterToday`, `upcomingForGuest`, `UPCOMING_CACHE_SECONDS`, `upcomingSeriesDates`, `nextOccurrenceOrNull`, one contiguous block with its docblocks. `App\Queries\Events\GuestEventLookup`: `getUtcDateRange`, `findEventForBothRoles`, `findEventBySlug`, `findEventBySubdomain` and `getEvent`. Instance methods, so no `$this->` changed; the only new lines are the two class headers and their imports. Query classes rather than `Services\Events` because they only read, and A6 names that home. EventRepo keeps a one-line delegate for each of `getEvent()` and `upcomingForGuest()` for RoleController (another lane's file tonight); every other caller switched in this commit: GraphicController, NewsletterService, VenueMap, EventFanContentController, `role/show-guest` (`leadRowsOf()`) and six tests. `app/Queries` joined the size budget's directories, and `getEvent`'s key (154) moved with it. EventRepo 3,888 to 3,344 lines. Proven: each moved block appears once in the new files and nowhere in EventRepo (by script); PHPStan clean; route surface unchanged; HTML snapshots identical; the 249 test files that read guest pages, newsletters, graphics and the calendar green. Nets first: 61 planted breaks, 27 caught by existing tests, 27 by two new classes (`GuestUpcomingCharacterizationTest`, `GuestEventLookupCharacterizationTest`); the 7 left are explained in the nets commit, among them the found dead code: the three "UTC day" second tries in `getEvent()` can never run. Comments naming `EventRepo::getEvent()` / `upcomingForGuest()` inside RoleController and EventController stay until those files move (they still resolve, through the delegates). |
| S4 ticketing (c) | done | main | (this commit); nets b35430421 | 2026-11-29 | The Sales tab's loaders become page view-models in `App\View\Sales` (A6: reads), as S2.4(b) did for the schedule admin tabs: `SalesQuery::build()` (was `salesQuery()`, which the export calls too), `GiftCardsTab`, `SubscriptionsTab`, `InstallmentsTab` and `FeedbackTab::load()`, and `SalesTable::load()`, the listing lines at the top of `sales()` (with `SALES_PER_PAGE`). Each `final` with one public method, its body the loader's line for line (checked by script) but for what the door now passes in: the signed-in user in all six, and the filter, past-events switch and sort for `SalesTable`, the sort for `FeedbackTab`; both still check the sort against their own lists. The paginators read the page and the query string from the request themselves, as Laravel's do. `SaleAdminController` 1,324 to 788 lines; the feedback loader's size entry moved to `FeedbackTab::load` (199). Proof: snapshots of every Sales sub-tab with data (17 pages: the list, page 2, past events, three searches, three sorts and a bogus one, two ajax lists, the ajax feedback tab and four of its sorts) and three CSV exports byte for byte, by an uncommitted harness; the HTML snapshot set; route surface unchanged. Nets first: `SalesTabsCharacterizationTest`; 33 plants, 32 caught, the search's lower-casing invisible (MySQL's LIKE ignores case). |
| A6 pending requests | done | main | (this commit); nets 1123b7cb8 | 2026-11-29 | The request waiting on a schedule (`event_role.is_accepted IS NULL`) is one query class, `App\Queries\Events\PendingRequests`: `events($role)` (the events with a request waiting on that schedule) and `rows()` (the waiting `event_role` rows, the caller saying whose). Read by the Requests tab (`RequestsTab`), the dashboard count (`PendingActions`), the request mail's count and its unannounced rows (`RequestNotifier`) and Accept all (`EventController::acceptAll()`). Only what the four have in common moved; each caller keeps what differs. The differences, left as they are for the owner: two read events (`whereHas` on the pivot) and two read the pivot rows straight, which is the same rows because event_role cascades and is unique on (role_id, event_id); the tab orders newest first and eager loads roles, sales, appointment type and creator, Accept all only the creator, the mail none; the dashboard counts across all the user's schedules and the mail's unannounced rows add `request_notified_at IS NULL`; none of the four leaves out a draft, cancelled or past event (the tab's booking badge drops cancelled bookings, Accept all skips past appointments, the mail lists no appointment bookings but counts them). Textual unifications, same rows: the tab's and Accept all's unqualified `role_id`/`is_accepted` are now qualified `event_role.` (only event_role has those columns in that subquery), the tab loses a redundant `where(function)` wrapper, and the two pivot readers put `is_accepted IS NULL` before their schedule clause. Nets first: 14 planted breaks, 4 caught by existing tests, 8 by `PendingRequestsCharacterizationTest`, 2 explained in the nets commit (the dashboard's distinct and its schedule filter cannot be told apart from outside). HTML snapshots identical; QueryGuard and PageQueryScalingTest green. |
| S4 ticketing (d) | done | main | (this commit); nets b35430421 | 2026-11-29 | The refusals thrown inside the checkout and RSVP transactions become `CheckOutRefused` codes, the preparation for the API door (S2.10). Each throw site (`SaleDate`, `LegStock`, `PriceLeg`, the seat claim in `CheckOut`, the house and the duplicate checks in `Rsvp`) throws `CheckOutRefusal::because(code, params)`, a BusinessException carrying the value so the transaction still rolls back; both Actions catch it and return the value. Ten new codes (invalid date, pass mixed with tickets, ticket not found, over the per-order limit with its max, gift card invalid, a guest address twice, a guest list that does not fit, seats no longer held, RSVP full, already registered); stock shortfalls reuse TICKETS_NOT_AVAILABLE and the donation floor DONATION_OUT_OF_RANGE with its min, max and currency. The web door's `refused()` words each exactly as the throw did (same message key and parameters, same flash and redirect); every code has its line there, checked by script. RULE is left for a BusinessException from outside the ticketing code: the seat services' own (an orphaned seat), which the seat picker shows too. Nets first: 21 plants on the throws' words, 20 caught; the house limit beside pass bookings needs reserved pass seats. |
| S4 events (c) | done | main | (this commit); nets 4824ab5c8, 3f2b8f720 | 2026-11-29 | `App\Actions\Events\SubmitEventRequest` (with `SubmitEventRequestInput`, `SubmitEventRequestOutcome` and `SubmitEventRequestRefused::SCHEDULE_LIMIT` / `SAVE_FAILED`), the web door only: what `EventSubmissionController::guestImport()` and `guestImportWithAccount()` did after the sign-in, moved as it was. Where the schedule does not require an account, the save on the schedule itself, the flyer, its default curators, the status read from its own row and the owners' notice; where it does, the submitter's schedule (picked, reused or made in the curator's timezone, refused at fifty on hosted), the follow, the acceptance rule, the venue's language, the curator's custom field answers, the save, the flyer, the curator's pivot and sub-schedule, the posting schedule's curators and the notice. Its only edits: the page's own values (the schedule picked, its name, the sub-schedule, the flyer) read from the input, the two JSON refusals returned as codes the door words exactly as before, and `attachGuestFlyerImage()` taking the file name. The event's own fields travel as the Request `saveEvent()` fills from (T3, documented on the input: the one exception to 6.2 until S2.7's SaveEvent input). The door keeps the honeypot, the gates, the validation (custom fields and the required sub-schedule included), the cap, the demo refusal, the account and the sign-in (GuestAccountService: two-factor, a waiting account, a blocked one), the session, the funnel counter and the answers; `PendingRequestNotice` still runs before `countGuestSubmit`. One order moved and nothing can see it: on the no-account path the pending-request session keys are forgotten after the owners' notice is queued instead of just before (the notice runs after the response and reads no session). The controller's unused `EventRepo` injection is gone. guestImport() 171 to 160 lines, guestImportWithAccount() 191 to 90 (its baseline entry dropped). Nets first: 40 plants across both paths, the account made here and the two-factor, waiting-account and blocked checks; 20 caught by the 27 files that post to these pages, `EventRequestSubmitCharacterizationTest` catches 19 of the other 20 (the last explained in it); 10 plants in the new code, 9 caught and the tenth (the signed-in person dropped from the no-account path's input) caught by one more case first (3f2b8f720). `tests/Feature/Actions/SubmitEventRequestTest` tests both paths directly, filing inside `assertQueriesDoNotGrow()`. |
| S4 ticketing (e) | done | main | (this commit) | 2026-11-29 | `CheckOutRefused` and `CheckOutRefusal` move from `App\Actions\Ticketing` to `App\Services\Ticketing` (A1: dependencies point down). `LegGate`, `LegStock`, `PriceLeg` and `SaleDate` throw or return them, and a service must not reach up into the Actions. They sit in `Services\Ticketing`, not `Checkout\`, because the RSVP and `SaleDate` use them as well as the checkout. `CheckOutInput` and `CheckOutOutcome` stay beside the Action, whose own input and result they are. Only `namespace` and `use` lines change; route surface and ticket-page HTML snapshots identical. A grep finds nothing else under `app/Services` (or `app/Models`, `app/Utils`, `app/Queries`, `app/View`) importing from `app/Actions`; two comments name `Actions\Accounts\RegisterUser`. |
| S2.3(b) helpers | done | main | (this commit); nets 3c7a79174 | 2026-11-29 | The ten helpers `RoleController::update()` calls besides its sections, verbatim to two static services in `App\Services\Schedules` (a group of rules, not an Action, as in S1.2), so the Action of the next step can call them and `store()` still does: `ScheduleCalendarSync` (`googleDirectionFor`, `savePublishOnArrival`, `handleSyncAndCalendarChanges`, `handleMicrosoftSyncAndCalendarChanges`, and `calculateExpiresIn`, private, which only they use) and `ScheduleFormFields` (`applyListWording`, `applyImportFormFields`, `applyBookingFormConfig`, `sanitizeLinksJson`, `saveEventSources`). Bodies byte for byte (`~/.claude/plans/refactor/check_s23b_helpers.py`); the only edits are the signatures (`public static`, the `Request` type dropped from `$request`, which the Action will pass a form), `$this->calculateExpiresIn(` to `self::`, and `googleDirectionFor()`'s docblock, which had been left above `savePublishOnArrival()`'s own, going with its method. Two still ask `auth()` (the Google webhook's token, the sources' audit rows), said in each class docblock. Nets first, on their own commit: `RoleUpdateDoorCharacterizationTest` (24); 103 plants (83 in update()'s body, 20 in these helpers), 27 missed by the 65 schedule-save files and all caught now. Found and pinned, not fixed (R4): a Google direction change deletes the webhook but keeps its id (the columns are not fillable); on hosted the member's own number is verified only by the save after the one that typed it in. References renamed in `Role`, `CuratorSourceService`, `BookingFormSettingsTest`, the door test, a Blade comment in `role/edit` and `docs/FEATURES.md`; left as written: `EventRepo` (another lane's) and the `//` comment in `calendar-publish-script`, which reaches the browser (R1). |
| S2.3(b) door | done | main | (this commit); nets 3c7a79174 | 2026-11-29 | `RoleController::update()` is a door: it authorises, finds the schedule, asks `ScheduleSaveGuard::apply()` (in the same place, before anything else), builds the input with `RoleUpdateRequest::toInput()` and calls `App\Actions\Schedules\UpdateSchedule::handle()`; then it flashes what the save asked for and answers. The rest of update() is handle(), and the nine sections of S2.3(a) are its private methods, verbatim but for the edits `~/.claude/plans/refactor/move_s23b_action.py` names (35 lines, each listed by `check_s23b_action.py`): the five refusals return an `UpdateScheduleRefused` (errors, withInput) and the picture refusal one with `afterSave` (the settings are saved by then; `saveUploadedImages()` returns its errors instead of a redirect); the redirect is not built (`$with[...]` and an `UpdateScheduleOutcome` naming the one flash that answers the save); `session()->flash()` in a step becomes a notice the door flashes in the same order; `$request->user()` is `$input->user`. `UpdateScheduleInput` (6.2) carries the schedule, the member, whether they own it, and the post as a `ScheduleForm`: its fields and files, read with the request's own semantics (`InteractsWithData`, the trait Laravel's Request uses; `ScheduleFormTest` holds every reader to the request's answer for the same post), so absent is still absent; the explicit fields, markers as `null` or a value, come section by section. `SERVER_OWNED_FIELDS` moved with its docblock to `ScheduleSaveGuard` (store() and the Action read it there), `Aurora::saveFromRequest()` takes the form too. handle() is 582 lines and listed (moved, not new); `applyCustomFields` moved its key. The Action still asks `auth()` and `is_demo_mode()` itself (moved verbatim, said in its docblock). Nothing changes for the API, which still has its own update (S2.10). |
| S2.4 Stage 4 | done | main | (this commit) | 2026-11-29 | The schedule admin page's view-models no longer read the request, the session, the signed-in member or the demo flag themselves (A1): `viewAdmin()`, the door, reads each value with the same accessor and default the view-model used (`$request->get('sort_by', '')`, `$request->input('page', 1)`, `$request->boolean('hidden')`, `session('import_undone')`, `is_demo_mode()`, `auth()->user()`) and passes it in. Seven classes changed (`TeamTab`, `TransferPanel`, `CalendarTab`, `FollowersTab`, `FederationPrompts`, `ImportOffer`, `ParticipantsTab`); `CalendarTab` takes the member and `?graphic` instead of the Request. What is still asked lazily stays lazy: `isEditor()` is asked inside `ImportOffer` only where the offer could be made, so no tab asks it more. `FollowersTab`'s paginators still read their pages and query string from the request, as Laravel's paginator does, said in its docblock. Proof: HTML snapshots identical before and after (flat, hosted, and the admin run's 86 pages), against a worktree at the commit before. |
| S2.3(b) typed 1 | done | main | (this commit); nets 4c5c1bae9 | 2026-11-30 | The settings kept beside the schedule become fields of `UpdateScheduleInput`, built in `RoleUpdateRequest::toInput()` with exactly the read the Action made (after the guard): `auroraSubmitted`, `showNextEvent`, `ticketRemindersEnabled`, `ticketRemindersShown`, `ticketReminderHours`, `customDomainMainAddress`, `pageMode`, `listImageSize`, `showVenuesMap`, `venuesMapOpen`; a switch is `?bool`, null when not on the form. 12 plants on the new reads: 8 caught, 3 caught after the nets commit, 1 the same rule written twice (`ticketRemindersShown !== null &&` before `$on === ticketRemindersShown`, which a null never equals). |
| S2.3(b) typed 2 | done | main | (this commit); nets 4c5c1bae9 | 2026-11-30 | The lists a save changes only when its form showed them become input fields: custom fields, custom labels, event categories, pre-approved schedules, import addresses and cities, default curators, the glossary and the rows it showed, ticket presets and the rows and default they showed, the team switch, sub-schedules. Typed `?array` (null = not drawn, `[]` = emptied) where the save already took an array (a cast or an is_array check: custom fields, categories, glossary, presets); where it did not, the marker and the posted value stay two fields (`customLabelsSubmitted` and `customLabels`, and so on), so a malformed post is read as before. The four sections that took the form now take the input. 22 plants: 19 caught, 3 caught after the nets commit (the categories marker, the pre-approved list, the import cities). |
| S2.3(b) typed 3 | done | main | (this commit); nets 90fd37987 | 2026-11-30 | The calendar blocks' fields become input fields: Google's marker, direction, calendar, publish switch and the calendar it was drawn for; Outlook's marker, direction, calendar, Teams switch and publish switch; CalDAV's direction (with whether it was posted, since an absent one falls back to the stored), marker and publish switch. A calendar is null when the select was empty, never a choice. 16 plants: 6 caught at once, 7 after the nets commit, 3 that cannot differ: a blank calendar select reaches the request as null (TrimStrings and ConvertEmptyStringsToNull), so `filled()` and `!== null` agree for both providers; and an absent CalDAV direction falls back to the stored one, which compared with itself never starts reading, as null does not. |
| S2.3(b) typed 4 | done | main | (this commit); nets 9958fc605 | 2026-11-30 | The fields the save writes by hand become input fields: the second-language toggle, the three link lists (posted or not, and their JSON), the logo wall's order, the address (`new_subdomain`), the custom background (the select, whether it or its first colour was posted, the two colours), the mail settings (as a list for the moved-server check, and to store), the shared notification address and its toggles by type, the member's own notification toggles by key, the gallery (posted or not, its JSON, the drafts' token, the photos the page knew of). The toggles are maps of only what the form posted, in the order the save wrote them. 17 plants: 14 caught, 3 after the nets commit. What is left on `ScheduleForm`: the fields `fill()` takes, the files, and what Aurora, the three `ScheduleFormFields` helpers and the picture and sponsor steps read. |
| S2.3(b) member | done | main | (this commit); nets 91e4ff91f | 2026-11-30 | `UpdateSchedule` no longer asks `auth()` or `is_demo_mode()`: the member is `$input->user` (what `RoleUpdateRequest::toInput()` hands it from `$this->user()`, the user `auth()` returns) and the demo flag is `$input->demoMode`, computed there. In `handle()` the 15 calls read `$input`; the four in the sections read `$this->input`, which `handle()` sets first. 6 plants: 3 caught, 3 more after the nets commit (a member's own notifications on their own row, the demo account and the sponsors, the category audit's member). The two services the save calls (`ScheduleCalendarSync`, `ScheduleFormFields`) still ask `auth()` themselves, as their docblocks say. |
| S2.3(b) guard | done | main | (this commit); nets b27d2fe3b | 2026-11-30 | `ScheduleSaveGuard::apply()` works on the save's input, not the request: `RoleUpdateRequest::toInput()` builds the `ScheduleForm` from the post, runs the guard over it (`ScheduleForm::merge()`, `Request::merge()`'s semantics; the demo flag passed in), and reads every typed field from what it left, which is what the Action already saw. The door no longer calls it. Two things the request route never did are kept as they were, each pinned by the nets commit: the four `files->remove()` calls are gone without a replacement, because validation had already cached the files (`convertedFiles`) and the demo account's uploads, and a sponsor logo without Pro, have always been stored (a finding for the owner); and a refused save still flashes the post as sent, since `withInput()` reads the app's own request, which the guard never reached. 5 plants, 5 caught. |
| S2.3(b) step 1 | done | main | (this commit); nets 2ad987f9b | 2026-11-30 | The first section of `UpdateSchedule::handle()` that becomes a step: `Actions\Schedules\UpdateSchedule\SaveGuestPageSettings` (Aurora, the next event, ticket reminders, a direct custom domain's main address, the page style, the venue map's switches and its head start), moved verbatim save one comment that now sits above the dispatch it describes, and given to the Action by its constructor. It answers whether the venue map was on before the save, which the notice beside it still decides in `handle()`. 14 plants: 12 caught, 2 more after the nets commit. `handle()` 582 to 499 lines (budget lowered). |
| S2.3(b) step 2 | done | main | (this commit); nets 6c7fff452 | 2026-11-30 | Two more sections of `handle()` become steps, the tables saved right after the schedule: `SaveGlossary` (answers false when the glossary could not be saved, and `handle()` adds the generic error as the catch used to) and `SaveTicketPresets` (the owner test reads `$input->isOwner`). Both moved verbatim otherwise. 13 plants: 9 caught, 3 more after the nets commit; the fourth (the team switch is set only when the schedule then has presets) cannot differ from the door, because the request's after() check refuses the switch with no rows posted and every posted row is stored. `handle()` 499 to 461 lines (budget lowered). |
| S2.3(b) calendar value | done | main | (this commit); nets 659b8097e | 2026-11-30 | What a schedule save does to its calendar syncs is read once, before `fill()`, into `Actions\Schedules\UpdateSchedule\CalendarChanges`: for Google and Outlook whether the owner's controls were on the form, the stored and new direction and calendar and the owner's pivot row; the calendar field a save is refused on; and which calendar the Schedule tab is told now reads in. `handle()` reads `$calendar->...` in the writes after `fill()`, which stay where they were. `readingStarted` is worked out only when nothing is refused, as it was asked only after the refusals. 15 plants: 10 caught, 3 more after the nets commit; two cannot differ: CalDAV's owner test (`ScheduleSaveGuard` puts the stored CalDAV direction back for anyone else, so it never starts reading) and `readingStarted` after a refusal (a refused save never reads it). `handle()` 461 to 415 lines (budget lowered). |
| S2.3(b) notifications | done | main | (this commit); nets 06ff18732 | 2026-11-30 | The notification settings become `Actions\Schedules\UpdateSchedule\SaveNotificationSettings`, a step in three parts called at the three places the save has always done them: `fillSharedAddress()` before the schedule's own save (answers whether the address changed), `confirmSharedAddress()` right after it (what the confirmation answered, flashed at the end as before) and `saveMembersOwn()` on the member's team row. Moved verbatim. 12 plants: 9 caught, 3 more after the nets commit. `handle()` 415 to 385 lines (budget lowered). |
| S2.3(b) custom fields | done | main | (this commit); nets b113df7b5 | 2026-11-30 | `applyCustomFields()` and `applyCustomLabels()` become the steps `SaveCustomFields` and `SaveCustomLabels`, moved verbatim save that the fields step returns its notices (the translation warning) and `handle()` appends them where the call was. Its size budget moves with it and is raised by those 4 lines, with the reason on its line. 10 plants: 5 caught, 3 more after the nets commit; two cannot differ: the labels' Pro gate (`ScheduleSaveGuard` puts the stored labels back for a schedule without Pro) and the labels' kept translation (the branch can never run: it reads the labels after `fill()`, which is the finding the nets commit pins for the owner). |
| S4 events (d) | done | main | c05d5eff7, 702e88865, (this commit) | 2026-11-30 | The owner's decision on the three delete doors (2026-11-30), as three intended changes of behaviour with their pinned tests flipped in the same commit, each flag of `DeleteEventInput` going with its rule: (a) undoing an import cancels a booking through its sale, as the form and the API do (still counted kept); (b) a booking's EVENT_CANCEL audit row is written once the cancel has gone through, on every door, as the API did (the form wrote it first, so a failed cancel left a row); (c) undoing an import dismisses the feed's item, as the other two do. The API keeps its strings and codes. `DeleteEventInput` is now the event and the actor. |
| S2.7(b)1 | done | main | (this commit); nets 48bad8d58 (S2.7(a)'s, the same code) | 2026-11-30 | The event save is an Action: `EventRepo::saveEvent()`'s body and the 36 members only it uses (the 21 section methods, the preset, pass and claim helpers, the participant reuse and keep-apart pair, the curator-source helpers, `uniqueSlugFor`, `slugPatternFieldsChanged` and the two constants) moved verbatim to `App\Actions\Events\SaveEvent`, with `handle(SaveEventInput $input)`. `SaveEventInput` (readonly) carries the ten parameters, the request among them, until each section becomes a typed part (the approved proposal, `~/.claude/plans/refactor/proposals/save_event_input.md`). The body reads the input into its old parameter names in one statement (+3 lines), so the 2,800 moved lines are otherwise byte for byte; the only other edits are five call sites into what stays in EventRepo (`resolveDefaultCategoryId`, `detectMaterialChanges`, `makeVenue`, `storeFlyer`, `announceSave`, all used by other callers too). `EventRepo::saveEvent()` is the delegate every door still calls: one Action per repository, so what a save reports persists between calls as it did, and `lastNotifiedCount`, `lastNotifiedInterestCount`, `aiImageRejected` and `memberKeyMap()` are copied back after each call (in a `finally`, as the originals were left on a throw). The two constants stay on EventRepo as aliases. EventRepo 3,344 to 498 lines. Proven: every original line is in the new files verbatim except the five call sites (by script); PHPStan clean; the 171 files that save an event, the characterization folder and the standard four green. References renamed outside RoleController (two comments there, lane 5's file) and a `//` comment inside `event/edit`'s script (it reaches the browser). |
| S3.1 fixes | done | main | 2cb08855f, (this commit) | 2026-11-30 | The two findings S3.1(a)'s nets pinned in `App\Queries\Events`, fixed on the owner's decision (2026-11-30). (1) `GuestEventLookup::getEvent()`'s three "UTC day" second tries removed: both readings came from one Y-m-d string, so the guard was always false; shown dead first by making each throw, with the 112 guest-page test files (1,804 tests) green and every HTML snapshot byte-identical; getEvent() 154 to 139 lines, its baseline entry dropped. (2) `UpcomingEvents::leadOf()` leads with the soonest by absolute start: it stopped at the first row not begun, and rows are in order of each event's own local date and time, so on a page listing two time zones a later row that started sooner never led. The pinned test flipped in that commit (Tokyo leads, the cards follow soonest first), with one more case (an event already on leads only when nothing else is to come). The committed snapshot set is identical before and after (one time zone throughout); with a Tokyo show added to the curator for the run, the one page that changed is `guest-curator`, whose two lead cards swapped. |
| S2.3(b) categories | done | main | (this commit); nets 6d8748af6 | 2026-11-30 | `normaliseEventCategories()` and `recordEventCategoryChanges()` become the steps `NormaliseEventCategories` and `RecordEventCategoryChanges`, moved verbatim save that each returns its notices for `handle()` to append, and the second takes the input for the member its audit names (`$this->input` before). 12 plants: 9 caught, 1 more after the nets commit; two cannot differ today: the rename notice ('N events updated') is flashed under `message` and the success toast overwrites it on every save, a bug the owner has approved fixing in the next commit. |
| S2.7(b)2 | done | main | (this commit); nets 48bad8d58 (its venue ones: EventSaveVenue*, AiImportVenueClaimTest) | 2026-11-30 | The venue is the first step of the event save: `App\Actions\Events\Save\ResolveVenue` holds the lookup of the picked venue (`picked()`), the section that finds, makes or edits the venue (`handle()`) and `claimVenueOwnership()`, which only it calls. It reads `Save\VenueChoice`, the venue part of the input: the 15 venue keys, each answered as the request answered it (the request's own magic read, `has()`, `filled()`, `boolean()`), taken from the request by `VenueChoice::fromRequest()` unless a door hands one over (`SaveEventInput::$venue`, null until the form door builds it). So the moved code changes in one token per read (`$request->` to `$choice->`, `$request->user()` to `$claimant`), and the claim checkbox is read off the part too. ResolveVenue reaches `makeVenue()` through EventRepo, as SaveEvent does. The size key moved (`ResolveVenue::handle`, 174). |
| S2.7(b)3 | done | main | (this commit); nets 48bad8d58 (its participant ones: EventSaveMembers*, EventSaveParticipants*, ParticipantDuplicatesTest) | 2026-11-30 | The performers are the second step of the event save: `App\Actions\Events\Save\ResolveParticipants::handle()` (what `resolveMembers()` was), with the reuse lookup `existingParticipantNamed()`, `keepApart()` and the two pieces of state they keep (`$keptApartIds`, `$memberKeyMap`; `SaveEvent::memberKeyMap()` asks the step). It reads `Save\ParticipantsChoice` (members, role_type, country_code, language_code, each the request's own magic read, `fromRequest()` unless a door hands one over as `SaveEventInput::$participants`), so the moved code changes in one token per read. The schedules section still reads `members` off the request until it is a step itself. |
| S2.10 sales | done | main | 1bc810361; nets 76b7755cc | 2026-11-30 | `ApiSaleController::store()` sells through `Actions\Ticketing\CheckOut`, as the owner decided (S2.10). The door keeps its validation and every check before the order, each in its own words, and adds `promo_code`, `gift_card_code` and `donation_amount` (the donation asked of `LegGate::donation()`, lifted out of `LegGate::check()` unchanged); `checkOutInput()` builds one leg and the input with three new values: `origin` ('api'), `bestAvailableSeats` (the seats are `assignBestAvailableForSale()`'s, the web still claims the buyer's held ones) and `recordOnly` (no payment link, the sale says unpaid from the start, and a sale with nothing to pay is marked paid inside the order and counted as a sale and a promo sale of nothing, with no settlement, mail or conversion, then sale.paid, which is what the API did). `refused()` words each code in English with the API's status; `LegStock`'s shortfalls carry the row and the count left (`ticket`, `addon`, `remaining`), which the web's words do not use, so the three in-order refusals keep their exact text. store() 337 to 203 lines. What changes for an API client: a promo code, a gift card and a donation are applied (they were ignored); a quantity over a ticket type's maximum per order is a 422 ("Quantity exceeds the maximum per order. Maximum: N"), and so is a pass beside other tickets ("A pass cannot be combined with other tickets in one sale"), a gift card that cannot be used and a donation the event does not take or outside its limits, all sold before; a pass's stock is counted from the pass pool, and a pass is outside the combined pool, as on the web; the sale gets the checkout's audit row (`sale.checkout`). Unchanged: every answer of `ApiSaleStoreErrorsCharacterizationTest`, the sale's columns, lines, stock, seats, status, analytics, webhooks and JSON in `ApiSaleStoreRowsCharacterizationTest`. Found, not fixed (R4): the web checkout's sale.created payload reports `status: null`, because the sale in hand never set the column the database defaults. Proof: 25 test files by path, the docs page and the in-app API page updated with the three fields. |
| S2.9 finding: feedback lazy load | fixed | main | 7170ce640 | 2026-11-30 | The lazy load S2.9 pinned (`SaleAdminController::sendFeedbackNow()` and `cancelFeedback()` load each event's `creatorRole` on its own, once per pending sale that reaches the end-time check) is fixed by eager-loading `event.creatorRole` in both queries. `TicketUnrequestedRoutesCharacterizationTest`'s two feedback cases, which kept to one sale past the check so QueryGuard would not fail, now run two ended sales and one not yet ended: both fail on QueryGuard without the eager load and pass with it. |
| Dusk flakes | done | main | b42e2bbec | 2026-11-30 | The flaky browser cases of 2026-11-29 (`SeatingTest`'s designer, picker, sold-seat press and holds, `CartTest`'s typed buyer, `ImageTest`'s Remove) were one failure, real WebDriver input that never reached the page, while script() and Vue kept working (a typed name still "Untitled plan" beside "Saved", seats clicked and none selected, the cart's trail showing focus with no keystroke). `DuskTestCase` starts Chrome with the switches Puppeteer and Playwright use for the input they deliver (`--allow-pre-commit-input`, PaintHolding off, the backgrounding and occlusion switches, `--disable-dev-shm-usage`), and a failure writes `<test>-input.json` (`userActivation.hasBeenActive`, visibility, focus, first paint) beside its console log. The fixed pauses that raced the next step became waits for the step's own answer: a seat press waits for the seat's `aria-pressed`, the designer for its name box to hold the name before Save, the sold-seat press for the section it selected. Proof: locally 20 of 20 for `CartTest`'s case and for `ImageTest`, and 20 runs of the whole of `SeatingTest` with no browser failure (one of the 20 failed in its first case's setup on `Unknown database 'eventschedule_test_dusk'`, the Dusk schema dropped under it on the shared machine); on CI every Dusk shard of the seven main runs from b42e2bbec to 1bc810361 passed on its first attempt. |
| S2.10 finding: sale.created status | fixed | main | (this commit) | 2026-11-30 | The web checkout's sale.created webhook reported `status: null`, found and pinned in S2.10. The sale in hand never set the column, which the database defaults to unpaid, and the webhook reports the sale in hand; the documented sale object is always one of its statuses. `CheckOut` now says unpaid outright for every sale it opens, as it already did for the API's. Nothing read the null: every other status read in the checkout, the gateways and the installments loads the sale afresh, and the attendee rows already took `status ?? 'unpaid'`. `CheckoutDoorCharacterizationTest` now holds that a priced order is announced unpaid. |
| S2.7(b)4 | done | main | (this commit); nets 48bad8d58 (its ticket ones: EventSaveTickets*, EventSaveTicketRows*, EventSaveQuestions*, TicketPreset*, Seating*) | 2026-11-30 | The Tickets tab's three lists are one collaborator of the event save, `App\Actions\Events\Save\SyncTicketSetup`: `handle()` runs `syncTickets()`, `syncAddons()` and `syncPromoCodes()` in the order SaveEvent ran them, each moved with its body intact but for `$request` read as `$setup`. It reads `Save\TicketSetup` (tickets, addons, addon_image_data, promo_codes as the request's `input()` answered them, default included), taken from the request where the trio ran, after the preset and the panel scrub have done their work on it, unless a door hands one over (`SaveEventInput::$tickets`). The preset confirmation stays in SaveEvent, after the trio. Size key moved (`SyncTicketSetup::syncTickets`, 340). |
| S2.7(b)5 | done | main | (this commit); nets 48bad8d58 (its schedules ones: EventSaveCurators*, EventSaveParticipants*, EventSaveListing*, CuratorSourcesTest, TeamEventVisibilityDataTest) | 2026-11-30 | The schedules an event is on are a step of the event save, `App\Actions\Events\Save\SyncListings`: `handle()` (what `syncSchedules()` was) with `restoreAutoSourcedPivots()`, `groupBelongsToRole()` and `syncCuratorSources()`, which only it calls. It reads `Save\ListingChoice` (curators, curator_groups, curators_submitted, members, members_submitted, venue_submitted, acceptance_kept_for, current_role_group_id; each answered as the request answered it: the magic read with `__isset` for `??`, `input()` with its default, `has()`, `boolean()`), taken from the request unless a door hands one over (`SaveEventInput::$listing`). The moved code changes in one token per read. Size key moved (`SyncListings::handle`, 266). |
| S2.7(b) decision 3 | done | main | (this commit) | 2026-11-30 | The owner's decision on the SaveEvent input proposal, as an intended change of behaviour: naming a performer in members[] keeps it on the event. `SyncListings` used to exempt a posted performer from "Also list on" only when the participants section was marked submitted, so a save that named one with neither `members_submitted` nor a tick took it off. No door sent that shape (the form always marks, the API ticks what it carries over), so only a bare internal call changes. The pinned test in `EventSaveParticipantsCharacterizationTest` is flipped in this commit (`..._named_in_members_stays_without_the_marker_or_a_tick`). The venue keeps its rule (exempt only with `venue_submitted`). |
| S2.7(b) decision 2 | done | main | (this commit) | 2026-11-30 | The owner's decision on the SaveEvent input proposal, as an intended change of behaviour (landmine L1, now resolved): a save reads its recurrence from the request it was handed. The section is a step, `App\Actions\Events\Save\ApplyRecurrence`, on a `Save\RecurrenceChoice` part (schedule_type, frequency, interval, the seven weekday boxes, the end and the added and skipped dates, each the handed request's magic read, `input()` or `has()`), so `request()->schedule_type` and `request()->has('days_of_week_N')` are gone. Over HTTP nothing changes (the two were one request); for the callers that build their own request, which all send a one-time event, the recurrence they send is now the one saved. The two pinned tests of `EventSaveSynthesizedRequestCharacterizationTest` are flipped in this commit. Plan Section 4 L1 says so. |
| Fix: Google webhook | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. The `google_webhook_*` columns are not fillable, and all five places that made, replaced or deleted a Google push channel wrote them with `update()`, which dropped them: a new channel was never recorded (so `GoogleCalendarWebhookController`, which finds the schedule by that id, matched no schedule and the next save made another channel) and a deleted one stayed named. `ScheduleCalendarSync` (twice), `GoogleCalendarController::updateRoleSyncDirection()` (twice) and `google:refresh-webhooks` write them with `writeOperationalColumns()`. Outlook and CalDAV already write their state through `forceFill()`, `writeOperationalColumns()` or the query builder. The pinned door test is turned to the fixed behaviour; `GoogleWebhookColumnsTest` holds the other writers. |
| Fix: demo pictures | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. The demo account's profile image, header and background are no longer stored: `ScheduleSaveGuard` takes them off the save's input with `ScheduleForm::removeFile()`. Its old `$request->files->remove()` never took effect (validation had already read the files through `allFiles()`), and it named the header and background by keys the form does not post (`header_image`, not `header_image_url`). Sponsor logos were never stored for the demo account or for a schedule without Pro: the sponsor step asks both itself, so the S2.3(b) guard row above was wrong to say so. The two pinned tests (the door's and `RoleUpdateFieldGroupsCharacterizationTest`'s) are turned to the fixed behaviour. |
| S2.7(b) decision 1 | done | main | (this commit) | 2026-11-30 | The owner's decision on the SaveEvent input proposal, as an intended change of behaviour: a ticket type, add-on or agenda part a save is sent with its id keeps every field the row did not send. `App\Actions\Events\Save\StoredRows` holds the stored-row shapes (moved from `CarryOver::ticketRow/addonRow/partRow`, which delegate to it until S2.10 deletes them) and `layOver()`, which `SyncTicketSetup` and the parts section run over the sent rows (one query per list, only when a row has an id; a row with no id or another event's id is left as sent). Before, only the API had this, at its own door. The form posts every field of every row, so nothing it does changes, except that a ticket turned from a pass into an ordinary ticket keeps its stored late-cancel policy instead of 'forfeit' (inert on a non-pass). New: `EventSaveRowsKeepWhatTheyDoNotSendTest` (four of its five fail with the merge planted out). |
| S2.7(b) form door | done | main | (this commit); nets a2134884a | 2026-11-30 | The event form saves through the Action: `EventController::store()` and `update()` take `SaveEvent` by method injection and hand it `EventCreateRequest::toInput($role)` / `EventUpdateRequest::toInput($role, $event)` (the request whole, following new schedules, the schedule's capture zone, as before). `SaveEvent::handle()` returns `SaveEventOutcome` (the event, the notified counts, the refused AI flyer, the posted performer key map), which the door reads where it read EventRepo's state; `linkParticipantBookings()` is handed the key map. `EventRepo::saveEvent()` stays the delegate for every other door and returns the outcome's event. Every outcome read was planted out at both doors and caught. |
| Fix: Team tab sort | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. `TeamTab::load()` replaces `Role::members()`'s own order by name with the asked-for sort (`reorder()`), so Name descending and Email reorder the list; with no sort, or one it does not offer, the list stays in name order. The pinned test in `ScheduleAdminTabsCharacterizationTest` is turned to the fixed behaviour and fails on the code before. |
| S2.7(b) importer doors | done | main | 9b068cf2f, 114728663, (this commit); nets c3bf964f6 | 2026-11-30 | The AI import (`EventImportController::import()`), the Eventbrite import and `FeedEventWriter::create()` hand `SaveEvent` a `SaveEventInput` with the arguments they gave `EventRepo::saveEvent()`, and read the outcome's event. Every argument a test can see was planted out and caught (Eventbrite had no test reaching its save before `EventbriteImportSaveTest`). Still on the delegate: `WhatsAppWebhookController` (its save sits behind a live model parse no test can reach), `ImportCuratorEvents` (no test runs it), `SubmitEventRequest` (its test mocks `EventRepo::saveEvent()` to throw, and `SaveEvent` is final), and the API (S2.10). |
| Fix: category rename message | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. A save whose category rename moved events ends on one message that says both facts, `updated_schedule_with_renamed_events` ("Successfully updated schedule. Applied rename to :count existing events."), new in every language, each made from that language's own two sibling strings (pt-PT inherits pt). Until now the rename notice was flashed as a `message` and the success message replaced it on every save. `RecordEventCategoryChanges` answers the count, and gives the notice (kept for the endings that say something else) and the success message; `handle()`'s budget rises by the one line that keeps the count, with the reason on its line. The pinned test in `RoleUpdateSectionsCharacterizationTest` is turned to the fixed behaviour, and the door test that fails on the code before is added. |
| Newsletters (a) | done | main | (this commit); nets 063d17545 | 2026-11-30 | The controller-split recipe on both newsletter doors, by surface. The schedule owner's: `NewsletterController` keeps the list, the builder (create, store, edit, update, delete, clone, the two previews, the event picker, image upload) and stats; `NewsletterSendController` (send, schedule, cancel, test send, the audience line, asking for mail to be let through), `NewsletterAbTestController` (create and send an A/B test), `NewsletterSegmentController` (segments, their members, the import) and `NewsletterTemplateController` (templates and save as template). The platform admin's the same way: `AdminNewsletterController` (list, builder, stats), `AdminNewsletterSendController`, `AdminNewsletterSegmentController` (with the user search) and `AdminNewsletterTemplateController`. Helpers several controllers read went to two traits, never duplicated: `Traits\ScopesNewsletterToSchedule` (authorizeAccess, getRoles, getRole, roleIdParam) and `Traits\ChecksNewsletterSends` (the mail pause, verification, imported addresses, scheduleTimezone, repeatTooBig, the pending A/B variant); scheduleTimezone stays callable as `NewsletterController::scheduleTimezone()`, which the builder view and the admin door use. All 81 members are in exactly one file, byte for byte with their docblocks (checked by script); the two "Newsletter Templates" section comments went with nothing, their section now a controller. `AdminNewsletterController` was not pint-clean before and is left unpinted so its moved blocks stay byte for byte. routes/web.php changed only the class in 47 action arrays and the imports. Nets first: the 35 newsletter routes no test requested (CI's records) are each requested (`AdminNewsletterRoutesCharacterizationTest`, `NewsletterOwnerRoutesCharacterizationTest`, which also pin where the doors differ until the owner decides); 30 plants in both doors and the rules they lean on (NewsletterTheme, the listed events, AudienceMailGuard's pause and review hold, the optional-mail default), 29 caught, the 30th held by `NewsletterService::send()`'s own copy. HTML snapshots of both doors' list, builder, stats, segments, segment edit, templates, template edit, import and audience pages added for the run, identical. The `sendAbTest` size key moved. |
| S2.10 events | done | main | (this commit); nets 4a5115801 | 2026-11-30 | `ApiEventController::store()` and `update()` save through `SaveEvent` with a `SaveEventInput`, and `CarryOver` is deleted. What an update did not send it names in `SaveEventInput::$keep` (the lists it left out, `promo_codes`, `listing`, and `venue` / `members` when it named none), and the save's first step, `App\Actions\Events\Save\KeepUnsent`, lays in what is stored for each, before anything reads the request: the stored rows (`StoredRows`, with a promo row shape added), a sent row laid over its stored row (so the pass check sees the merged row, as it did), and `keepAttachments()` verbatim. The door keeps what is the door's: decoding row ids and refusing one that is not this event's, the per-date pass refusal (reading the rows as the save will), the recurrence and include/exclude-date put-back, the pass-covered-events put-back, `ExternalIds`. Every API response, string and status is unchanged (the Api* suites unchanged and green); no approved decision changes an API answer, because the API already had decision 1 and sends `schedule_type` or has it put back. Each keep was planted out and caught. Left: `acceptance_kept_for` is still the request key the accept loop reads (the proposal's structural accept loop is not built), and the recurrence put-back stays at the door. |
| Fix: hosted phone | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. On hosted, a schedule given the saving member's own verified number is verified by that same save. `Role`'s updating hook unverifies a changed number on hosted, and it cleared the mark the schedule form had just set, so only the next save kept it; the hook now leaves a number this same save verified. Any other changed number is unverified as before. The pinned door test is turned to the fixed behaviour, with a change to another number added, and fails on the code before. |
| Newsletters (b) | done | main | (this commit) | 2026-11-30 | The first three newsletter Actions both doors share, in `App\Actions\Newsletters` with the 6.2 input convention: `CloneNewsletter` (input `authorUserId`: null keeps the original author, as the owner's door does; the admin's passes the person cloning), `CancelNewsletterSchedule` (input `clearRepeat`: the owner's door clears a repeat with forceFill, the admin's writes status and time only; refused `NewsletterRefused::NOT_SCHEDULED`, outcome `wasRepeating`) and `SaveNewsletterAsTemplate` (the schedule or null). Each door keeps its lookup, its words and its redirect, and each difference is an input a door sets, so an owner decision is a one-line change at a door. `tests/Feature/Actions/NewsletterActionsTest` tests each switch directly, copying inside `assertQueriesDoNotGrow()`. Seven plants in the Actions and doors, six caught; the seventh (the admin's door passing `clearRepeat: true`) changes nothing, because a platform newsletter can never be given a repeat. |
| S2.3(b) sub-schedules | done | main | (this commit) | 2026-11-30 | `syncGroups()` becomes the step `SaveSubSchedules`, moved verbatim (no notices, nothing read from the Action). 5 plants (the call, the delete and its marker, the update of a kept sub-schedule, the slug cleaning): 5 caught, so no nets commit. `handle()` is 386 lines as before (the call replaces the call). |
| Newsletters (c) | done | main | (this commit) | 2026-11-30 | `App\Actions\Newsletters\SaveNewsletter`, the builder's save for both doors, new or existing (store() and update() on `NewsletterController` and `AdminNewsletterController`). Its input carries the validated, sanitized fields and the two places the doors differ: `listsEvents` (a schedule's newsletter keeps the event ids its event blocks pick, which the send reads) and `resetsApprovalOnChange` (an operator's approval holds only while subject, preview text, blocks and segments are what was approved). The doors keep their lookup, their refusals before validation (already sent; in review on a schedule's), the validation, `parseBlocks()` (the admin's lets an offer block through) and their answers; the owner's repeat-too-big line after the save stays at its door. The same rows are written with the same queries as before. `NewsletterActionsTest` holds both switches directly. Six plants in the Action and the owner door, all caught. |
| S2.7(b) last doors | done | main | 24b5afbf7, eed0f9824, (this commit); nets 090c43f08 | 2026-11-30 | The three event-save doors left on `EventRepo::saveEvent()` call `SaveEvent`: WhatsApp, `app:import-curator-events` and `SubmitEventRequest`. Nets first: no test reached the first two (`WhatsAppWebhookGateTest` now drives a parsed message with `GeminiUtils::fakeResponses()`; `ImportCuratorEventsTest` drives the command over faked pages), and the submit test's database failure is raised through the model instead of a mock of `EventRepo::saveEvent()`. Each follow argument was planted and caught. No caller of the delegate is left in `app/`. Found, not changed: WhatsApp posts `category_id = ''` when the model gives none, and its hand-built request skips the empty-string middleware, so that save fails (SQL 1366). |
| S2.3(b) custom domain | done | main | (this commit); nets 69002ba5d | 2026-11-30 | `provisionCustomDomain()` becomes the step `ProvisionCustomDomain`, moved verbatim. 7 plants: 2 caught, 5 more after the nets commit (a new direct domain replaces the old in one write, a failed one is retried, a refused one and one whose provisioning throws are marked failed); `CustomDomainProvisioningTest` holds the service itself and joins the proof. |
| Newsletters (d) | done | main | (this commit) | 2026-11-30 | `App\Actions\Newsletters\SendNewsletter`, `ScheduleNewsletter` and `TestSendNewsletter`, Send now, Schedule and Send a test for both doors (`NewsletterSendController`, `AdminNewsletterSendController`). The checks before a send are `App\Services\NewsletterSendGates`, asked in the order a door names: `SCHEDULE_ORDER` (the owner's Schedule: mail pause, imported addresses, verification, then status, A/B variant, plan limit), `SEND_ORDER` (the owner's Send now: status first) and `PLATFORM_ORDER` (status alone), so the owner's answer to question 2 is one constant at a door. The other differences are inputs: `offersRepeat` (the platform's Schedule reads and writes no repeat), `asksAudienceGates`, `toSchedule`, `rateKey` and `findsNewsletterFirst` on the test send (the owner's door looks the newsletter up after its gates, address and rate limit, the platform's first, so a wrong address answers a gate there and 404 here). Refusals are `NewsletterRefused` codes worded by `Traits\WordsNewsletterRefusals`; the doors keep their wording of the service's answers to a send. `ScheduleNewsletter` validates at the point the doors did. `repeatTooBig()` on the audience page delegates to `NewsletterSendGates::repeatOverLimit()`. One `NewsletterService` serves the gates and the send, so the recipients are resolved once, as before. 27 plants; 19 caught by the existing nets, the 8 misses (plan limit in both orders and its figures, Send now's own verification and the test send's, both backstopped by the service's own gate with the same words; the repeat of an A/B test; the validation; the admin's rate key per admin) are now held by `NewsletterActionsTest` and the admin characterization, all caught. |
| S2.7(b) input | done | main | (this commit); nets 35236db23 | 2026-11-30 | `SaveEventInput` carries no Request (A3): `fields` is `App\Actions\Events\Save\EventFields`, what the door sent (body, query string, uploads, the address's parameters) taken from its request as it hands the save over, answering every question the save asks the way the Request did (InteractsWithData, the trait the Request uses, plus input(), all(), file(), hasFile() and the magic read with the route fallback) and taking the changes the save makes before it reads (merge() into the input source, and one removal per bag the code removed from: body, query, JSON, files, each with the Request's own reach, a GET's body and a converted upload untouched); `actor` is who saves, the request's user as the door had it, where the save read `$request->user()` seven times. Each door builds it with `SaveEventInput::fromRequest()` (the form's `toInput()`, the importers, the API, the feed, the console import, the delegate); `SubmitEventRequestInput::$eventFields` is an EventFields too, and the submitter is the actor (its Request exception is closed). The moved code changes in one token per read (`$request` to `$fields`, `$request->user()` to `$actor`, the four removals), checked by script against the original; the parts' `fromRequest()` are `fromFields()`; `EventTranslationEdits::apply()` takes the fields. The event form reads "Save these tickets as a preset" from the fields after the save, as it read it from the request the save had changed (nets: EventSaveLeavesTheDoorCharacterizationTest; planted, caught). New: `EventFieldsTest` asks a Request and an EventFields the same questions of four door shapes, before and after the save's changes (nine plants in EventFields, all caught). Over HTTP the global `request()` is no longer changed by the save; nothing inside the save reads one of the changed keys from it. |
| S2.3(b) pictures | done | main | (this commit); nets 5b4337464 | 2026-11-30 | `saveUploadedImages()` and `applyAiImages()` become the steps `SaveUploadedImages` (answers the errors that refuse the save, or null) and `ApplyAiImages` (answers whether a chosen picture was refused), moved verbatim. 11 plants: 10 caught, 1 more after the nets commit (a background picture is stored only for a picture background). |
| S2.3(b) sponsors | done | main | (this commit); nets 2554788b6 | 2026-11-30 | `saveSponsors()` becomes the step `SaveSponsors`, taking the input it reads demo mode from, moved verbatim otherwise; with it the Action no longer keeps the input as a property, and every section `handle()` called is a step of its own (13 classes under `Actions\Schedules\UpdateSchedule`, given by the constructor). 5 plants: 4 caught, 1 more after the nets commit (a schedule without Pro cannot change its sponsors). `handle()` is 385 lines; what is left in it is inline code no method held (the calendar writes after `fill()`, the fill itself, the links, the logo wall, the rename, the import lists, the approved and default curators, the phone, the mail settings), and those are the next steps. |
| S2.10 schedules | done | main | (this commit); nets 1274b560e | 2026-11-30 | Approved by the owner (2026-11-30). `ApiScheduleController::update()` is a door around `UpdateSchedule`: its own builder (`scheduleInput()`) gives the save a form holding only the twelve fields the API accepts, as sent, with every typed field at its default (not sent: no rename, no list, no switch), runs `ScheduleSaveGuard` over it, and takes the user from the request; the save audits itself; a refusal would answer 422 in the API's own shape. Answers that change: only the guard's, and of the guard's rules only demo mode touches the twelve fields: the demo account's timezone and language are held, as on the form (the net is turned to it). The plan rules and the owner rules hold fields the API does not accept. Every other net answers as before (404s, 403s, 422s, the fields written and ignored, the response, the audit). Changed in the save itself, invisible on the web: no address is no rename (`newSubdomain` null; the form always sends one, and the guard puts the stored one back in demo mode), and a save that posts no notification toggles no longer rewrites the member's team row. Beside the answers, an API save now runs what the form's save runs on a no-op form: a venue map whose first pass is not done gets its head start from the queue. 6 plants: 5 caught; the 422 answer cannot be reached (nothing the API sends makes the save refuse). |
| Newsletters (e) | done | main | (this commit) | 2026-11-30 | The newsletter pages' reads are view-models in `App\View\Newsletters`, the shape of `App\View\ScheduleAdmin`: `BuilderPage` (new and open, both doors), `StatsPage`, `SegmentEditPage`, with `SegmentChoices` (the segments with their counts) and `SendingProgress` (also the list's). Each door keeps its lookup and passes the address's values in (template_id, sort_by, sort_dir); paginators read the request as `FollowersTab`'s do. Proof: 209 HTML snapshot pages (30 newsletter pages of both doors, sorted, unsorted and from a template) byte-identical but for the four builder pages whose fresh block UUIDs are masked; route surface unchanged; PHPStan clean. Of 21 plants in the reads only 2 reached a test, so `NewsletterPagesCharacterizationTest` (what each page is given, both doors) was written and passes on the code before the move as well as after; all 21 caught. |
| S2.7(b) kept, not named | done | main | (this commit); nets 30956baeb | 2026-11-30 | The proposal's structural accept loop (section 2, approved 2026-11-30): the schedules the API's keeps carry rather than name are handed to the accept loop by `Save\KeepUnsent` itself (`apply()` returns them, `SaveEvent` passes them to `SyncListings::handle()`), and the `acceptance_kept_for` key is gone from the fields and from `ListingChoice`. Every API answer is unchanged (the keeps hand over the same ids they wrote). The one change, intended: a door that posted `acceptance_kept_for` itself used to leave the schedules it named unanswered; nothing it sends can do that now. The pinned test in `EventSaveListingCharacterizationTest` is flipped in this commit. CLAUDE.md's API bullet says so. Left (not built, see lane 2b's report): the API's recurrence put-back stays at the door, because the door's own per-date pass refusal and its days-of-week conversion read the put-back before the save. |
| S2.3(b) calendar writes | done | main | (this commit) | 2026-11-30 | The calendar writes after `fill()` become the step `SaveCalendarSync` (the owner's chosen calendars on their team row, the three publish switches, the Google webhook and the Outlook subscription), reading the `CalendarChanges` read before `fill()`; moved verbatim save the owner test read from the input. 9 plants, 9 caught. `handle()` 385 to 334 lines (budget lowered). |
| S2.3(b) fill | done | main | (this commit) | 2026-11-30 | The fill becomes the step `FillSchedule`: the schedule filled from the form less the columns only the server writes and its type, the list wording, the calendar directions held to what the owner's controls allowed (from `CalendarChanges`), and the second-language switch with its fallback. Moved verbatim save that the form is read from the input. 7 plants, 7 caught. `handle()` is 311 lines (budget lowered). |
| S2.3(b) links | done | main | (this commit) | 2026-11-30 | The video, social and payment links become the step `SaveLinks`, moved verbatim; each list is written only when the form sent it. Plants with the steps after it. `handle()` is 303 lines (budget lowered). |
| S2.3(b) logo wall | done | main | (this commit) | 2026-11-30 | The logo wall's order becomes the step `SaveLogoWallOrder`, moved verbatim: written only when the owner dragged, kept to the schedules the wall shows. Plants with the steps after it. `handle()` is 293 lines (budget lowered). |
| S2.3(b) rename | done | main | (this commit) | 2026-11-30 | The rename becomes the step `RenameSchedule`, moved verbatim save that it answers the refusal (a taken address) instead of building it, and `handle()` refuses with it; the stored address is still read at the same point, for the custom domain's cache after the save. Plants with the steps after it. `handle()` is 277 lines (budget lowered). |
| Newsletters (f) | done | main | (this commit and the two before it) | 2026-11-30 | The owner's decisions on the lane 4 map's five door differences, one commit each with its pinned test flipped: (1) a clone is by whoever clones it on both doors, so the send's mail pause and verification read the cloner (`CloneNewsletterInput`'s author is no longer optional); (2) the owner's Schedule asks in `SEND_ORDER`, status first, and `SCHEDULE_ORDER` is gone; (3) a pasted manual segment links each address to its account, by the one rule a single add and an import now share (`NewsletterSegmentUser::accountIdsByEmail()`: the lowercased address, no account or follower made). (4) the offer block stays the platform's and (5) Pro on image upload stays the owner's door: no change, both already pinned (`NewsletterOwnerRoutesCharacterizationTest`). |
| S2.3(b) custom background | done | main | (this commit) | 2026-11-30 | The custom background's two colours become the step `ApplyCustomBackground`, moved verbatim. Plants with the steps after it. `handle()` is 273 lines (budget lowered). |
| S2.3(b) import lists | done | main | (this commit) | 2026-11-30 | The import lists become the step `SaveImportLists`, moved verbatim save that it answers the refusal (an address that is not safe to fetch) and `handle()` refuses with it. Plants with the steps after it. `handle()` is 262 lines (budget lowered). |
| S2.3(b) curators | done | main | (this commit) | 2026-11-30 | Who may list the schedule without asking and the curators its new events go to by default become the step `SaveCuratorChoices`, moved verbatim, given the curators stored before `fill()`. Plants with the steps after it. `handle()` is 225 lines (budget lowered). |
| S2.3(b) phone | done | main | (this commit) | 2026-11-30 | The phone verification becomes the step `VerifyPhone`, moved verbatim (selfhost takes a new number as verified; hosted, the member's own verified number). Plants with the steps after it. `handle()` is 218 lines (budget lowered). |
| S2.3(b) mail settings | done | main | (this commit) | 2026-11-30 | The schedule's own mail server becomes the step `SaveMailSettings`, moved verbatim and given the settings read before the refusal that guards them. Plants with the steps after it. `handle()` is 197 lines (budget lowered). |
| S3.1(b) helpers | done | main | (this commit); nets 30956baeb | 2026-11-30 | EventRepo's helpers moved verbatim to classes of their own in `App\Services\Events` (A5, A6): `DefaultCategory::idFor()` (was `resolveDefaultCategoryId()`: the event save, the AI import, the three calendar syncs), `ClonePayload::of()` (was `buildClonePayload()`: Duplicate and the templates), `EventAnnouncer::announceSave()` (the save and the feeds), `NewVenue::make()` (was `makeVenue()`: the save's venue step and the feeds' venue lookup) and `EventFlyer::store()` / `remove()` (the flyer helpers: the save, the API, the feeds); `detectMaterialChanges()` and `normalizeUrl()` joined `EventChangeNotifier`, which acts on what they find. Callers take the instance ones by constructor injection (`SaveEvent`, `ResolveVenue`, `FeedEventWriter`, `FeedVenueResolver`, `ApiEventController`, which no longer holds EventRepo). Proven: every moved block is in its new home exactly once and gone from EventRepo, with only the signature renames and `deleteFlyerFile()` to `deleteFile()` (by script); the 41 plants of the nets commit (all caught there) and a sample rerun against the new homes; PHPStan clean; 316 test files green. EventRepo keeps the save delegate, `getEvent()`, `upcomingForGuest()` and the two constant aliases until the last step. |
| S2.3(b) renamed domain | done | main | (this commit) | 2026-11-30 | Forgetting a custom domain's cached row after a rename becomes the step `ForgetRenamedDomain`, moved verbatim. Plants with the steps after it. `handle()` is 188 lines (budget lowered). |
| S2.3(b) gallery | done | main | (this commit) | 2026-11-30 | The schedule's gallery becomes the step `SaveGallery`, moved verbatim; it answers what `GalleryUtils::sync()` answered, for the panel and the error the page is told. Plants with the steps after it. `handle()` is 184 lines (budget lowered). |
| S2.3(b) handle() is the list | done | main | (this commit) | 2026-11-30 | What the page the save lands on is told and the flash it ends on become `LandingNotices` (the gallery's panel, built before the guest page settings as before, because they can move the address it links to; the notices after them; the ending), moved verbatim. `handle()` now reads as the list of its steps: what is read before anything is written and the two refusals, then each step by name, the save, the steps after it, the outcome. It is 137 lines and leaves `tests/size-baseline.php`. Two unused locals go (`$oldCustomDomain`, `$isOwner`), and `ScheduleFormShellTest`'s pin on `#page-tab-gallery` names the new file. 24 plants on the inline steps of the commits before this one and this one, on this tip: 24 caught. |
| S3.1(c) EventRepo goes | done | main | 032400c92 (the tests), (this commit) | 2026-11-30 | `app/Repos` is gone (A6, T6). Before it, every test that saved through `EventRepo::saveEvent()` was rewritten by script to `SaveEvent` with `SaveEventInput::fromRequest()` (52 calls in 41 files, the three that read a save's report off the repository read the outcome). Here: `RoleController` takes `GuestEventLookup` and `UpcomingEvents` by constructor injection and calls them where `viewGuest()` called the two delegates (the coordinator's leave for that file: the import, the property, the constructor and the five call lines); `EventController`, `GoogleCalendarService`, `CalDAVService` and `MicrosoftCalendarService` drop the EventRepo they were injected and never used; the two constant aliases' readers name `SaveEvent`; `CodeSizeBudgetTest` no longer lists `app/Repos`. References follow (R7): CLAUDE.md's bullets name `SaveEvent` (and `SaveEventOutcome::$memberKeyMap`), the comments in `app/`, `tests/`, `docs/` and the event views' Blade and `@php` comments; history ("from EventRepo") stays. Left as they are: comments in `RoleController` (lane 5's file), `//` comments inside the event form's script (they reach the browser, R1), and comments in eleven marketing views (an edit there moves each page's sitemap `<lastmod>`). Proven: PHPStan clean, the route cache builds, HTML snapshots byte-identical, the 316 test files green. |
| Fix: WhatsApp category | done | main | (this commit) | 2026-11-30 | The finding pinned in "S2.7(b) last doors", fixed on the owner's word (2026-11-30: "fix bugs found along the way, but double-check that each is a real bug first"). Proven first: a WhatsApp message the model files under no category, driven through the real webhook (signed, through the route's middleware), was answered "Could not create event", and the log said `1366 Incorrect integer value: '' for column 'category_id'`: `buildSaveRequest()` set `category_id = ''` and its hand-built request never passes `ConvertEmptyStringsToNull`. Now null, so the save files it under the schedule's default category or none. New: `WhatsAppWebhookGateTest::test_a_parsed_message_with_no_category_is_saved_without_one` (failed before the one-line fix, passes after). |
| Fix: custom label translations | done | main | (this commit) | 2026-11-30 | Approved by the owner (2026-11-30), a behaviour change. Proven with a real round trip: the settings page draws no second-language box for a schedule written in English, so posting it back as drawn dropped every custom label's `value_en`, because the labels were compared with `$role->custom_labels` after `fill()`, which by then held the post. The 15-minute translator then translated them again: a cost on every such save, and labels shown untranslated until it ran. `SaveCustomLabels` now compares with the labels read before `fill()`, and keeps a stored translation only where the form sent no `value_en`, so a box sent empty by a schedule not written in English still asks for a new translation, as before. The pinned door test is turned to the fixed behaviour; the round-trip test and the empty-box test are added. |
| S2.5 nets | done | main | (this commit) | 2026-11-30 | The guest page held before `viewGuest()` moves: `GuestPageCharacterizationTest` (the public feedback block, paid reviews only and only when published; the trailing slash to the registration link, through the HTTP kernel because the test client trims the slash, held back by a password; `?graphic=` with the past events before the month and without unlisted or password events, and `hide_past_events`; the ticket and RSVP embeds; the venue's videos carousel and `hide_videos`; an unclaimed schedule: a placeholder's page, a 404, and the app for its own people). Twelve more snapshot URLs, flat and hosted (the ticket and RSVP embeds, `?graphic=` as a visitor, an unclaimed, an empty and a second talent schedule, a past event as a follower, a venue embed); two runs identical. The harness cannot send a trailing slash either (it uses `get()`), so no snapshot claims to. 11 plants in `viewGuest()`: 9 caught; two cannot differ (`redirect()` and `redirect()->away()` answer alike for an absolute address; the view checks `hide_videos` itself). |
| P0 | done | refactor/p00-test-db-isolation (deleted) | 9ad67a11 | 2026-07-11 | Suite green 2x (173 tests, 612 assertions, 3 documented skips - see TEST_COVERAGE.md); NO known reds. Dev DB proven untouched (table create-times + row counts identical). Extra: `<ini name="memory_limit" value="1G"/>` added to phpunit.xml - suite peaks ~165MB and the local CLI default (128M) made bare `php artisan test` exit 255 (pre-existing OOM noted in TEST_COVERAGE.md); CI already runs 1G. Extended 2026-08-03 with per-session schemas (`tests/TestDatabase.php`) so concurrent sessions stop clobbering `eventschedule_test` - see the P0 follow-up note. |
| P1 | not started | | | | |
| P2 | done (with S1.1) | main | 282c6b370 | 2026-11-28 | getComparisonData() and getReplacementData() (with the fee helpers) moved verbatim to app/Services/Marketing/{ComparisonData,ReplacementData,PlanFigures}; one-line delegates kept. Golden fixtures unchanged, 44 comparison and replacement pages and the docs search index byte-identical before and after; source-scanning tests extended to the data files and proven by planted violations; sitemap:lastmod follows the data class (unit test). The 42 pages were re-dated once by the move. getDocSearchIndex() is S1.1 (the other session's line in it landed in `2de288f0f`). |
| P3 | tests-first done (refactor pending) | merged to main @ 9ad67a11 | | 2026-07-11 | EventGraphicStructuralTest: 3-class instantiation smoke (signature-collision fatal net) + per-layout valid-PNG/dimension checks for 1 and 3 events. Golden-image manifests stay session-local (Section 3.4). |
| P4 | not started | | | | |
| P5 | tests-first done (refactor pending) | merged to main @ 9ad67a11 | | 2026-07-11 | EncodedIdRoutingCharacterizationTest: 404-parity triples on event.edit + newsletter.edit. NOTE: the venue_id body-param site 404s on an invalid hash (chained findOrFail - it does NOT fall through to the no-venue path); the work order's nullable-find example was wrong for this site, trust the pinned test. |
| P6 | not started | | | | |
| P7 | tests-first done (split pending) | merged to main @ 9ad67a11 | | 2026-07-11 | RoleGuestSurfaceCharacterizationTest (11 tests): viewGuest minimum set (home/slug/id/date/embed), unknown slug -> 302 to schedule home (NOT 404), unknown subdomain -> 302 app_url() (NOT 404), calendarEvents JSON shape + unclaimed empty shell, follow/unfollow + guest sign-up redirect, unsubscribe page, followers QR PNG, past-events before-param gate. |
| P8 | tests-first partial (split pending) | merged to main @ 9ad67a11 | | 2026-07-11 | resendInvite (stub notify + already-signed-up reject) in EventCurationModerationCharacterizationTest; team add/update/remove already in MiscFeaturesTest; merge flows already in ScheduleFeaturesTest. AI-cluster endpoints untested (need Gemini/OpenAI mocks - route smokes only via RouteLoadTest). |
| P9 | tests-first done (split pending) | merged to main @ 9ad67a11 | | 2026-07-11 | Curate flow (editor accepted / guest unaccepted / duplicate error / uncurate) + photo approve/reject pair in EventCurationModerationCharacterizationTest; guest-import in ScheduleFeaturesTest; fan content + poll vote in EventTest. NOTE: storeMember stub path needs an inviter hydrated from DB (language_code) - actingAs with a non-fresh factory user 500s; that is a fixture artifact, not an app bug. |
| P10 | tests-first done (split pending) | merged to main @ 9ad67a11 | | 2026-07-11 | CheckoutBranchCharacterizationTest: cash branch end-to-end (unpaid sale + ticket.view redirect), payment_url redirect-out (event OWNER's payment_url verbatim), promo-on-paid-sale (payment_amount + discount_amount), volume discount, passBook (garbage-date reject + booking entry in sale_tickets.pass_usages JSON - no bookings table). Stripe/InvoiceNinja branches need live APIs (P15 will characterize up to redirect-out with HTTP fakes if needed). TicketingTest/PassBookingTest remain the backbone. |
| P11 | done | refactor/p11-saveevent-characterization (deleted) | 9ad67a11 | 2026-07-11 | 43 tests / 6 classes in tests/Feature/Characterization/ (venue, members, schedule/recurrence, tickets, curators, lifecycle, custom-fields) + SavesEventsOverHttp driver trait + CreatesScheduleData helpers (createGroup/createCurator/createVenueWithAddress/createRecurringEvent/followRole). Found BUG-001 (claim_venue_ownership verified-at copy undone by Role::updating hook) - pinned, see BUGS_FOUND.md. Notable pinned quirks: non-pass tickets on one-time events store pass_usage_type='total'; new venues attach with is_accepted=null (require_approval default TRUE); the flyer upload field is flyer_image (flyer_image_url rule is vestigial); custom-field whitelisting is two-layer (FormRequest Rule::in on the form path, repo whitelist for synthesized requests). Full suite 220 passed / 3 skipped. |
| P12 | not started | | | | |
| P13 (opt) | not started | | | | |
| P14 | tests-first done (decomposition pending) | merged to main @ 9ad67a11 | | 2026-07-11 | ViewGuestDeepCharacterizationTest (password gate incl. wrong-password `password_error` flash, private-event member/guest split, ticket embed, curator cross-schedule listing + is_accepted gate) + RoleUpdateCharacterizationTest (full roles-row column map, description_html derivation, same-email no-reset, audit row, profile-image upload, subdomain-change redirect). Custom-domain host variant NOT testable under phpunit (L13 - domain-group routes never load); covered by P1 route snapshots + manual QA. |
| P15 | not started | | | | |
| P16 | tests-first done (observers pending) | merged to main @ 9ad67a11 | | 2026-07-11 | ModelBootClosureCharacterizationTest (9 pins): markdown *_html, starts_at re-key of sold JSON + sale event_date (venue-local via creatorRole->timezone; SaleTicket::created seeds sold), pass bucket never re-keyed, name/description translation resets (Event + Role), email lowercase + *_normalized recompute, hosted email-change verification reset + VerifyEmail notification, boost-campaign cancel on delete (status cancelled, meta_status null), orphaned unregistered role HARD-deleted with its only event. |
| P17 | tests-first partial (conversion pending) | merged to main @ 9ad67a11 | | 2026-07-11 | NewsletterValidationCharacterizationTest: store/update/storeSegment error-key pins + TWO ordering pins (store 404s on missing role_id BEFORE validation; update flashes newsletter_already_sent BEFORE validation, no errors bag) - both sites fail rule 5(a) gate 1 as written, so the guards must stay ahead of validation in any conversion. Remaining converted actions get pins during P17 itself. |
| P18 (opt) | tests-first partial | merged to main @ 9ad67a11 | | 2026-07-11 | manageMembers allowed (MiscFeaturesTest) + denied-403 (NewsletterValidationCharacterizationTest) pinned; remaining authorize() sites get pins during P18. |
| F1 | not started | | | | |
| F2a | not started | | | | |
| F2b | not started | | | | |
| F3 | not started | | | | |
| F4 | not started | | | | |
| F5 (opt) | not started | | | | |
| O1 (stretch) | not started | | | | |
| O2 (opt) | tests-first done (refactor pending) | merged to main @ 9ad67a11 | | 2026-07-11 | NoFakeEmailCharacterizationTest: blocked/allowed domains, example.com pre-check, substring-matching semantics pinned (do NOT "fix" to exact-domain), size pinned at 3632 (source-derived until the data file exists), message pinned. |
| O3 (opt) | not started | | | | |
| O4 (stretch) | not started | | | | |

### Appendix F - What changed since the July survey (2026-11-28)

**Obsolete in this document:**
- One branch per phase (old §1 step 4, R5, the Campaign Log's branch column): CLAUDE.md says work on main. Replaced by §1 and R5 as rewritten.
- "The tree must be clean" (old §1 step 3): impossible with concurrent sessions. Replaced by the shared-checkout precondition.
- The standalone `storage/refactor/html_snapshot.php` (§3.3): replaced by the opt-in PHPUnit harness (S0.2). Its `putenv()` approach also contradicts CLAUDE.md's `$_SERVER` rule.
- §3.7's "Larastan must be installed first": bare PHPStan is already in vendor (S0.4).
- §3.8 gate 4 (`view:cache`): `tests/Unit/BladeViewsCompileTest.php` compiles every view in the suite now.
- The Dusk policy in P0 ("never run locally"): Dusk has its own `eventschedule_test_dusk` schema (CLAUDE.md).
- P14's "custom-domain host variant NOT testable": `ForcesEnvironment` (`forceEnv`) makes the hosted tables testable.
- `RouteLoadTest` is in `tests/Feature/` and `tests/Browser/`; the Campaign Log's `BUGS_FOUND.md` reference is retired.

**Sizes, July -> 2026-11-28:**

| Item | July | Now |
|---|---|---|
| RoleController | 6,046 lines / 84 methods | 10,058 / 142 |
| EventController | 4,252 / 68 | 5,683 / 90 |
| TicketController | 3,340 / 38 | 4,190 / 50 |
| AdminController | 3,146 | 4,280 |
| NewsletterController | 1,424 | 1,966 |
| MarketingController | 5,405 | 3,859 (after P2) |
| routes/web.php | 1,383 | 2,628 |
| `update()` | 826 | 1,431 |
| `viewGuest()` | 466 | 842 |
| `checkout()` | 608 | 349 (already split into private helpers) |
| `saveEvent()` | 1,538 at 324-1860 | 2,147 at 870-3017 |
| inline `validate()` / `decodeId` sites / `is_deleted` filters | 124 / 231 / 84 | 197 / 383 / 206 |
| for-* pages | 34 | 44 |
| event/edit, role/edit, calendar partial | 7,942 / 7,953 / 3,972 | 12,739 / 11,949 / 5,475 |

P12's seam map is stale throughout. L1's `request()->schedule_type` lines are now ~1708, 1723, 1737, 1762; L4's `createApp` is now ~7526 of `event/edit`.

**Blind spots the suite has today (the nets in Stage 0 exist for these):**
1. **Hosted domain-group routes never load under phpunit.** As `route:list` measured: hosted-nexus 1,337 routes (559 domain-scoped), hosted-non-nexus 1,015 (96), selfhost 987 (0), testing 1,124 flat. Many actions are registered twice, domain group and flat (checkout, booking request), so a split that rewires one copy passes the whole suite. About 8 test files boot the hosted table.
2. **87 `is_testing` short-circuits in `app/`** (signup codes, registration-closed checks, every throttle).
3. **Dusk runs selfhost** (`.env.example`), and feature CI runs hosted but flat: no journey covers hosted.
4. **Source scans that silently skip** a file that moved (S0.5).
5. **No real untested-route list** (S0.6). A static estimate finds ~200 of 1,124 routes no test names, including all of `CarpoolController`, the AI endpoints, admin newsletter templates, feed review actions and the calendar reauthorize/unsync routes.

**External services in new tests** (CLAUDE.md's pins stay): Stripe bypasses `Http::fake` (use `ApiRequestor::setHttpClient()` and reset it in `tearDown`, or it leaks into later tests on that shard); Google, Microsoft and CalDAV need Guzzle handlers; Gemini needs `config('services.google.gemini_key')` plus `Http::fake`, or a test passes against the "disabled" branch; DigitalOcean and Meta tokens are set only beside `Http::fake()`.
