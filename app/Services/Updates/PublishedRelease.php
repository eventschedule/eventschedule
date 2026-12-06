<?php

namespace App\Services\Updates;

use Illuminate\Support\Str;

/** A release as GitHub lists it: its version, and the zip an update downloads. */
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
    ) {}

    /**
     * The newest release in GitHub's list (it lists them newest first), or null when that is not a
     * list of releases: an error GitHub answered with, a repository with none.
     *
     * @param  string  $packageName  the zip's name as the updater package reads it: part of it, or
     *                               a pattern after "regex:"
     */
    public static function newest(mixed $releases, string $packageName): ?self
    {
        $release = is_array($releases) ? ($releases[0] ?? null) : null;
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
                );
            }
        }

        return new self($version);
    }
}
