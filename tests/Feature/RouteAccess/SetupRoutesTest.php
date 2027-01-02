<?php

namespace Tests\Feature\RouteAccess;

use App\Models\SetupRequest;
use App\Services\Setups\SetupFile;
use App\Services\Setups\SetupGround;
use App\Services\Setups\SetupUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\Support\RouteAccess\World;

/**
 * The page of a request sent from "Describe it": whoever has its address may look, and nobody else can
 * tell that there is one. What each does once it is opened is SetupConfirmTest's.
 */
class SetupRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $world->asked = SetupRequest::create([
            'secret' => str_repeat($world->name[0], 40),
            'email' => "asks-of-{$world->name}@people.dev",
            'words' => $world->secret('words').' every Friday',
            'language_code' => 'en',
            'door' => 'words',
            'status' => SetupRequest::SENT,
            'pictures' => SetupUploads::keep([UploadedFile::fake()->image('logo.png', 80, 80)]),
        ]);
    }

    public static function asks(): array
    {
        $ask = fn (array $more = []) => fn (World $at, World $its) => [
            'to' => ['secret' => $its->asked->secret],
            'wrong' => ['made up' => ['to' => ['secret' => str_repeat('x', 40)]]],
        ] + $more;

        // One that is ready, and belongs to the account its address was confirmed by.
        $plain = SetupFile::from(['type' => 'talent', 'name' => 'As it is', 'language' => 'en'], new SetupGround('en', 'UTC'))->toArray();
        $theirs = fn (array $with, array $result = []) => fn (World $at, World $its) => [
            'to' => ['secret' => $its->asked->secret], 'with' => $with, 'on' => 'hosted',
            'first' => fn () => $its->role->fresh()->forceFill(['email' => $its->owner->email])->saveQuietly() && $its->asked->fresh()->forceFill([
                'status' => SetupRequest::READY, 'confirmed_at' => now(), 'email' => $its->owner->email, 'user_id' => $its->owner->id,
                'role_id' => $its->role->id, 'setup_hash' => 'made', 'setup' => $plain, 'result' => $result + ['topics' => ['till']], 'finished_at' => now(), 'live_at' => null,
            ])->save(),
        ];

        return [
            'POST /setup/{secret}/live' => $theirs([]),
            'POST /setup/{secret}/change' => $theirs(['change' => 'Make it blue']),
            'POST /setup/{secret}/undo' => $theirs([], ['undo' => ['setup' => ['name' => 'As it was'] + $plain, 'words' => 0, 'said' => []]]),
            'POST /setup/{secret}/tell' => $theirs(['topic' => 'till', 'wants' => 1]),
            'GET /setup/{secret}/now' => fn (World $at, World $its) => $ask([
                'on' => 'hosted', 'gives' => '"state"',
                'first' => fn () => $its->asked->fresh()->forceFill(['status' => SetupRequest::WORKING, 'confirmed_at' => now(), 'email' => $its->owner->email])->save(),
            ])($at, $its),
            'GET /setup/{secret}' => $ask(['gives' => 'words-of-alder', 'on' => 'hosted']),
            'GET /setup/{secret}/picture/{picture}' => fn (World $at, World $its) => [
                'to' => ['secret' => $its->asked->secret, 'picture' => 'p1'],
                'wrong' => ['made up' => ['to' => ['secret' => str_repeat('x', 40)]], 'no such picture' => ['to' => ['picture' => 'p2']]],
                'gives' => 'PNG', 'on' => 'hosted',
            ],
            'POST /setup/{secret}/again' => $ask(['on' => 'hosted']),
            'POST /setup/{secret}/confirm' => fn (World $at, World $its) => $ask([
                'on' => 'hosted', 'with' => ['code' => '123456'],
                'first' => fn () => Cache::put('guest_code:'.hash('sha256', $its->asked->email), '123456', 600),
            ])($at, $its),
            'GET /setup/{secret}/sign-in' => $ask(['on' => 'hosted', 'gives' => '/setup/aaaa']),
        ];
    }
}
