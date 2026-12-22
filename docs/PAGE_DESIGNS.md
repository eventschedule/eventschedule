# Page designs

A page design is how a schedule's public pages are drawn (Style > Page design). It is one folder of
Blade views. Nothing else in the app names it: add the folder and the design is in the form, at
`?design=<key>`, in backups and in validation; take the folder away and its schedules are drawn in
the classic page again. `App\Services\GuestPages\PageDesign` is the whole mechanism.

This file is written for a person or an AI agent making a new one. On eventschedule.com, where nobody
can add files, the same thing is done with Custom CSS: see the guide,
https://eventschedule.com/docs/schedule-styling#ai-agent.

## The folder

`resources/views/designs/<key>/`, where the key is 2 to 16 characters: a letter, then lower case
letters, digits and hyphens, and not the name of a Page style (`GuestPageSetting::MODES`). Two designs ship: `classic` (Calm), which is the pages' own drawing and
has no folder, and `lights` (Bold), which is the example to read.

`design.php` is required and returns an array:

| Key | |
|---|---|
| `name` | What the owner reads in the form. Use `__()` in a design that ships with the app. |
| `palette` | Optional. The page's colours while the owner has picked no Page style: `'light'` or `'dark'`, then six hex colours: ground, card, well, ink, second ink, third ink. The shape of a row of `GuestTheme::PALETTES`. |

Each other view is a slot. Leave one out and the page draws its own.

| Slot | Where it is drawn | Given |
|---|---|---|
| `schedule-styles` | Before a schedule's page: a `<style>`, a script | `$role`, `$pageDesign` |
| `schedule-name` | In the header, in place of the cover picture and the `<h1>` | also `$headName` |
| `schedule-lead` | At the end of the header, in place of the next events above the list | also `$upcoming`, `$pastEvents`, `$leadCategory`, `$leadNarrowed`, `$leadQuery`, `$headActions` |
| `event-styles` | Before an event's page | `$event`, `$date`, `$role`, `$pageDesign` |
| `event-head` | Across the top of an event's page, in place of the date, the name and the short description | also `$eventName`, `$eventShortDescription`, `$displayLang` |

`$pageDesign->role` is the schedule whose look the page wears. On an event's page that can be the
venue or a performer and not `$role`, so take colours from it.

The page's `.gk-stage` carries the class `gk-<key>`. Hang every rule from it. (The name's font is the owner's, set
on the element itself: a rule that changes it needs `!important`.)

The smallest useful design is two files, `design.php` and `schedule-styles.blade.php`:

```blade
<style {!! nonce_attr() !!}>
    .gk-print .gk-head-name { text-transform: uppercase; letter-spacing: .04em; }
</style>
```

## What a design must keep

- **One `<h1>` a page**, the schedule's name or the event's. On an event's page it keeps
  `id="gp-event-title"`, and the short description `id="gp-event-short-description"`. Those ids are
  published to owners, whose own CSS uses them.
- **The date of an event**: `@include('event.partials.dateline')` prints it in the schedule's timezone
  and language. Never work out a date again.
- **Colours come from the tokens** (`--gk-stage`, `--gk-stage-raised`, `--gk-stage-well`,
  `--gk-stage-ink`, `-ink-2`, `-ink-3`, `--es-accent`, `--es-accent-text`, `--es-accent-readable`), so
  an owner's Page style, light or dark, works in every design. Text keeps 4.5:1 on its ground.
- **Somebody's words are escaped**: `{{ }}`, with `dir="{{ content_dir_for_language($text, $lang) }}"`
  where they may be in another direction than the page. The header is inside a `v-pre`, so nothing in
  it is a Vue template; keep a slot's text out of any element Vue mounts.
- **Nothing from outside**: no CDN, no remote font. The fonts are in `public/vendor/fonts`.
- **Inline `<style>` and `<script>` carry the nonce** (`{!! nonce_attr() !!}`). Notes inside them are
  Blade comments, so they are not sent.
- **No filter or transform on `html` or `body`**: it un-fixes everything fixed.
- **No query for each event**: `$upcoming` is loaded without tickets. Load what a slot needs once for
  all its events, as `designs/lights/schedule-lead` does.
- **It works without its script, with reduced motion, in Hebrew and Arabic, and at 390 pixels wide.**

An embed, the picture of `?graphic=1` and an event framed on another site are always the classic page.

## Seeing it

`/<schedule>?design=<key>` draws a schedule in it without saving, and so does the same parameter on an
event's address. `php artisan test tests/Feature/PageDesignTest.php` opens both pages in every design
of the install and holds the rules above that a test can read.
