// The links of the schedule form's Page content tab (role/edit.blade.php): the social links with their short links, and
// the videos. An address is looked up in the Add Link dialog and joins its list; the lists are two hidden JSON
// fields, and only the form's own Save keeps them.
//
// What is where: link-list.js holds the lists and what follows a change of one, link-rows.js draws the row of an
// address just added, link-dialog.js is the dialog, and link-slugs.js edits a link's short link. What they start from
// is App\View\Schedules\LinksEditor's (`linksSetup` in the island). The entry calls init() where the code stood, in the
// handler that wires the form; nothing runs when the module is loaded.

import { start, initRows } from './link-list.js';
import { init as initDialog } from './link-dialog.js';
import { init as initSlugs } from './link-slugs.js';

export function init(config) {
    var addLinkModal = document.getElementById('add_link_modal');
    if (addLinkModal) {
        start(config);
        initDialog(addLinkModal);
        initSlugs();
        initRows();
    }
}
