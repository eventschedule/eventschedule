<?php

namespace Tests\Feature\Characterization\Concerns;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * A golden master of what a platform admin report page hands its view (docs/REFACTOR_PLAN.md,
 * lane 14h: the pages' reads move to page view-models, and every figure, list and pager must stay
 * as it was).
 *
 * A page's view data is written as plain JSON: a model as its table, its row's name and its
 * attributes and loaded relations, a pager as its rows, total and links, a date as text. Every id
 * the fixture made is written as `table#n`, the row's place in its table by id, because the
 * database's counters differ from run to run (RefreshDatabase rolls back rows, not counters).
 * The record of each request is compared with a file in golden/; ADMIN_GOLDEN_WRITE=1 writes it
 * afresh: do that only for a change that is meant to change the page, and read the diff.
 */
trait AdminReportGolden
{
    /** @var array<string, array<int, string>> table => id => label */
    private array $goldenLabels = [];

    /** @var array<string, mixed> */
    private array $goldenRecord = [];

    /** Attributes that are random in a fixture (factories, secrets), never the page's own work. */
    private array $goldenVolatile = ['password', 'remember_token', 'secret', 'api_key', 'api_secret', 'two_factor_secret', 'two_factor_recovery_codes', 'unsubscribe_token'];

    /**
     * The attributes written for a row of these tables (every one for any other table): wide enough
     * to hold every column a page selects, so a select narrowed or widened by one still shows, without
     * writing two hundred columns of every schedule a page draws.
     *
     * @var array<string, array<int, string>>
     */
    private array $goldenSlim = [
        'roles' => ['id', 'subdomain', 'subdomain_before_delete', 'name', 'name_en', 'type', 'user_id', 'email', 'language_code', 'plan_type', 'plan_expires',
            'trial_ends_at', 'is_deleted', 'boost_credit', 'boost_max_budget', 'email_verified_at', 'phone_verified_at', 'translation_attempts',
            'last_translated_at', 'description', 'description_en', 'address1', 'address1_en', 'city', 'city_en', 'state', 'state_en', 'request_terms',
            'request_terms_en', 'federation_enabled', 'email_settings', 'pm_type', 'created_at'],
        'users' => ['id', 'name', 'email', 'is_admin', 'email_verified_at', 'blocked_at', 'created_at', 'signup_intent', 'utm_source', 'utm_medium',
            'utm_campaign', 'utm_content', 'utm_term', 'referrer_url', 'landing_page', 'google_oauth_id', 'admin_newsletter_unsubscribed_at',
            'schedule_form_viewed_at', 'event_form_viewed_at', 'schedules_count', 'events_count'],
        'events' => ['id', 'name', 'name_en', 'slug', 'description', 'description_en', 'translation_attempts', 'last_translated_at', 'is_private',
            'ticket_currency_code', 'creator_role_id', 'user_id', 'starts_at', 'created_at'],
        'boost_campaigns' => ['id', 'name', 'status', 'channel', 'event_id', 'role_id', 'user_id', 'user_budget', 'actual_spend', 'impressions', 'clicks',
            'billing_status', 'moderation_status', 'currency_code', 'boost_partner_id', 'created_at'],
    ];

    /** What an `id` or `*_id` key names, where the key alone says it. */
    private array $goldenKeyTables = [
        'role_id' => 'roles',
        'creator_role_id' => 'roles',
        'venue_id' => 'roles',
        'user_id' => 'users',
        'moderated_by' => 'users',
        'approved_by' => 'users',
        'payment_confirmed_by' => 'users',
        'stopped_by' => 'users',
        'event_id' => 'events',
        'boost_campaign_id' => 'boost_campaigns',
        'boost_partner_id' => 'boost_partners',
        'sale_id' => 'sales',
        'group_id' => 'groups',
    ];

