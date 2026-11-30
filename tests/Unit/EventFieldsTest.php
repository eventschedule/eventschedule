<?php

namespace Tests\Unit;

use App\Actions\Events\Save\EventFields;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * App\Actions\Events\Save\EventFields stands where the Request stood in the event save, so it is
 * asked every question the save asks a Request, of the same requests, before and after the same
 * changes, and must answer each the same way. The shapes are the doors': a form post with a query
 * string, a JSON post, the GET requests the importers build (`new Request($data)`), and a request
 * built empty and merged into (the feeds).
 */
class EventFieldsTest extends TestCase
{
    private const KEYS = [
        'name', 'slug', 'tickets', 'tickets.0.type', 'tickets.1', 'flags', 'empty', 'spaces', 'zero', 'no', 'yes',
        'only_in_query', 'both', 'flyer_image', 'poster', 'docs', 'logos', 'logos.0', 'subdomain', 'hash', 'missing', 'nulled',
    ];

    public static function requests(): array
    {
        $data = [
            'name' => 'Night', 'tickets' => [['type' => 'Entry', 'price' => 5], ['type' => 'Late']], 'flags' => ['a' => 1],
            'empty' => '', 'spaces' => '   ', 'zero' => '0', 'no' => 'off', 'yes' => 'on', 'both' => 'body', 'nulled' => null,
            'logos' => [], 'poster' => 'kept',
        ];

        return [
            'form post' => [fn () => self::withRoute(Request::create('/x?only_in_query=q&both=query', 'POST', $data, [], [
                'flyer_image' => UploadedFile::fake()->image('a.png'), 'logos' => [UploadedFile::fake()->image('b.png')],
                // A value sent under a file's name keeps its place; nested rows of files are not a file.
                'poster' => UploadedFile::fake()->image('c.png'), 'docs' => [['x' => UploadedFile::fake()->image('d.png')]],
            ]))],
            'json post' => [fn () => self::jsonRequest($data)],
            'importer GET' => [fn () => new Request($data)],
            'feed, merged into' => [fn () => (new Request)->merge($data)],
        ];
    }

    private static function withRoute(Request $request): Request
    {
        $route = (new Route('POST', '/{subdomain}/event/{hash}', []))->bind(Request::create('/venue/event/abc', 'POST'));
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    private static function jsonRequest(array $data): Request
    {
        $base = Request::create('/x?only_in_query=q&both=query', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));

        return Request::createFromBase($base);
    }

    /** @return array<string, mixed> every answer the save reads */
    private function answers($r): array
    {
        $out = ['input()' => $r->input(), 'all()' => $r->all(), 'all(keys)' => $r->all(['name', 'tickets.0'])];
        foreach (self::KEYS as $key) {
            $out[$key] = [
                'input' => $r->input($key), 'default' => $r->input($key, 'D'), 'has' => $r->has($key), 'filled' => $r->filled($key),
                'boolean' => $r->boolean($key), 'magic' => $r->{$key}, 'isset' => isset($r->{$key}),
                'file' => $r->file($key), 'hasFile' => $r->hasFile($key),
            ];
        }
        $out['has many'] = $r->has(['name', 'missing']);
        $out['except'] = $r->except(['name', 'tickets.0']);

        return $out;
    }

    #[DataProvider('requests')]
    public function test_it_answers_as_the_request_did(\Closure $make): void
    {
        $request = $make();

        $this->assertEquals($this->answers($request), $this->answers(EventFields::fromRequest($request)));
    }

    #[DataProvider('requests')]
    public function test_it_answers_as_the_request_did_after_the_saves_changes(\Closure $make): void
    {
        $request = $make();
        $fields = EventFields::fromRequest($request);

        foreach ([$request, $fields] as $r) {
            $r->merge(['custom_fields' => ['a' => ['name' => 'Size']], 'flags.b' => 2, 'both' => 'merged', 'venue_submitted' => 1]);
        }
        $request->request->remove('both');
        $fields->removeFromBody('both');
        $request->request->remove('name');
        $fields->removeFromBody('name');
        $request->query->remove('only_in_query');
        $fields->removeFromQuery('only_in_query');
        $request->files->remove('flyer_image');
        $fields->removeFile('flyer_image');
        foreach (['tickets', 'empty'] as $key) {
            $request->request->remove($key);
            $request->query->remove($key);
            if ($request->isJson()) {
                $request->json()->remove($key);
            }
            $fields->removeFromBody($key);
            $fields->removeFromQuery($key);
            if ($fields->isJson()) {
                $fields->removeFromJson($key);
            }
        }
        $request->json()->remove('zero');
        $fields->removeFromJson('zero');

        $this->assertEquals($this->answers($request), $this->answers($fields));
        $this->assertSame($request->isJson(), $fields->isJson());
    }
}
