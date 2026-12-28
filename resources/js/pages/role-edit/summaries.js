// What the schedule form says of itself (role/edit.blade.php): the one line under each tab's name and beside each
// row, worked out from the fields as they stand (window.FormKit draws them, partials/form-kit-script), and the lists
// whose rows are added, removed and dragged by buttons, which fire no input event: each is watched, so its tab is
// marked and a row that was there when the page loaded and is gone is named by the save bar before Save removes it.
// With them, what the page does once as it is ready: the switches that show what belongs to them, the Style tab's
// fields coming back if its islands never start, the note under the address and the Copy button under the title.
//
// What it starts from is App\View\Schedules\SummariesEditor's (`summariesSetup` in the island). The entry calls
// init() in the DOMContentLoaded handler this was, in its place among the others: the lines are drawn once the
// handlers before it have set the fields. The page is armed 600 ms after it has loaded, when its pickers and lists
// have drawn themselves; nothing before that is a change. Nothing runs when the module is loaded.

import { showCopied } from './copied.js';
import { initSwitch as initGiftCardSwitch } from './gift-cards.js';
import { initForm as initSponsorForm } from './sponsors.js';

export function init(config) {
    var kit = window.FormKit;
    var form = document.getElementById('edit-form');
    if (! kit || ! form) {
        return;
    }
    var words = config.words;

    function all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }
    function values(selector, root) {
        return all(selector, root).map(function(input) { return String(input.value || '').trim(); }).filter(Boolean);
    }
    // The labels of the switches that are on, inside one pane.
    function onLabels(root) {
        return all('input[type="checkbox"]:checked', root).map(function(input) {
            var label = input.id ? root.querySelector('label[for="' + input.id + '"]') : null;
            return label ? label.textContent.trim() : '';
        }).filter(Boolean);
    }
    function radioLabel(name) {
        var input = document.querySelector('input[type="radio"][name="' + name + '"]:checked');
        var label = input ? (input.closest('label') || (input.id ? document.querySelector('label[for="' + input.id + '"]') : null)) : null;
        var words = label ? (label.querySelector('.font-medium, .font-semibold') || label) : null;
        return words ? words.textContent.trim().split('\n')[0].trim() : '';
    }
    // The names in one of the hidden link lists (a video's title, a link's site).
    function jsonNames(name) {
        try {
            return (JSON.parse(kit.value('input[name="' + name + '"]') || '[]') || []).map(function(item) {
                return String((item && (item.name || item.url)) || '').trim();
            }).filter(Boolean);
        } catch (e) {
            return [];
        }
    }
    function list(items, emptyText) {
        return items.length ? items.join(', ') : { text: emptyText === undefined ? words.none : emptyText, empty: true };
    }
    function byId(id) {
        return document.getElementById(id);
    }
    // Details. Not the name: that is the page's title, just above. Where the schedule's times are
    // (a wrong zone shifts every event, so it comes first) and its language; a live announcement
    // instead, since that is on every page a visitor opens and easy to forget.
    function announcementText() {
        return kit.value('#banner_message').split('\n')[0]
            .replace(/!?\[([^\]]*)\]\([^)]*\)/g, '$1')
            .replace(/[*_`~#>]+/g, '')
            .trim();
    }
    kit.summary('section-details', function() {
        if (words.banner_is_pro && kit.on('banner_enabled')) {
            return words.announcement + ': ' + (announcementText() || words.on);
        }
        // "America/Argentina/Buenos_Aires" says Buenos Aires.
        var zone = kit.value('#timezone').split('/').pop().replace(/_/g, ' ');
        // Both languages, as the Language and time row says them ("English + Português (Portugal)").
        var translated = kit.on('translation_enabled') ? kit.chosen('#translation_language_code') : '';
        return kit.join([zone, kit.chosen('#language_code') + (translated ? ' + ' + translated : '')]);
    });
    // In the words the settings page uses ("12-hour"), the zone by its city as the tab says it,
    // and the first day of the week only when it is not the usual Sunday.
    kit.summary('details:localization', function() {
        var translated = kit.on('translation_enabled') ? kit.chosen('#translation_language_code') : '';
        var weekStart = kit.value('#first_day_of_week') && kit.value('#first_day_of_week') !== '0' ? words.week_starts.replace(':day', kit.chosen('#first_day_of_week')) : '';
        return kit.join([
            kit.chosen('#language_code') + (translated ? ' + ' + translated : ''),
            kit.value('#timezone').split('/').pop().replace(/_/g, ' '),
            kit.on('use_24_hour_time') ? words.hours_24 : words.hours_12,
            weekStart,
        ]);
    });
    // The glossary's terms, by name (a count would need a plural in every language).
    kit.summary('details:glossary', function() {
        return list(values('#glossary-items input[name$="[term]"]'));
    });
    // The message's first line as it reads, without its Markdown; off (or not on Pro, where the
    // page does not show it) says so.
    kit.summary('details:announcement', function() {
        if (! words.banner_is_pro || ! kit.on('banner_enabled')) {
            return { text: words.off, empty: true };
        }
        var message = announcementText();
        return message ? message.slice(0, 80) : words.on;
    });
    kit.summary('details:contact', function() {
        var phone = byId('role_phone') ? String(byId('role_phone').value || '').trim() : '';
        return kit.join([kit.value('#email'), phone, kit.value('#website').replace(/^https?:\/\//, '')]) || { text: words.none, empty: true };
    });

    // Address
    // Written the way an address is, with a comma; without one, the map and the guest page have
    // nothing to place the venue by, so it asks.
    kit.summary('section-address', function() {
        var parts = [kit.value('#address1'), kit.value('#city')].filter(Boolean);
        return parts.length ? parts.join(', ') : { text: words.prompt_address, empty: true };
    });

    // Style. A part that is "none" is left out, so a row never reads "Banner · None". The chip
    // beside two of the lines (the picture, the gradient) is asked of the tab's islands, which
    // know the addresses; without them the line is words alone.
    function styleChip(kind) {
        return window.StyleStudio && window.StyleStudio[kind] ? window.StyleStudio[kind]() : '';
    }
    function backgroundSummary() {
        var type = kit.radio('background');
        var text = radioLabel('background');
        if (type === 'aurora') {
            text = kit.join([text, kit.chosen('#aurora_palette'), kit.on('aurora_motion') ? '' : words.aurora_still]);
        } else if (type === 'gradient') {
            text = kit.join([text, kit.chosen('#background_colors')]);
        } else if (type === 'image') {
            text = kit.join([text, kit.chosen('#background_image')]);
        } else {
            text = kit.join([text, kit.value('#background_color').toUpperCase()]);
        }
        return { text: text, chip: styleChip('backgroundChip') };
    }
    // The background first, named as one ("Image" alone said nothing): it is most of what a
    // visitor sees. Then the header and the font only where they are not the defaults (Banner,
    // Roboto); at 1280 the line holds some 25 characters.
    kit.summary('section-style', function() {
        var background = radioLabel('background');
        return kit.join([
            background ? words.background + ': ' + background : '',
            kit.radio('header_style') && kit.radio('header_style') !== 'banner' ? radioLabel('header_style') : '',
            kit.value('#font_family') && kit.value('#font_family') !== 'Roboto' ? kit.chosen('#font_family') : '',
        ]);
    });
    kit.summary('style:advanced', function() {
        if (kit.radio('header_style') !== 'banner') {
            return { text: radioLabel('header_style'), chip: '' };
        }
        return {
            text: kit.join([radioLabel('header_style'), kit.value('#header_image') === 'none' ? '' : kit.chosen('#header_image')]),
            chip: styleChip('headerChip'),
        };
    });
    kit.summary('style:background', backgroundSummary);
    // The animation is named under Calendar too: it plays on a phone, and whenever a visitor
    // switches to the list.
    kit.summary('style:animation', function() {
        return kit.join([radioLabel('event_layout'), kit.on('hide_past_events') ? words.past_events_hidden : '', kit.on('show_next_event') ? '' : words.next_event_hidden, kit.radio('list_animation') === 'none' ? '' : radioLabel('list_animation')]);
    });
    kit.summary('style:css', function() {
        var css = document.querySelector('#custom_css, #custom_css_stored');
        var first = css ? String(css.value || '').trim().split('\n')[0].trim().slice(0, 60) : '';
        return first ? { text: first } : { text: words.none, empty: true };
    });
    // The islands start after this script has run; once they have, the lines are drawn again so
    // the chips are there.
    document.addEventListener('style:ready', function() { kit.refresh(); });

    // Page content. Names where there are names; the photos are counted with the plural the
    // event form uses ("12 photos").
    function galleryCount() {
        var editor = byId('gallery-editor-app');
        var tiles = all('#gallery-editor-app .es-gallery-tile').length;
        return editor && editor.dataset.mounted ? tiles : (tiles || words.gallery_count);
    }
    kit.summary('page:videos', function() {
        // By name, at most three: a count would need a plural in every language, and a phone
        // shows a row's whole line.
        var names = jsonNames('youtube_links');
        if (! names.length) {
            return { text: words.none, empty: true };
        }
        return names.slice(0, 3).join(', ') + (names.length > 3 ? ', …' : '');
    });
    kit.summary('page:gallery', function() {
        // Locked: the plain state, not an invitation to add photos the plan does not allow.
        if (! byId('gallery-editor-app')) {
            return { text: words.none, empty: true };
        }
        var count = galleryCount();
        // Photos kept from a lapsed plan are not on the page: that is what to say.
        if (words.gallery_mode === 'downgraded' && count) {
            return { text: words.gallery_hidden, warn: true };
        }
        if (! count) {
            return { text: words.gallery_prompt, empty: true };
        }
        return count === 1 ? words.gallery_one : words.gallery_many.replace(':count', count);
    });
    // The tab names what the public page shows, in the order of its rows, and nothing it merely
    // could: the list of everything the tab holds read exactly like a list of what was on.
    kit.summary('section-page', function() {
        var photos = byId('gallery-editor-app') ? galleryCount() : 0;
        // Photos kept from a lapsed plan are not on the page; that is the thing to say.
        if (words.gallery_mode === 'downgraded' && photos) {
            return { text: words.gallery_hidden, warn: true };
        }
        var shown = [
            jsonNames('social_links').length ? words.social_links : '',
            jsonNames('youtube_links').length ? words.videos : '',
            photos ? words.gallery : '',
            // Stored sponsors stay on the page on any plan, so they are named on any plan.
            sponsorCount() && sponsorsShown() ? words.sponsors : '',
            byId('page-tab-map') && kit.on('show_venues_map') ? words.venue_map : '',
            byId('page-tab-accommodation') && kit.on('stay22_enabled') ? words.accommodation : '',
        ].filter(Boolean);
        return shown.length ? shown.join(', ') : { text: words.nothing_added, empty: true };
    });

    // Customize
    function subscheduleNames() {
        return values('#group-items input[name$="[name]"]');
    }
    function fieldNames() {
        return values('#event-custom-fields-container input[name$="[name]"]');
    }
    function categoryNames() {
        return values('#event-categories-container input[name$="[name]"]');
    }
    function labelValues() {
        return values('#custom-labels-list input[name$="[value]"]');
    }
    kit.summary('customize:subschedules', function() { return list(subscheduleNames()); });
    kit.summary('customize:custom-fields', function() { return list(fieldNames()); });
    // The twelve a schedule starts with, untouched, are said as that: listed, they filled four lines
    // of a phone with names nobody chose.
    var defaultCategoryNames = (function() {
        var box = byId('event-categories-container');
        try {
            return JSON.parse((box && box.dataset.defaultCategories) || '[]').map(function(category) { return String(category.name); }).sort();
        } catch (e) {
            return [];
        }
    })();
    function categoriesUntouched(names) {
        var sorted = names.slice().sort();
        return defaultCategoryNames.length > 0 && sorted.length === defaultCategoryNames.length
            && sorted.every(function(name, index) { return name === defaultCategoryNames[index]; });
    }
    kit.summary('customize:categories', function() {
        var names = categoryNames();
        return categoriesUntouched(names)
            ? config.defaultCategoriesSummary.replace('__N__', names.length)
            : list(names);
    });
    kit.summary('customize:custom-labels', function() { return list(labelValues()); });
    // What has been made the schedule's own, counted ("Sub-schedules: 2", no plural needed); the
    // rows name them. Names here mixed with row names read as one list. The categories a schedule
    // starts with are not a change.
    kit.summary('section-subschedules', function() {
        var categories = categoryNames();
        // Null is "not changed"; every default category removed is a change, and counts as 0.
        var counted = [
            [words.subschedules, subscheduleNames().length || null],
            [words.custom_fields, fieldNames().length || null],
            [words.categories, ! byId('event-categories-container') || categoriesUntouched(categories) ? null : categories.length],
            [words.custom_labels, labelValues().length || null],
        ].filter(function(pair) { return pair[1] !== null; }).map(function(pair) { return pair[0] + ': ' + pair[1]; });
        return counted.length ? kit.join(counted) : { text: words.defaults, empty: true };
    });

    // Settings
    // What the tab holds, not the address again: that is under the page's title. The one setting
    // here that changes what happens is what a new event starts as, so it is said when it is not
    // the usual Public.
    kit.summary('section-settings', function() {
        var visibility = kit.value('#default_event_visibility');
        if (visibility && visibility !== 'public') {
            return words.new_events + ': ' + kit.chosen('#default_event_visibility');
        }
        return { text: words.settings_holds, empty: true };
    });
    // What is on, each only where its control is on the page; the network only when the schedule
    // is listed on it ("Not listed" and "Not decided yet" are its off states).
    kit.summary('settings:advanced', function() {
        var on = [
            kit.on('show_accessibility_widget') ? words.accessibility_widget : '',
            kit.on('promotions_opt_out') ? words.promotions_hidden : '',
            kit.value('#federation_enabled') === '1' ? words.on_network : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });
    // What a new event starts as: its visibility, its category when it has one, and that it is
    // given no performers when that switch is off.
    kit.summary('settings:events', function() {
        var category = kit.value('#default_category_id') ? kit.chosen('#default_category_id') : '';
        var performersOff = byId('add_performers') && ! kit.on('add_performers') ? words.performers_off : '';
        return kit.join([kit.chosen('#default_event_visibility'), category, performersOff]);
    });

    // Tickets
    // The presets by name, the default marked, as the island draws them; the server's words until
    // it has (TicketPresetsEditor.vue mounts on the list).
    function presetNames() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return [];
        }
        if (! host.dataset.mounted) {
            return host.dataset.summary ? [host.dataset.summary] : [];
        }
        return Array.prototype.map.call(host.querySelectorAll(':scope > [data-list-row]'), function(row) {
            var named = row.querySelector('[data-row-name]');
            var name = named ? named.textContent.replace(/\s+/g, ' ').trim() : '';
            return name && row.querySelector('.event-chip') ? name + ' (' + words.preset_default + ')' : name;
        }).filter(Boolean);
    }
    kit.summary('tickets:presets', function() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return '';
        }
        var names = presetNames();
        if (! names.length) {
            return { text: words.none, empty: true };
        }
        if (! host.dataset.mounted) {
            return names[0];
        }
        // The owner's toggle as it stands; anyone else has no toggle, and reads what is saved.
        var team = byId('ticket_presets_team');
        var teamOn = team ? team.checked : host.dataset.teamOn === '1';
        return names.join(', ') + (teamOn ? ' · ' + words.preset_team : '');
    });
    // MoneyUtils::format() in the browser, as the event form has it: the currency's decimals, a
    // ',' between thousands, a whole amount without '.00', the symbol in front or the code after.
    function formatMoney(amount, currency) {
        var rules = words.money;
        var code = String(currency || 'USD').toUpperCase();
        var decimals = rules.zero_decimal.indexOf(code) === -1 ? 2 : 0;
        var parts = (parseFloat(amount) || 0).toFixed(decimals).split('.');
        var number = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (parts[1] && parts[1] !== '00' ? '.' + parts[1] : '');
        return rules.symbols[code] ? rules.symbols[code] + number : number + ' ' + (rules.codes[code] || code);
    }
    // The amounts in the currency chosen for them: "25, 50" did not say whose money.
    kit.summary('tickets:gift-cards', function() {
        if (! kit.on('gift_cards_enabled')) {
            return { text: words.off, empty: true };
        }
        var currency = kit.value('#gift_card_currency_code');
        var amounts = values('input[name="gift_card_amounts[]"]').map(function(amount) { return formatMoney(amount, currency); });
        return kit.join([words.on, amounts.join(', ')]);
    });
    // The presets by name alone (the row marks the default and the team switch), then gift cards
    // after a dot, so a feature is not read as one more preset. Nothing: a quiet state, since a
    // schedule that never sells is not asked to.
    function presetPlainNames() {
        var host = byId('ticket-preset-items');
        if (! host) {
            return [];
        }
        if (! host.dataset.mounted) {
            return host.dataset.names ? [host.dataset.names] : [];
        }
        return Array.prototype.map.call(host.querySelectorAll(':scope > [data-list-row] [data-row-name]'), function(named) {
            return named.textContent.replace(/\s+/g, ' ').trim();
        }).filter(Boolean);
    }
    kit.summary('section-tickets', function() {
        var names = presetPlainNames();
        // Reminders are left out: on a paying schedule they are on by default, so naming them would
        // take every tab's quiet "Not set up" away. Their row says what they do.
        var held = kit.join([names.join(', '), kit.on('gift_cards_enabled') ? words.gift_cards : '']);
        return held || { text: words.not_set_up, empty: true };
    });
    // On and when ("1 day before"), or Off: the select's own label says the when.
    kit.summary('tickets:reminders', function() {
        if (! kit.on('ticket_reminders_enabled')) {
            return { text: words.off, empty: true };
        }
        var select = byId('ticket_reminders_hours');
        return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].text : words.reminders;
    });
    // Whether the calendar entries carry text of the schedule's own, then the two feeds, which a
    // saved schedule always has. Its field names read as a list of things switched on.
    kit.summary('integration:advanced', function() {
        var custom = kit.value('#calendar_description_template') !== '';
        return {
            text: kit.join([custom ? words.custom_text : words.default_text, byId('ical_feed_url') ? 'iCal, RSS' : '']),
            empty: ! custom,
        };
    });
    // The shared address's switches repeat the owner's names, so each name is said once.
    kit.summary('settings:notifications', function() {
        var pane = byId('settings-tab-notifications');
        if (! pane) {
            return '';
        }
        var boxes = all('input[type="checkbox"]', pane);
        if (boxes.length && boxes.every(function(box) { return box.checked; })) {
            return words.all_on;
        }
        var names = onLabels(pane).filter(function(name, index, names) { return names.indexOf(name) === index; });
        return names.length ? names.join(', ') : { text: words.all_off, empty: true };
    });

    // Engagement
    function fanContent() {
        return [
            kit.on('fan_comments_enabled') ? words.comments : '',
            kit.on('fan_photos_enabled') ? words.photos : '',
            kit.on('fan_videos_enabled') ? words.videos_label : '',
        ].filter(Boolean);
    }
    // The list is drawn only on a plan that can edit it; a schedule whose plan lapsed still has
    // its stored sponsors on its pages, so the row counts those.
    function sponsorCount() {
        return byId('sponsors-list') ? all('#sponsors-list .sponsor-item').length : config.storedSponsorCount;
    }
    // Off dims the list and says so beside the switch: the sponsors are kept, only not shown.
    function sponsorsShown() {
        var toggle = document.querySelector('input[type="checkbox"][name="show_sponsors"]');

        return ! toggle || toggle.checked;
    }
    function syncSponsorsShown() {
        var note = byId('sponsors-hidden-note');
        var list = byId('sponsors-list');

        if (note) { note.hidden = sponsorsShown(); }
        if (list) { list.classList.toggle('opacity-50', ! sponsorsShown()); }
    }
    document.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'show_sponsors') { syncSponsorsShown(); }
    });
    syncSponsorsShown();

    // "Open the map on arrival" and the list of venues are about a map that is switched on.
    function syncVenueMapRows() {
        var on = kit.on('show_venues_map');
        ['venues-map-open-row', 'venue-map-venues'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) { el.hidden = ! on; }
        });
    }
    document.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'show_venues_map') { syncVenueMapRows(); }
    });
    // Once at load too: a browser that restores a form on reload ticks the switch without
    // saying so, and "Open the map on arrival" stayed hidden under a switch that was on.
    syncVenueMapRows();
    // A row of one switch says On or Off, the words beside the tab's "All off".
    kit.summary('engagement:requests', function() {
        if (! kit.on('accept_requests')) {
            return { text: words.off, empty: true };
        }
        return kit.join([words.on, kit.on('require_approval') ? words.approval_required : '']);
    });
    kit.summary('engagement:fan_content', function() {
        var kinds = fanContent();
        return kinds.length ? kinds.join(', ') : { text: words.all_off, empty: true };
    });
    kit.summary('engagement:feedback', function() {
        if (! kit.on('feedback_enabled')) {
            return { text: words.off, empty: true };
        }
        return kit.join([words.on, kit.chosen('#feedback_delay_hours')]);
    });
    kit.summary('engagement:carpool', function() {
        return kit.on('carpool_enabled') ? words.on : { text: words.off, empty: true };
    });
    // By name, from each card's own data (a name is optional, and a card added on the page has no
    // name element); a list with no names is counted. A plan without the editor shows the stored
    // sponsors on the page, so they are counted from the server's number.
    kit.summary('page:sponsors', function() {
        var count = sponsorCount();
        if (! count) {
            return { text: words.none, empty: true };
        }
        var names = all('#sponsors-list .sponsor-item').map(function(item) {
            try {
                return String(JSON.parse(item.dataset.sponsor || '{}').name || '').trim();
            } catch (e) {
                return '';
            }
        }).filter(Boolean);
        var said = names.length ? names.join(', ') : words.sponsors + ': ' + count;
        return sponsorsShown() ? said : kit.join([said, words.sponsors_hidden]);
    });
    kit.summary('page:map', function() {
        if (! kit.on('show_venues_map')) {
            return { text: words.off, empty: true };
        }
        return kit.on('venues_map_open') ? kit.join([words.on, words.venue_map_starts_open]) : words.on;
    });
    kit.summary('page:accommodation', function() {
        return kit.on('stay22_enabled') ? words.on : { text: words.off, empty: true };
    });
    // The two places a visitor leaves an address, by short names (the switches' labels are in
    // Title Case and long).
    kit.summary('engagement:mailing-list', function() {
        var on = [
            kit.on('show_subscribe_panel') ? words.signup_panel : '',
            kit.on('show_event_interest') ? words.notify_card : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });
    kit.summary('section-engagement', function() {
        var on = [
            kit.on('accept_requests') ? words.requests : '',
            kit.on('show_subscribe_panel') || kit.on('show_event_interest') ? words.mailing_list : '',
            fanContent().length ? words.fan_content : '',
            kit.on('feedback_enabled') ? words.feedback : '',
            kit.on('carpool_enabled') ? words.carpool : '',
        ].filter(Boolean);
        return on.length ? on.join(', ') : { text: words.all_off, empty: true };
    });

    // Sources, auto import. Pulling events in is a curator's main job, so an empty list asks.
    kit.summary('section-sources', function() {
        var names = values('#source-schedule-items input[type="text"]');
        return names.length ? names.join(', ') : { text: words.prompt_sources, empty: true };
    });
    function autoImports() {
        // By prefix: a row added on the page is named import_urls[new_0], not import_urls[].
        var urls = values('input[name^="import_urls["]').map(function(url) { return url.replace(/^https?:\/\//, ''); });
        return urls.concat(values('input[name^="import_cities["]'));
    }
    kit.summary('integration:auto-import', function() {
        return autoImports().join(', ') || { text: words.none, empty: true };
    });

    // Integrations
    // Which way events go, with the schedule named, since the row's title is the calendar:
    // "To Google Calendar" beside "Google Calendar" said it twice. Read from the radios where they
    // are on the page (the owner with a connected account, and CalDAV for everyone); elsewhere the
    // saved direction, which the server leaves empty for an owner whose account is not connected.
    function syncing(name, calendar, saved) {
        var radios = document.querySelector('input[type="radio"][name="' + name + '"]');
        var direction = radios ? kit.radio(name) : saved;
        if (direction === 'to') {
            return words.sync_to.replace(':calendar', calendar);
        }
        if (direction === 'from') {
            return words.sync_from.replace(':calendar', calendar);
        }
        if (direction === 'both') {
            return words.sync_both;
        }
        return { text: radios ? words.sync_off : words.not_connected, empty: true };
    }
    // The address buyers see the mail come from; with no server of the schedule's own, mail still
    // goes out, from the default sender.
    kit.summary('integration:email', function() {
        if (words.email_failing) {
            return { text: words.email_failing, warn: true };
        }
        return kit.value('input[name="email_settings[from_address]"]') || kit.value('input[name="email_settings[host]"]')
            || { text: words.default_sender, empty: true };
    });
    kit.summary('integration:google', function() {
        return syncing('sync_direction', 'Google', words.google_direction);
    });
    kit.summary('integration:microsoft', function() {
        return syncing('microsoft_sync_direction', 'Outlook', words.microsoft_direction);
    });
    kit.summary('integration:caldav', function() {
        return words.caldav_connected ? syncing('caldav_sync_direction', 'CalDAV', '') : { text: words.not_connected, empty: true };
    });
    kit.summary('section-integrations', function() {
        var on = [
            ! words.email_failing && kit.value('input[name="email_settings[host]"]') ? words.email : '',
            words.google_connected ? 'Google' : '',
            words.microsoft_connected ? 'Outlook' : '',
            words.caldav_connected ? 'CalDAV' : '',
            byId('integration-tab-auto-import') && autoImports().length ? words.auto_import : '',
            words.has_feeds ? words.feeds : '',
        ].filter(Boolean);
        if (words.email_failing) {
            return { text: words.email_failing, warn: true };
        }
        // The account's Integrations tab says it the same way.
        return on.length ? on.join(', ') : { text: words.none_connected, empty: true };
    });

    // Gift cards: what a gift card needs is shown once the switch is on.
    initGiftCardSwitch(byId);

    // Sponsors: the form behind its link (role-edit/sponsors.js).
    initSponsorForm(byId);

    kit.refresh();
    // The Style tab's pickers are islands laid over fields that are out of sight while they run
    // (class st-js on the tab). If the islands have not started a few seconds after the page
    // has loaded (a build that failed, a blocked script), the fields come back: the tab is then
    // today's dropdowns, and still saves.
    window.addEventListener('load', function() {
        setTimeout(function() {
            var styleTab = document.getElementById('section-style');
            if (styleTab && ! window.StyleStudio) {
                styleTab.classList.remove('st-js');
            }
        }, 5000);
    });
    // Not the controls that belong to another form and only sit inside this one's markup (the
    // merge target): choosing one is not a change to the schedule. Nor what is marked data-no-dirty,
    // which acts at once and is not part of a save (the code texted to the schedule's phone).
    kit.track(form, { ignore: '[form]:not([form="edit-form"]), [data-no-dirty], [data-no-dirty] *' });

    // The lists whose rows are added, removed and dragged by buttons, which fire no input event.
    // Each is watched: a change marks its tab, and a row that was there when the page loaded and
    // is gone now is something Save will remove, which the bar says before it happens.
    var lists = [
        ['section-subschedules', '#group-items'],
        ['section-subschedules', '#event-custom-fields-container'],
        ['section-subschedules', '#event-categories-container'],
        ['section-subschedules', '#custom-labels-list'],
        ['section-page', '#sponsors-list'],
        ['section-engagement', '#approved-subdomains-items'],
        ['section-sources', '#source-schedule-items'],
        ['section-details', '#glossary-items'],
        ['section-tickets', '#gift-card-amounts-items'],
        ['section-tickets', '#ticket-preset-items'],
        ['section-integrations', '#import-url-items'],
        ['section-integrations', '#import-city-items'],
        ['section-page', '#links-tab-youtube_videos'],
        ['section-page', '#links-tab-social_links'],
    ].map(function(entry) {
        var element = document.querySelector(entry[1]);
        return element ? { section: entry[0], element: element, saved: [] } : null;
    }).filter(Boolean);

    // By name where the row had one when the page loaded ("Main stage"), by its tab where it
    // did not.
    function removals() {
        var sections = [];
        var items = [];
        lists.forEach(function(entry) {
            entry.saved.forEach(function(saved) {
                if (saved.row.isConnected) {
                    return;
                }
                if (! sections.includes(entry.section)) {
                    sections.push(entry.section);
                }
                items.push({ section: entry.section, name: saved.name });
            });
        });
        document.dispatchEvent(new CustomEvent('formkit:removes', { detail: { sections: sections, items: items } }));
    }

    function rowName(row) {
        var named = row.querySelector('[data-row-name], input[type="text"], input[type="url"], input[type="number"]');
        var text = named ? (named.value !== undefined && named.value !== '' ? named.value : named.textContent) : '';
        return String(text || '').replace(/\s+/g, ' ').trim().slice(0, 60);
    }

    window.addEventListener('load', function() {
        // After the page's own setup (pickers mounting, lists being drawn), which is not a change.
        setTimeout(function() {
            lists.forEach(function(entry) {
                var watch = function() {
                    // The two link lists are redrawn whole on every change, so a redraw is not a removal.
                    var linkList = entry.element.classList.contains('links-tab-content');
                    entry.saved = linkList ? [] : Array.prototype.slice.call(entry.element.children).map(function(row) {
                        return { row: row, name: rowName(row) };
                    });
                    new MutationObserver(function() {
                        kit.markDirty(entry.section);
                        if (window._markFormDirty) { window._markFormDirty(); }
                        kit.refresh();
                        removals();
                    }).observe(entry.element, { childList: true, subtree: linkList });
                };
                // A list a Vue island draws (data-island, Tickets > Ticket presets) is counted once
                // it has drawn its rows: drawn late, they read as a change nobody made, and a row
                // removed later was never in the snapshot to be announced.
                if (entry.element.hasAttribute('data-island') && ! entry.element.dataset.mounted) {
                    entry.element.addEventListener('island:mounted', watch, { once: true });
                } else {
                    watch();
                }
            });
            kit.arm();
        }, 600);
    });

    // The note under the address: emptied before either address button does its work.
    document.addEventListener('click', function(event) {
        var note = byId('address_note');
        if (note && event.target.closest && event.target.closest('#view_map_button, #validate_button, #accept_button')) {
            note.textContent = '';
        }
    }, true);

    // The public address under the title.
    var copyLink = byId('copy-schedule-link-btn');
    if (copyLink) {
        copyLink.addEventListener('click', function() {
            navigator.clipboard.writeText(copyLink.getAttribute('data-copy-text')).then(function() {
                showCopied(copyLink, function() { copyLink.textContent = copyLink.getAttribute('data-copied'); });
            }).catch(function() {});
        });
    }
}