    private function goldenAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Pat Platform',
            'email' => 'pat.platform@gmail.com',
            'is_admin' => true,
            'email_verified_at' => now(),
        ]);
    }

    /** The page as the platform admin sees it, after the password check the admin pages ask for. */
    private function goldenGet(User $admin, string $url): TestResponse
    {
        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($admin)
            ->get($url);

        return $response;
    }

    /** Names every row now in these tables by its place in the table. */
    private function goldenLabel(array $tables): void
    {
        foreach ($tables as $table) {
            $ids = DB::table($table)->orderBy('id')->pluck('id')->all();
            foreach (array_values($ids) as $i => $id) {
                $this->goldenLabels[$table][(int) $id] = $table.'#'.($i + 1);
            }
        }
    }

    /**
     * Records one response: its status, where it went, and every value its view was handed.
     *
     * @param  array<string, string>  $hints  view variable => the table a bare `id` inside it is of
     * @param  array<string, string>  $keyed  view variable => the table its own keys are ids of (a keyBy('id'))
     */
    private function goldenRecordResponse(string $case, TestResponse $response, array $hints = [], array $drop = [], array $keyed = []): void
    {
        $entry = ['status' => $response->getStatusCode()];
        if ($response->isRedirect()) {
            $entry['location'] = $response->headers->get('Location');
            $session = $response->baseResponse instanceof RedirectResponse ? $response->baseResponse->getSession() : null;
            if ($session) {
                $flash = [];
                // The session is saved before the response is handed back, and saving ages the
                // flash: what this request flashed is listed under `old` by then.
                foreach (array_unique([...$session->get('_flash.old', []), ...$session->get('_flash.new', [])]) as $key) {
                    $flash[$key] = $this->goldenPlain($session->get($key), $key, null);
                }
                ksort($flash);
                $entry['flash'] = $flash;
            }
        }
        $original = $response->original ?? null;
        if (is_object($original) && method_exists($original, 'getData')) {
            $entry['view'] = method_exists($original, 'name') ? $original->name() : null;
            $data = $original->getData();
            unset($data['errors']);
            foreach ($drop as $key) {
                unset($data[$key]);
            }
            ksort($data);
            $out = [];
            foreach ($data as $key => $value) {
                if (isset($keyed[$key])) {
                    $value = $this->goldenKeys($value, $keyed[$key]);
                }
                $out[$key] = $this->goldenPlain($value, $key, $hints[$key] ?? null);
            }
            $entry['data'] = $out;
        }
        $this->goldenRecord[$case] = $entry;
    }

    /** A list keyed by ids, as plain data keyed by the rows' names. */
    private function goldenKeys(mixed $value, string $table): array
    {
        $items = $value instanceof Collection ? $value->all() : (array) $value;
        $out = [];
        foreach ($items as $k => $v) {
            $out[$this->goldenId($k, $table)] = $v;
        }
        ksort($out);

        return $out;
    }

    private function goldenAssert(string $file): void
    {
        $path = __DIR__.'/../golden/'.$file;
        $json = json_encode($this->goldenRecord, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";

        if (getenv('ADMIN_GOLDEN_WRITE')) {
            file_put_contents($path, $json);
            $this->markTestIncomplete('wrote '.$file);
        }

        $this->assertFileExists($path, 'No golden record yet: run once with ADMIN_GOLDEN_WRITE=1 and read it.');
        $this->assertSame(file_get_contents($path), $json);
    }

    private function goldenPlain(mixed $value, string $key, ?string $table): mixed
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof Model) {
            return $this->goldenModel($value);
        }
        if ($value instanceof Paginator) {
            $out = [
                '@pager' => get_class($value),
                'items' => $this->goldenPlain(collect($value->items()), $key, $table),
                'perPage' => $value->perPage(),
                'currentPage' => $value->currentPage(),
                'next' => $value->nextPageUrl(),
                'pageName' => $value->getPageName(),
            ];
            if (method_exists($value, 'total')) {
                $out['total'] = $value->total();
                $out['page2'] = $value->url(2);
            }

            return $out;
        }
        if ($value instanceof Collection) {
            return ['@collection' => get_class($value), 'items' => $this->goldenPlain($value->all(), $key, $table)];
        }
        if ($value instanceof \Closure) {
            return '@closure';
        }
        if (is_object($value)) {
            $value = ['@object' => get_class($value)] + get_object_vars($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->goldenPlain($v, is_string($k) ? $k : $key, $table);
            }

            return $out;
        }

        return $this->goldenScalar($value, $key, $table);
    }

    private function goldenModel(Model $model): array
    {
        $table = $model->getTable();
        $attributes = $model->getAttributes();
        ksort($attributes);
        $out = ['@model' => $table];
        foreach ($attributes as $k => $v) {
            if (in_array($k, $this->goldenVolatile, true)) {
                continue;
            }
            // Only the table's own columns are left out: an aggregate a query adds (a count, a
            // sum) is the page's work and is always written.
            if (isset($this->goldenSlim[$table]) && ! in_array($k, $this->goldenSlim[$table], true) && in_array($k, $this->goldenColumns($table), true)) {
                continue;
            }
            $out[$k] = $k === 'id' ? $this->goldenId($v, $table) : $this->goldenScalar($v, $k, null);
        }
        $relations = $model->getRelations();
        ksort($relations);
        foreach ($relations as $name => $related) {
            $out['@'.$name] = $related === null ? null : $this->goldenPlain($related, $name, null);
        }

        return $out;
    }

    /** @var array<string, array<int, string>> */
    private array $goldenColumnCache = [];

    private function goldenColumns(string $table): array
    {
        return $this->goldenColumnCache[$table] ??= Schema::getColumnListing($table);
    }

    private function goldenScalar(mixed $value, string $key, ?string $table): mixed
    {
        if (is_string($value) && str_starts_with($value, 'eyJpdiI6')) {
            // Encrypted (Laravel's Crypt), with a random IV on every write.
            return '@encrypted';
        }
        $isInt = is_int($value) || (is_string($value) && $value !== '' && ctype_digit($value));
        if (! $isInt) {
            return $value;
        }
        if ($key === 'id' && $table) {
            return $this->goldenId($value, $table);
        }
        if (isset($this->goldenKeyTables[$key])) {
            return $this->goldenId($value, $this->goldenKeyTables[$key]);
        }

        return $value;
    }

    private function goldenId(mixed $value, string $table): string
    {
        if ($value === null) {
            return 'null';
        }

        return $this->goldenLabels[$table][(int) $value] ?? ($table.'#?'.((int) $value > 0 ? '' : (string) $value));
    }
}
