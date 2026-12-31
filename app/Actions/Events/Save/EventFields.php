<?php

namespace App\Actions\Events\Save;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\InteractsWithData;
use SplFileInfo;

/**
 * What a door sent to be saved as an event: the fields, the files and the address's parameters,
 * taken from its request at the moment it hands the save over (fromRequest()), and nothing of the
 * request itself (docs/REFACTOR_PLAN.md 6.2, "An Action's input").
 *
 * The save was written against a Request and still asks it the same questions, so this answers
 * each the way the Request did: the magic read (with the address's parameter as its fallback),
 * input() over the body and the query string with the body winning, all(), has(), filled(),
 * boolean() and except() (Laravel's own InteractsWithData, as the Request uses), file() and
 * hasFile(). The save also CHANGES what it was sent before it reads it (the API's keeps, the
 * ticket presets, the panel a person may not see, the order questions), so this is a value the
 * save may change, as it changed the request: merge() writes to the body as Request::merge() writes
 * to its input source, and the four removals mirror `$request->request`, `->query`, `->json()` and
 * `->files`. A door that reads what the save left (the event form's "save these tickets as a
 * preset") reads it here. EventFieldsTest asks a Request and this the same questions.
 */
final class EventFields
{
    use InteractsWithData;

    /**
     * @param  array<string, mixed>  $body  the request's input source (its form or JSON body; its query string for a GET)
     * @param  array<string, mixed>  $query  the query string
     * @param  array<string, mixed>  $files  the uploads, as allFiles() gave them
     * @param  array<string, mixed>  $route  the address's parameters
     * @param  bool  $bodyIsQuery  a GET or HEAD request, whose input source is its query string
     * @param  bool  $isJson  a JSON request, whose JSON bag is its body
     */
    public function __construct(
        private array $body = [],
        private array $query = [],
        private array $files = [],
        private array $route = [],
        private bool $bodyIsQuery = false,
        private bool $isJson = false,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $bodyIsQuery = ! $request->isJson() && in_array($request->getRealMethod(), ['GET', 'HEAD']);

        return new self(
            $bodyIsQuery ? [] : ($request->isJson() ? $request->json()->all() : $request->request->all()),
            $request->query->all(),
            $request->allFiles(),
            $request->route()?->parameters() ?? [],
            $bodyIsQuery,
            $request->isJson(),
        );
    }

    /** As Request::input(): the input source and then the query string. */
    public function input($key = null, $default = null)
    {
        return data_get($this->source() + $this->query, $key, $default);
    }

    /** As Request::all(): the input with the uploads laid over it. */
    public function all($keys = null)
    {
        $input = $this->mergeFilesWithInput($this->input(), $this->files);

        if (! $keys) {
            return $input;
        }

        $results = [];

        foreach (is_array($keys) ? $keys : func_get_args() as $key) {
            Arr::set($results, $key, Arr::get($input, $key));
        }

        return $results;
    }

    /** As the Request's own: a blank value gives way to a file of its name, any other keeps its place. */
    private function mergeFilesWithInput(array $input, array $files): array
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

    protected function data($key = null, $default = null)
    {
        return $this->input($key, $default);
    }

    public function file($key = null, $default = null)
    {
        return data_get($this->files, $key, $default);
    }

    public function hasFile($key): bool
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

    public function isJson(): bool
    {
        return $this->isJson;
    }

    /** As Request::merge(): into the input source, a dotted key as a path. */
    public function merge(array $input): static
    {
        $merged = (new Collection($input))->reduce(fn ($sent, $value, $key) => data_set($sent, $key, $value), $this->source());

        if ($this->bodyIsQuery) {
            $this->query = $merged;
        } else {
            $this->body = $merged;
        }

        return $this;
    }

    /** Of all that was sent, only these fields, wherever they came from: the body, the address or an upload. */
    public function keepOnly(array $keys): void
    {
        $named = array_flip($keys);
        $this->body = array_intersect_key($this->body, $named);
        $this->query = array_intersect_key($this->query, $named);
        $this->files = array_intersect_key($this->files, $named);
    }

    /** As `$request->request->remove()`: the body, which a GET request reads nothing from. */
    public function removeFromBody(string $key): void
    {
        if (! $this->bodyIsQuery) {
            unset($this->body[$key]);
        }
    }

    /** As `$request->query->remove()`. */
    public function removeFromQuery(string $key): void
    {
        unset($this->query[$key]);
    }

    /** As `$request->json()->remove()`: the body of a JSON request, and nothing of any other. */
    public function removeFromJson(string $key): void
    {
        if ($this->isJson) {
            unset($this->body[$key]);
        }
    }

    /**
     * As `$request->files->remove()`, which removes nothing anything reads: a Request converts its
     * uploads once (allFiles(), which validation and fromRequest() have already called) and answers
     * file(), hasFile() and all() from that copy ever after. So this keeps the file, as it did.
     */
    public function removeFile(string $key): void {}

    public function __get($key)
    {
        return Arr::get($this->all(), $key, fn () => $this->route[$key] ?? null);
    }

    public function __isset($key)
    {
        return ! is_null($this->__get($key));
    }

    /** @return array<string, mixed> */
    private function source(): array
    {
        return $this->bodyIsQuery ? $this->query : $this->body;
    }
}
