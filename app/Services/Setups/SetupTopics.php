<?php

namespace App\Services\Setups;

use App\Models\Setting;
use App\Models\SetupRequest;
use App\Models\SetupTopic;
use Illuminate\Database\Eloquent\Builder;

/**
 * What people ask for and the app does not do, by the fixed topics of SetupKeys::TOPICS: counted once
 * a request, with who wants a mail when one is built. The model picks a topic and never writes one.
 */
final class SetupTopics
{
    /** What the operator has said of a topic (/admin/setups): {topic: {state, link}}. */
    public const SETTING = 'describe_topics';

    /** `open` is one nobody has decided on yet. Only `built` lets the third mail go (TellTopicIsBuilt). */
    public const STATES = ['open', 'planned', 'built', 'not_for_us'];

    /** Writes down what a request asked for. Again is fine: it adds what is new and removes nothing. */
    public static function note(SetupRequest $request): void
    {
        foreach (self::of($request) as $topic) {
            SetupTopic::firstOrCreate(
                ['setup_request_id' => $request->id, 'topic' => $topic],
                ['created_at' => $request->created_at],
            );
        }
    }

    /** The tick beside a topic on the request's page. Only the account that owns it may set it. */
    public static function wantMail(SetupRequest $request, string $topic, bool $wants): void
    {
        self::note($request);

        SetupTopic::where('setup_request_id', $request->id)->where('topic', $topic)->whereNull('told_at')
            ->update(['wants_mail' => $wants, 'user_id' => $wants ? $request->user_id : null]);
    }

    /** @return list<string> */
    public static function wantedBy(SetupRequest $request): array
    {
        return self::of($request) === [] ? [] : SetupTopic::where('setup_request_id', $request->id)->where('wants_mail', true)->pluck('topic')->all();
    }

    /** Who still waits for the mail about it. */
    public static function waitingFor(string $topic): Builder
    {
        return SetupTopic::where('topic', $topic)->where('wants_mail', true)->whereNull('told_at')->whereNotNull('user_id');
    }

    /** @return array{state: string, link: string} */
    public static function decided(string $topic): array
    {
        $said = self::decisions()[$topic] ?? [];

        return ['state' => in_array($said['state'] ?? null, self::STATES, true) ? $said['state'] : 'open', 'link' => (string) ($said['link'] ?? '')];
    }

    public static function decide(string $topic, string $state, string $link): void
    {
        Setting::set(self::SETTING, json_encode([$topic => ['state' => $state, 'link' => $link]] + self::decisions(), JSON_UNESCAPED_SLASHES));
    }

    /** The page the mail about it leads to, or null while it is not built. */
    public static function builtLink(string $topic): ?string
    {
        $said = self::decided($topic);

        return $said['state'] === 'built' && $said['link'] !== '' ? $said['link'] : null;
    }

    /** @return array<string, array{state?: string, link?: string}> */
    private static function decisions(): array
    {
        return (array) json_decode((string) Setting::get(self::SETTING), true);
    }

    /** @return list<string> */
    private static function of(SetupRequest $request): array
    {
        return array_values(array_intersect(array_unique($request->result['topics'] ?? []), SetupKeys::TOPICS));
    }
}
