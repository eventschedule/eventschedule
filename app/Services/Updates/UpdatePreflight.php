<?php

namespace App\Services\Updates;

use App\Services\Install\ServerCommands;

/**
 * What stands in the way of an update and is known before anything is downloaded, each with what to
 * do about it: an install that is not updated from here at all (a git checkout, a Docker image), a
 * release that needs a newer PHP than the server runs, a PHP without zip, a disk without room.
 * Files the process may not write are AppUpdateService::filesBlocked()'s. Asked by the pages on
 * every view, so nothing here is slow, and again by the click.
 */
class UpdatePreflight
{
    /** The zip, the same unpacked (about twice the zip) and the copies of replaced files. */
    private const ROOM = 3;

    /** Bringing a git checkout up to date, in its folder. */
    private const GIT = 'git pull && composer install --no-dev --optimize-autoloader && npm ci && npm run build && php artisan migrate --force && php artisan config:clear && php artisan route:clear && php artisan view:clear';

    /**
     * Building the Docker image again, where its compose file is. First the key: an install whose
     * .env names none runs on the one made with its image, and a new image makes another, with which
     * nothing saved under the old one can be read. So the key it runs on is written into its .env,
     * and where that cannot be done nothing is built.
     */
    private const DOCKER = "(grep -q '^APP_KEY=.' .env || (echo; docker compose exec -T app grep '^APP_KEY=' .env) >> .env) && git pull && docker compose build --no-cache && docker compose up -d";

    /** Getting the newer published image, whose key is in its volume and so outlives it. */
    private const DOCKER_IMAGE = 'docker compose pull && docker compose up -d';

    /**
     * @param  PublishedRelease  $release  the one waiting
     * @param  string  $oldestPhp  the oldest PHP the install was seen running on
     * @param  list<string>  $folders  where a release may be downloaded to
     */
    public function obstacle(PublishedRelease $release, string $oldestPhp, array $folders): ?UpdateObstacle
    {
        return match ($this->installKind()) {
            'docker' => $this->forDocker(),
            'git' => new UpdateObstacle('git', 'messages.app_update_git', 'This install is a git checkout, which is updated with git, not with the release zip: '.self::GIT.'. If git refuses because files have changed, an update was installed here from the release zip before: keep to those, with SELF_UPDATER_FINISH_UPDATES=true in .env, and update again.', command: self::GIT, hint: 'messages.app_update_git_button'),
            default => $this->forPhp($release, $oldestPhp) ?? $this->forZip() ?? $this->forRoom($release, $folders),
        };
    }

    /** An image is replaced, never updated from inside: pulled when it is the published one, else built. */
    private function forDocker(): UpdateObstacle
    {
        if (filter_var(config('self-update.published_image'), FILTER_VALIDATE_BOOL)) {
            return new UpdateObstacle('docker', 'messages.app_update_docker_image', 'This install runs from the published Docker image, which an update inside the container does not change. Update it in the app store it came from, or get the newer image where your docker-compose.yml is: '.self::DOCKER_IMAGE, command: self::DOCKER_IMAGE);
        }

        return new UpdateObstacle('docker', 'messages.app_update_docker', 'This install runs from a Docker image, which an update inside the container does not change. Build the image again instead, where your docker-compose.yml is: '.self::DOCKER, command: self::DOCKER);
    }

