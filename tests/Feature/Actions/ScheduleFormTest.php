<?php

namespace Tests\Feature\Actions;

use App\Actions\Schedules\ScheduleForm;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * ScheduleForm reads a posted schedule form the way the request read it (docs/REFACTOR_PLAN.md
 * S2.3(b)): UpdateSchedule's steps were written against the request, and every rule there turns
 * on whether a field was posted at all, so each reader is held to the request's own answer for
 * the same post.
 */
class ScheduleFormTest extends TestCase
{
    private function pair(array $post, array $query = [], array $files = []): array
    {
        $request = Request::create('/x/update?'.http_build_query($query), 'PUT', $post, [], $files);

        return [$request, new ScheduleForm($request->input(), $request->allFiles())];
    }

    public function test_every_reader_answers_as_the_request_does(): void
    {
        $logo = UploadedFile::fake()->image('logo.png');
        [$request, $form] = $this->pair([
            'name' => 'Snap',
            'blank' => '',
            'spaces' => '   ',
            'zero' => '0',
            'off' => 'off',
            'yes' => 'yes',
            'nested' => ['a' => '1', 'b' => ['c' => 'deep']],
            'list' => ['x', '', 'y'],
            'profile_image' => '',
            'email_settings' => ['host' => 'smtp.example.org', 'password' => '••••••••••'],
        ], ['month' => '7'], ['profile_image' => $logo, 'header_image' => [$logo]]);

        $keys = ['name', 'blank', 'spaces', 'zero', 'off', 'yes', 'nested', 'nested.a', 'nested.b.c', 'list', 'list.1',
            'profile_image', 'header_image', 'email_settings', 'email_settings.password', 'month', 'missing', 'missing.deep'];

        foreach ($keys as $key) {
            $this->assertSame($request->has($key), $form->has($key), "has({$key})");
            $this->assertSame($request->filled($key), $form->filled($key), "filled({$key})");
            $this->assertSame($request->boolean($key), $form->boolean($key), "boolean({$key})");
            $this->assertSame($request->missing($key), $form->missing($key), "missing({$key})");
            $this->assertEquals($request->input($key), $form->input($key), "input({$key})");
            $this->assertEquals($request->input($key, 'fallback'), $form->input($key, 'fallback'), "input({$key}, default)");
            $this->assertSame($request->hasFile($key), $form->hasFile($key), "hasFile({$key})");
            $this->assertEquals($request->file($key), $form->file($key), "file({$key})");
        }

        foreach (['name', 'blank', 'zero', 'missing', 'profile_image', 'month'] as $key) {
            $this->assertEquals($request->{$key}, $form->{$key}, "->{$key}");
        }

        $this->assertEquals($request->all(), $form->all());
        $this->assertEquals($request->input(), $form->input());
        $this->assertEquals($request->except(['name', 'nested.a', 'type']), $form->except(['name', 'nested.a', 'type']));
        $this->assertEquals($request->only(['name', 'nested.b']), $form->only(['name', 'nested.b']));
        $this->assertEquals($request->all(['name', 'list']), $form->all(['name', 'list']));
    }

    public function test_a_post_with_no_files_reads_alike(): void
    {
        [$request, $form] = $this->pair(['groups_submitted' => '1', 'groups' => []]);

        $this->assertSame($request->has('groups'), $form->has('groups'));
        $this->assertSame($request->boolean('groups_submitted'), $form->boolean('groups_submitted'));
        $this->assertEquals($request->all(), $form->all());
        $this->assertFalse($form->hasFile('profile_image'));
    }
}
