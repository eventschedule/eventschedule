<?php

namespace App\Actions\Schedules;

use Illuminate\Support\Arr;
use Illuminate\Support\Traits\InteractsWithData;
use SplFileInfo;

/**
 * What the schedule form posted, as values: its fields and its uploaded files, read the way the
 * request read them, because UpdateSchedule's steps were written against the request and every one
 * of its rules turns on whether a field was posted at all (absent is not empty).
 *
 * has(), filled(), boolean(), except() and the rest come from the same trait Laravel's Request uses
 * (InteractsWithData), over the same data: input() is the posted fields (the request's input source
 * and query string, without files), all() is those with the files merged in, exactly as
 * Illuminate\Http\Concerns\InteractsWithInput builds them. Nothing here knows which door posted it.
 */
final class ScheduleForm
{
    use InteractsWithData;

    /**
     * @param  array  $input  the posted fields, Request::input()
     * @param  array  $files  the uploaded files, Request::allFiles()
     */
    public function __construct(
        private array $input,
        private array $files = [],
    ) {}

    /**
     * Put fields in, over what was posted, as Request::merge() does (ScheduleSaveGuard, which holds
     * what a member may not change, is the only caller).
     */
    public function merge(array $values): void
    {
        $this->input = array_replace($this->input, $values);
    }

    /** Take an uploaded file out, so no step sees it (ScheduleSaveGuard, for demo mode and the plan). */
    public function removeFile(string $key): void
    {
        unset($this->files[$key]);
    }

    public function all($keys = null)
    {
        $input = $this->mergeFilesWithInput($this->input, $this->files);

        if (! $keys) {
            return $input;
        }

        $results = [];

        foreach (is_array($keys) ? $keys : func_get_args() as $key) {
            Arr::set($results, $key, Arr::get($input, $key));
        }

        return $results;
    }

    public function input($key = null, $default = null)
    {
        return data_get($this->input, $key, $default);
    }

    public function file($key = null, $default = null)
    {
        return data_get($this->files, $key, $default);
    }

    public function hasFile($key)
    {
        if (! is_array($files = $this->file($key))) {
            $files = [$files];
        }

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getPath() !== '') {
                return true;
            }
        }

        return false;
    }

    /** A field read as a property, as `$request->new_subdomain` was. */
    public function __get($key)
    {
        return Arr::get($this->all(), $key);
    }

    protected function data($key = null, $default = null)
    {
        return $this->input($key, $default);
    }

    /** As InteractsWithInput::mergeFilesWithInput(): a file wins over a blank field of its name. */
    private function mergeFilesWithInput($input, $files)
    {
        foreach ($files as $key => $value) {
            if (isset($input[$key])) {
                $inputValue = $input[$key];
                if (blank($inputValue)) {
                    $input[$key] = $value;
                } elseif (is_array($inputValue) && is_array($value)) {
                    $input[$key] = $this->mergeFilesWithInput($inputValue, $value);
                }
            } else {
                $input[$key] = $value;
            }
        }

        return $input;
    }
}
