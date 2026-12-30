<?php

namespace Tests\Feature\RouteAccess;

use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Models\NewsletterSegment;
use App\Models\NewsletterTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** Who writes and sends a schedule's newsletters, keeps its lists of addresses, and reads who opened what. */
class NewsletterRoutesTest extends RouteAccessTestCase
{
    protected function settings(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'install@people.dev', 'queue.default' => 'database']);
    }

    protected function furnish(World $world): void
    {
        foreach ([$world->role, $world->curator, $world->talent] as $role) {
            $role->fresh()->forceFill(['email_settings' => ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'hall@people.dev', 'from_name' => 'Hall']])->save();
        }

        $world->list = $list = NewsletterSegment::create(['role_id' => $world->role->id, 'name' => $world->secret('list'), 'type' => 'manual']);
        $world->reader = $list->segmentUsers()->create(['email' => $world->secret('reader').'@people.dev', 'name' => $world->secret('reader')]);
        $world->empty = NewsletterSegment::create(['role_id' => $world->role->id, 'name' => $world->secret('spare'), 'type' => 'manual']);

        $letter = fn (string $what, array $more = []): Newsletter => Newsletter::create($more + [
            'role_id' => $world->role->id, 'user_id' => $world->owner->id, 'type' => 'schedule', 'subject' => $world->secret($what), 'status' => 'draft',
            'template' => 'modern', 'segment_ids' => [$list->id], 'blocks' => [['id' => 'one', 'type' => 'text', 'data' => ['content' => $world->secret($what)]]],
        ]);
        $world->letter = $letter('draft');
        $world->planned = $letter('planned', ['status' => 'scheduled', 'scheduled_at' => now()->addDay()]);
        $world->sent = $letter('sent', ['status' => 'sent', 'sent_at' => now()->subDay(), 'sent_count' => 1]);
        NewsletterRecipient::create(['newsletter_id' => $world->sent->id, 'email' => $world->secret('opener').'@people.dev', 'name' => $world->secret('opener'), 'token' => str_repeat($world->name[0], 40), 'status' => 'sent', 'sent_at' => now(), 'opened_at' => now(), 'open_count' => 1]);

        $test = NewsletterAbTest::create(['role_id' => $world->role->id, 'name' => 'Test', 'test_field' => 'subject', 'sample_percentage' => 50, 'winner_criteria' => 'open_rate', 'winner_wait_hours' => 1, 'status' => 'pending']);
        $world->variant = $letter('variant', ['ab_test_id' => $test->id, 'ab_variant' => 'A']);
        $letter('other-variant', ['ab_test_id' => $test->id, 'ab_variant' => 'B']);
        foreach (range(1, 6) as $i) {
            $list->segmentUsers()->create(['email' => "more{$i}-".$world->secret('reader').'@people.dev', 'name' => 'More']);
        }

        $world->template = NewsletterTemplate::create(['role_id' => $world->role->id, 'user_id' => $world->owner->id, 'name' => $world->secret('template'), 'template' => 'modern', 'blocks' => $world->letter->blocks]);
    }

    public static function asks(): array
    {
        $of = fn (World $at): array => ['role_id' => $at->hash('role')];
        $here = fn (array $with = [], array $more = []) => fn (World $at) => ['with' => $of($at) + $with] + $more;
        $page = fn (string $secret) => fn (World $at) => ['with' => $of($at), 'gives' => $at->secret($secret)];
        // One of its rows, asked for through the schedule named in the query.
        $row = fn (string $what, array $with = [], array $more = []) => fn (World $at, World $its) => ['to' => ['hash' => $its->hash($what)], 'with' => $of($at) + $with] + $more;
        $see = fn (string $what, string $secret) => fn (World $at, World $its) => ['to' => ['hash' => $its->hash($what)], 'with' => $of($at), 'gives' => $its->secret($secret)];
        $reader = fn (array $with = []) => fn (World $at, World $its) => ['to' => ['hash' => $its->hash('list'), 'userHash' => $its->hash('reader')], 'with' => $of($at) + $with];
        $written = ['subject' => 'News', 'template' => 'modern', 'blocks' => json_encode([['id' => 'one', 'type' => 'text', 'data' => ['content' => 'Words']]])];

        return [
            'GET /newsletters' => $page('sent'),
            'GET /newsletters/create' => $page('list'),
            'GET /newsletters/events' => fn (World $at) => ['with' => $of($at), 'gives' => ucfirst($at->name).' night'],
            // Another's list named among one's own is left out of the count.
            'GET /newsletters/audience' => fn (World $at, World $its) => ['with' => $of($at) + ['segment_ids' => [$its->list->id]], 'gives' => $its->secret('list'), 'ignores' => true],
            'GET /newsletters/{hash}/edit' => $see('letter', 'draft'),
            'GET /newsletters/{hash}/stats' => $see('sent', 'opener'),
            'POST /newsletters' => $here($written),
            'POST /newsletters/preview-draft' => $here($written, ['gives' => 'Words']),
            'POST /newsletters/upload-image' => $here([], ['files' => ['image' => UploadedFile::fake()->image('a.png', 40, 40)]]),
            'PUT /newsletters/{hash}' => $row('letter', $written),
            'DELETE /newsletters/{hash}' => $row('letter'),
            'POST /newsletters/{hash}/clone' => $row('letter'),
            'POST /newsletters/{hash}/preview' => $see('letter', 'draft'),
            'POST /newsletters/{hash}/save-as-template' => $row('letter', ['template_name' => 'Kept']),

            'POST /newsletters/{hash}/send' => $row('letter'),
            'POST /newsletters/{hash}/schedule' => $row('letter', ['scheduled_at' => now()->addDays(3)->format('Y-m-d H:i')]),
            'POST /newsletters/{hash}/cancel' => $row('planned'),
            'POST /newsletters/{hash}/test-send' => $row('letter'),
            'POST /newsletters/{hash}/ab-test' => $row('letter', ['test_field' => 'subject', 'sample_percentage' => 20, 'winner_criteria' => 'open_rate', 'winner_wait_hours' => 4]),
            'POST /newsletters/{hash}/ab-send' => $row('variant'),
            'POST /newsletters/request-mail-access' => fn () => [
                'may' => ['owner', 'admin'], 'not' => ['guest', 'stranger'],
                'first' => fn () => DB::table('users')->update(['mail_disabled_at' => now()->subWeek()]),
            ],

            'GET /newsletter-segments' => $page('list'),
            'POST /newsletter-segments' => $here(['name' => 'New', 'type' => 'manual', 'emails' => 'new@people.dev']),
            'GET /newsletter-segments/{hash}/edit' => $see('list', 'reader'),
            'PUT /newsletter-segments/{hash}' => $row('list', ['name' => 'Renamed']),
            'DELETE /newsletter-segments/{hash}' => $row('empty'),
            'POST /newsletter-segments/{hash}/users' => $row('list', ['email' => 'new@people.dev', 'name' => 'New']),
            'PUT /newsletter-segments/{hash}/users/{userHash}' => $reader(['email' => 'moved@people.dev', 'name' => 'Moved']),
            'DELETE /newsletter-segments/{hash}/users/{userHash}' => $reader(),
            'GET /newsletter-import' => $page('list'),
            'POST /newsletter-import' => fn (World $at, World $its) => ['with' => $of($at) + ['segment_target' => 'existing', 'segment_id' => $its->hash('list'), 'entries' => [['email' => 'new@people.dev', 'name' => 'New']]]],

            'GET /newsletter-templates' => $page('template'),
            'GET /newsletter-templates/create' => fn (World $at) => ['with' => $of($at), 'gives' => ucfirst($at->name).' night'],
            'GET /newsletter-templates/{hash}/edit' => $see('template', 'template'),
            'POST /newsletter-templates' => $here(['name' => 'New'] + $written),
            'PUT /newsletter-templates/{hash}' => $row('template', ['name' => 'Renamed'] + $written),
            'DELETE /newsletter-templates/{hash}' => $row('template'),
            'POST /newsletter-templates/{hash}/preview' => $see('template', 'draft'),
        ];
    }
}
