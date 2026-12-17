<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * What the schedule form's lists of other schedules and of places to import from start from
 * (resources/js/pages/role-edit/import-lists.js): a curator's event sources, the approved schedules
 * under Engagement > Requests (both found through the schedule search), and the import addresses and
 * cities under Integrations > Auto import with their Test button. A schedule not saved yet has no
 * address to test from, so its test address is null and the button says to save first.
 */
final class ImportListsEditor
{
    public function __construct(private Role $role) {}

    /**
     * The island's `importSetup`. The *Html words are escaped here, as the page printed them into the
     * script before, because the module writes them into markup.
     *
     * @return array<string, mixed>
     */
    public function setup(): array
    {
        return [
            'roleExists' => $this->role->exists,
            'testImportUrl' => $this->role->exists ? route('role.test_import', ['subdomain' => $this->role->subdomain]) : null,
            'csrfToken' => csrf_token(),
            // The schedule itself is never offered as one of its own sources or approved schedules.
            'currentSubdomain' => $this->role->subdomain ?? '',
            'searchSubdomainsUrl' => route('role.search-subdomains'),
            'importTestResultsHtml' => e(__('messages.import_test_results')),
            'consoleOutputHtml' => e(__('messages.console_output')),
            'closeHtml' => e(__('messages.close')),
            'urlHtml' => e(__('messages.url')),
            'cityHtml' => e(__('messages.city')),
            'placeholderCityHtml' => e(__('messages.placeholder_city')),
            'removeHtml' => e(__('messages.remove')),
            'searchSchedulesAutocompleteHtml' => e(__('messages.search_schedules_autocomplete')),
            't' => [
                'please_enter_urls_or_cities_u' => __('messages.please_enter_urls_or_cities'),
                'testing_u' => __('messages.testing'),
                'import_test_error' => __('messages.import_test_error'),
                'save_role_first_to_test_import_u' => __('messages.save_role_first_to_test_import'),
            ],
        ];
    }
}
