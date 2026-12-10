<?php

namespace App\Services\Updates;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * GitHub's list of the releases of the repository this install updates from (the github entry of
 * config/self-update.php), newest first: the one question the version check, Check again and an
 * update ask before anything else.
 *
 * Until v1.0.155 codedge/laravel-selfupdater asked it, a package only codeberg.org hosts, so a
 * Docker build or a composer install failed whenever codeberg was down. It is asked the way the
 * package asked it, because every install reads the NEXT release this way: the same address, a
 * private token as a bearer and only when one is set, and Laravel's HTTP client with its own
 * timeouts (AppUpdateGithubLookupTest). What the list is read for is PublishedRelease's.
 */
final class GithubReleases
{
    public const BASE_URL = 'https://api.github.com';

    /**
     * Whether this install is set to update from GitHub's releases. The package also read a branch
     * (SELF_UPDATER_USE_BRANCH) and GitLab, Gitea or a server of somebody's own
     * (SELF_UPDATER_SOURCE); those are no longer offered, and an install set to one is told so
     * rather than given this repository's releases in place of its own.
     */
    public static function configured(): bool
    {
        return config('self-update.default') === 'github' && blank(config('self-update.repository_types.github.use_branch'));
    }

    /** The sentence for an install that is set to another source (configured()). */
    public static function notConfigured(): string
    {
        return 'This install is set to update from '.(blank(config('self-update.repository_types.github.use_branch')) ? 'SELF_UPDATER_SOURCE='.config('self-update.default') : 'a branch (SELF_UPDATER_USE_BRANCH)')
            .', which is no longer offered: updates come from the GitHub releases of the repository config/self-update.php names. Remove that line from .env to use them.';
    }

    /** GitHub's answer, whatever its status: what is in it is PublishedRelease::newest()'s to judge. */
    public function list(): Response
    {
        $github = (array) config('self-update.repository_types.github');

        if (empty($github['repository_vendor']) || empty($github['repository_name'])) {
            throw new \Exception('"repository_vendor" or "repository_name" are missing in config file.');
        }

        $token = (string) ($github['private_access_token'] ?? '');

        return Http::withHeaders(empty($token) ? [] : ['Authorization' => 'Bearer '.$token])
            ->baseUrl(self::BASE_URL)
            ->get('/repos/'.$github['repository_vendor'].'/'.$github['repository_name'].'/releases');
    }
}
