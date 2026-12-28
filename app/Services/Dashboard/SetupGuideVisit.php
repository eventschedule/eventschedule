<?php

namespace App\Services\Dashboard;

/**
 * The page the setup guide is asked about, and what the visitor's session says that bears on it,
 * as App\Support\CurrentSetupGuide read them. An empty one is no page at all: a command, or a
 * save that only needs to know what the guide says.
 */
final readonly class SetupGuideVisit
{
    public function __construct(
        /** the page's route */
        public ?string $routeName = null,
        /** the schedule its address is under */
        public ?string $subdomain = null,
        /** the tab of the schedule's page */
        public ?string $tab = null,
        /** one of the installation's own pages, by its address (/admin) */
        public bool $installationPage = false,
        /** they came to send an event to somebody else's schedule */
        public bool $hasPendingRequest = false,
        /** the schedule whose guide finished in this session */
        public int $finishedRoleId = 0,
        /** sent here by the wizard's save of a first schedule */
        public bool $fromWizard = false,
        /** ...by an import that added events */
        public bool $fromImport = false,
        /** ...by the save or the publish of an event that is on the page */
        public bool $fromEvent = false,
    ) {}

    /** An event save, a publish or an import redirected here: each flashes its own marker. */
    public function landed(): bool
    {
        return $this->fromImport || $this->fromEvent;
    }
}
