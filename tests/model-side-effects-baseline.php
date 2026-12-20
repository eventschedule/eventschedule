<?php

/*
 * Models that send mail, call out over HTTP, notify or dispatch a job from inside a method, with how
 * many such calls each had when the A7 ratchet began. A listed count may only fall, and when it
 * falls the entry is lowered in the same change; see tests/Unit/ModelSideEffectsTest.php. The side
 * effect moves to the Action that caused it.
 *
 * Seeded 2026-12-20 on main at a5b0ee60c (docs/REFACTOR_PLAN.md, A7; lane Q). Never raise a number or
 * add an entry without a comment on its line saying why. ARCH_BASELINE_WRITE=1 only ever lowers
 * numbers and drops entries at zero.
 */

return [
    'app/Models/GalleryImage.php' => 1,
    'app/Models/Role.php' => 1,
    'app/Models/Sale.php' => 1,
    'app/Models/SupportConversation.php' => 1,
    'app/Models/User.php' => 2,
];
