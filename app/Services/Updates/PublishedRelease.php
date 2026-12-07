<?php

namespace App\Services\Updates;

use Illuminate\Support\Str;

/** A release as GitHub lists it: its version, the zip an update downloads, and what changed. */
final class PublishedRelease
{
    public function __construct(
        public readonly string $version,
        /** The zip's name and address; empty while a release has no zip yet. */
        public readonly string $name = '',
        public readonly string $url = '',
        /** What GitHub says of the zip, where it says: its size in bytes and its SHA-256. */
        public readonly int $size = 0,
        public readonly string $sha256 = '',
        /**
         * Its notes and those of the releases before it (ReleaseNotes::fromGithub()).
         *
         * @var array<int, mixed>
         */
        public readonly array $notes = [],
    ) {}

    /**
     * The PHP the zip is named for, when the release needs a newer one than those before it did
     * (eventschedule-php8.3.zip), or null.
     */
    public function phpRequired(): ?string
    {
        return preg_match('/-php(\d+)(?:\.(\d+))?(?:\.(\d+))?\.zip$/', $this->name, $m) === 1
            ? $m[1].'.'.($m[2] ?? '0').'.'.($m[3] ?? '0')
            : null;
    }

    /** @return array{version: string, name: string, url: string, size: int, sha256: string, notes: array<int, mixed>} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** From a cache the version before or after this one may have written: what it does not know, it leaves. */
    public static function fromArray(array $release): self
    {
        return new self((string) ($release['version'] ?? ''), (string) ($release['name'] ?? ''), (string) ($release['url'] ?? ''), (int) ($release['size'] ?? 0), (string) ($release['sha256'] ?? ''), is_array($release['notes'] ?? null) ? $release['notes'] : []);
    }

    /**
     * The newest release in GitHub's list (it lists them newest first), or null when there is none in
     * it: an error GitHub answered with, a repository that has published nothing.
     *
     * @param  string  $packageName  the zip's name as the updater package reads it: part of it, or
     *                               a pattern after "regex:"
     */
    public static function newest(mixed $releases, string $packageName): ?self
    {
        // A draft, or one marked as a prerelease to be tried out, is not for every install.
        $releases = array_values(array_filter(
            is_array($releases) && array_is_list($releases) ? $releases : [],
            fn ($release) => is_array($release) && empty($release['draft']) && empty($release['prerelease']),
        ));
        $release = $releases[0] ?? null;
        $version = is_array($release) ? ($release['tag_name'] ?? null) : null;

        if (! is_string($version) || $version === '') {
            return null;
        }

        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            $matches = Str::startsWith($packageName, 'regex:')
                ? preg_match('/'.Str::after($packageName, 'regex:').'/', $name) === 1
                : $packageName !== '' && str_contains($name, $packageName);

            if ($matches) {
                $digest = (string) ($asset['digest'] ?? '');

                return new self(
                    $version,
                    $name,
                    (string) ($asset['browser_download_url'] ?? ''),
                    max(0, (int) ($asset['size'] ?? 0)),
                    str_starts_with($digest, 'sha256:') ? strtolower(substr($digest, 7)) : '',
                    ReleaseNotes::fromGithub($releases),
                );
            }
        }

        return new self($version, notes: ReleaseNotes::fromGithub($releases));
    }
}
