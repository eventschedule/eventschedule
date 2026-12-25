// The row of an address just added to one of the schedule form's lists of links, drawn as the page draws a saved one
// (role/edit.blade.php), so that every button on it is heard by the same listeners.

import { setup, guestUrl } from './link-list.js';

// Helper: create a generic link icon SVG element
function createLinkIcon() {
    var div = document.createElement('div');
    div.innerHTML = '<svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" /></svg>';
    return div.firstChild;
}

// Helper: create an <li> for a YouTube link
export function createYoutubeLi(link) {
    var li = document.createElement('li');
    li.className = 'p-4 bg-white dark:bg-gray-800';
    li.setAttribute('data-link-url', link.url);

    var row = document.createElement('div');
    row.className = 'flex items-start gap-4';

    var iconWrap = document.createElement('div');
    iconWrap.className = 'flex-shrink-0 text-gray-500 dark:text-gray-400 pt-1';
    iconWrap.appendChild(createLinkIcon());

    var content = document.createElement('div');
    content.className = 'flex-1 min-w-0';
    var a = document.createElement('a');
    a.href = link.url;
    a.target = '_blank';
    a.className = 'block';
    var h4 = document.createElement('h4');
    h4.className = 'text-sm font-semibold break-words line-clamp-2 text-gray-900 dark:text-gray-100';
    h4.textContent = link.name || link.url;
    a.appendChild(h4);
    if (link.thumbnail_url) {
        var img = document.createElement('img');
        img.src = link.thumbnail_url;
        img.className = 'mt-2 rounded';
        a.appendChild(img);
    }
    content.appendChild(a);

    var removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm';
    removeBtn.setAttribute('data-link-type', 'youtube_links');
    removeBtn.setAttribute('data-link-url', link.url);
    removeBtn.textContent = setup.t.remove;

    row.appendChild(iconWrap);
    row.appendChild(content);
    row.appendChild(removeBtn);
    li.appendChild(row);
    return li;
}

