<?php

namespace App\Actions\Schedules\UpdateSchedule;

/** The glossary's own rows could not be written: the whole save is undone, and the form says so where the glossary is. */
final class GlossaryNotSaved extends \RuntimeException {}