    /**
     * How this install gets its files: 'zip' (a release zip, which an update from here replaces),
     * 'git' or 'docker'. An install told it finishes its own updates (SELF_UPDATER_FINISH_UPDATES)
     * has said it is the first, whatever is in its folder.
     */
    public function installKind(): string
    {
        $told = config('self-update.finish_updates');

        if (is_string($told)) {
            $told = filter_var($told, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        }

        if ($told === true) {
            return 'zip';
        }

        if ($this->inContainer() && ! $this->onAMount(base_path())) {
            return 'docker';
        }

        return file_exists(base_path('.git')) ? 'git' : 'zip';
    }

    /**
     * The folders a release may be downloaded to, those with room for it first.
     *
     * @param  list<string>  $folders
     * @return list<string>
     */
    public function withRoom(array $folders, int $size): array
    {
        $room = fn (string $folder) => $size === 0 || ($free = $this->freeSpace($folder)) === null || $free >= $size * self::ROOM;

        return array_merge(array_values(array_filter($folders, $room)), array_values(array_filter($folders, fn ($folder) => ! $room($folder))));
    }

    /** A release is named for the PHP it needs when that is a newer one (eventschedule-php8.3.zip). */
    private function forPhp(PublishedRelease $release, string $oldestPhp): ?UpdateObstacle
    {
        $required = $release->phpRequired();

        if ($required === null || version_compare($oldestPhp, $required, '>=')) {
            return null;
        }

        return new UpdateObstacle('php', 'messages.app_update_needs_newer_php', $release->version.' needs PHP '.$required.' or newer, and this install runs on PHP '.$oldestPhp.'. Nothing was downloaded or changed. Upgrade PHP for both the web server and the cron job, then run the update again.', ['version' => $release->version, 'required' => $required, 'current' => $oldestPhp]);
    }

    private function forZip(): ?UpdateObstacle
    {
        return $this->hasZip() ? null : new UpdateObstacle('zip', 'messages.app_update_needs_zip', 'PHP\'s zip extension is missing, so a release cannot be unpacked. Install it (php-zip), restart PHP and try again.');
    }

    /** @param  list<string>  $folders */
    private function forRoom(PublishedRelease $release, array $folders): ?UpdateObstacle
    {
        if ($release->size === 0) {
            return null;
        }

        $needed = $release->size * self::ROOM;
        $free = array_filter(array_combine($folders, array_map($this->freeSpace(...), $folders)), fn ($bytes) => $bytes !== null);

        // The download goes wherever there is room for it (withRoom()).
        if ($free !== [] && count($free) === count($folders) && max($free) < $needed) {
            arsort($free);

            return $this->noRoom(array_key_first($free), $needed, (int) reset($free));
        }

        // The install's own disk, when it is another one, holds the new files and the old ones' copies.
        $own = $this->freeSpace(base_path());

        return $own !== null && $own < $release->size ? $this->noRoom(base_path(), $release->size, $own) : null;
    }

    private function noRoom(string $folder, int $needed, int $free): UpdateObstacle
    {
        return new UpdateObstacle('room', 'messages.app_update_no_room', 'The update needs about '.self::megabytes($needed).' free in '.$folder.', which has '.self::megabytes($free).'. Nothing was downloaded or changed. Free some space, or set SELF_UPDATER_DOWNLOAD_PATH in .env to a folder on a disk with more.', ['needed' => self::megabytes($needed), 'free' => self::megabytes($free)]);
    }

    /** Whole megabytes, rounded up so that none free is the only zero. */
    public static function megabytes(int $bytes): string
    {
        return (string) ceil($bytes / 1000000).' MB';
    }

    /** Free bytes where this folder is (or would be made), or null when the server does not say. */
    public function freeSpace(string $folder): ?int
    {
        while ($folder !== '' && $folder !== dirname($folder) && ! @is_dir($folder)) {
            $folder = dirname($folder);
        }

        $free = function_exists('disk_free_space') ? @disk_free_space($folder) : false;

        return $free === false ? null : (int) $free;
    }

    protected function hasZip(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    protected function inContainer(): bool
    {
        return ServerCommands::inContainer();
    }

    /** Whether this folder was mounted into the container: its files outlive it, so they can be updated. */
    protected function onAMount(string $folder): bool
    {
        foreach (explode("\n", $this->mounts()) as $line) {
            $mount = explode(' ', $line)[1] ?? '/';

            if ($mount !== '/' && str_starts_with($folder.'/', rtrim($mount, '/').'/')) {
                return true;
            }
        }

        return false;
    }

    protected function mounts(): string
    {
        return (string) @file_get_contents('/proc/self/mounts');
    }
}