// Helper: create an <li> for a social/payment link
export function createTextLinkLi(link, linkType) {
    var li = document.createElement('li');
    li.className = 'p-4 bg-white dark:bg-gray-800';
    li.setAttribute('data-link-url', link.url);

    var row = document.createElement('div');
    row.className = 'flex items-center gap-4';

    var iconWrap = document.createElement('div');
    iconWrap.className = 'flex-shrink-0 text-gray-500 dark:text-gray-400';
    iconWrap.appendChild(createLinkIcon());

    var content = document.createElement('div');
    content.className = 'flex-1 min-w-0';
    var a = document.createElement('a');
    a.href = link.url;
    a.target = '_blank';
    a.className = 'block';
    var h4 = document.createElement('h4');
    h4.className = 'text-sm font-semibold text-gray-900 dark:text-gray-100';
    h4.textContent = link.brand || link.url;
    a.appendChild(h4);
    var p = document.createElement('p');
    p.className = 'text-sm text-gray-500 dark:text-gray-400 truncate';
    p.textContent = link.clean_url || link.url;
    a.appendChild(p);
    content.appendChild(a);

    if (linkType === 'social_links') {
        var hiddenNote = document.createElement('p');
        hiddenNote.className = 'link-hidden-note text-xs text-gray-500 dark:text-gray-400 mt-1';
        hiddenNote.textContent = setup.t.link_hidden_from_page;
        hiddenNote.hidden = true;
        content.appendChild(hiddenNote);
    }

    // Short-link row, matching the Blade markup above so the shared handlers and
    // renderSlugRow() work on a link added without a page reload.
    var platform = link.platform || '';
    if (linkType === 'social_links') {
        li.setAttribute('data-asked-platform', link.asked_platform || '');
    }
    if (linkType === 'social_links' && guestUrl) {
        var host = guestUrl.replace(/^https?:\/\//, '');
        // auto_slug is the server's own answer for this URL, computed against everything
        // already taken on the schedule - the same call Role::shortLinkSlugs() makes - so a
        // row added here reads exactly like one rendered by Blade.
        var liveSlug = link.auto_slug || '';
        var suggestion = liveSlug || link.suggested_slug || '';

        li.setAttribute('data-link-custom', '');
        li.setAttribute('data-link-auto', liveSlug);
        li.setAttribute('data-link-platform', platform);
        li.setAttribute('data-link-suggestion', suggestion);

        var display = document.createElement('div');
        display.className = 'link-slug-display flex flex-wrap items-center gap-1.5 mt-1';
        if (!suggestion) display.style.display = 'none';

        var slugText = document.createElement('p');
        slugText.className = 'link-slug-url text-xs truncate ' + (liveSlug
            ? 'text-gray-400 dark:text-gray-500'
            : 'text-gray-300 dark:text-gray-600 italic');
        slugText.setAttribute('dir', 'ltr');
        slugText.textContent = host + '/' + suggestion;
        display.appendChild(slugText);

        var copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'link-slug-copy flex-shrink-0 text-gray-400 dark:text-gray-500 hover:text-[var(--brand-blue)] transition-colors';
        copyBtn.setAttribute('data-url', guestUrl + '/' + liveSlug);
        copyBtn.setAttribute('data-action', 'copy-vanity-url');
        copyBtn.title = setup.t.copy;
        copyBtn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9.75a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" /></svg>';
        if (!liveSlug) copyBtn.style.display = 'none';
        display.appendChild(copyBtn);

        var toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'btn-edit-link-slug link-slug-toggle flex-shrink-0 text-xs text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] transition-colors';
        toggleBtn.textContent = liveSlug ? setup.t.edit : setup.t.add;
        display.appendChild(toggleBtn);

        var clicks = document.createElement('span');
        clicks.className = 'link-slug-clicks text-xs text-gray-400 dark:text-gray-500';
        clicks.style.display = 'none';
        display.appendChild(clicks);

        content.appendChild(display);

        var editor = document.createElement('div');
        editor.className = 'link-slug-editor mt-2';
        editor.style.display = 'none';
        var editorRow = document.createElement('div');
        editorRow.className = 'flex flex-wrap items-center gap-2';
        // Address group is LTR; the buttons stay in page direction.
        var urlGroup = document.createElement('div');
        urlGroup.className = 'flex items-center gap-1 min-w-0';
        urlGroup.setAttribute('dir', 'ltr');
        var prefix = document.createElement('span');
        prefix.className = 'text-xs text-gray-500 dark:text-gray-400 truncate';
        prefix.textContent = host + '/';
        urlGroup.appendChild(prefix);
        editorRow.appendChild(urlGroup);
        var slugInput = document.createElement('input');
        slugInput.type = 'text';
        slugInput.className = 'link-slug-input w-32 flex-shrink-0 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 text-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]';
        slugInput.maxLength = setup.linkSlugMax;
        slugInput.placeholder = suggestion;
        slugInput.spellcheck = false;
        slugInput.setAttribute('autocapitalize', 'off');
        urlGroup.appendChild(slugInput);
        var cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'btn-cancel-link-slug flex-shrink-0 text-xs text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200';
        cancelBtn.textContent = setup.t.cancel;
        editorRow.appendChild(cancelBtn);
        var saveSlugBtn = document.createElement('button');
        saveSlugBtn.type = 'button';
        saveSlugBtn.className = 'btn-save-link-slug flex-shrink-0 text-xs font-semibold text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]';
        saveSlugBtn.textContent = setup.t.save;
        editorRow.appendChild(saveSlugBtn);
        editor.appendChild(editorRow);
        var help = document.createElement('p');
        help.className = 'link-slug-help text-xs text-gray-500 dark:text-gray-400 mt-1';
        help.textContent = setup.t.short_link_help;
        editor.appendChild(help);
        var errorEl = document.createElement('p');
        errorEl.className = 'link-slug-error text-xs text-red-600 dark:text-red-400 mt-1';
        errorEl.style.display = 'none';
        editor.appendChild(errorEl);
        content.appendChild(editor);
    }

    var removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'btn-remove-link flex-shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 text-sm';
    removeBtn.setAttribute('data-link-type', linkType);
    removeBtn.setAttribute('data-link-url', link.url);
    removeBtn.textContent = setup.t.remove;

    row.appendChild(iconWrap);
    row.appendChild(content);
    if (linkType === 'social_links') {
        li.setAttribute('data-link-hidden', '');
        var actions = document.createElement('div');
        actions.className = 'flex flex-shrink-0 flex-wrap items-center justify-end gap-x-4 gap-y-1';
        var shownBtn = document.createElement('button');
        shownBtn.type = 'button';
        shownBtn.className = 'btn-toggle-link-shown text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] transition-colors';
        shownBtn.textContent = setup.t.link_hide_from_page;
        removeBtn.classList.remove('flex-shrink-0');
        actions.appendChild(shownBtn);
        actions.appendChild(removeBtn);
        row.appendChild(actions);
    } else {
        row.appendChild(removeBtn);
    }
    li.appendChild(row);
    return li;
}
