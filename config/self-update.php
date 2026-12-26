<?php

declare(strict_types=1);

/*
| How this install updates itself from the release zips on GitHub (App\Services\AppUpdateService,
| App\Services\Updates). Until v1.0.155 this was the config of codedge/laravel-selfupdater, and the
| file keeps its name and the shape of the version_installed line below: every install reads the
| NEXT release's copy of this file with the code it already has (ReleaseDownload::versionIn()).
*/

return [

    /*
    | Where updates come from. Only 'github' is offered: an install set to anything else (the
    | package also read GitLab, Gitea and a server of somebody's own) is told so instead of being
    | given this repository's releases (App\Services\Updates\GithubReleases::configured()).
    */

    'default' => env('SELF_UPDATER_SOURCE', 'github'),

    /*
    |--------------------------------------------------------------------------
    | Version installed
    |--------------------------------------------------------------------------
    |
    | Set this to the version of your software installed on your system.
    |
    */

    'version_installed' => env('SELF_UPDATER_VERSION_INSTALLED', 'v1.0.158'),

    /*
    | Whether the scheduler finishes an update the updater left undone (its migrations and cache
    | clears, AppUpdateService::finishUpdate()). Unset, AppUpdateService::finishes() decides: on for
    | an install from a release zip, which has no .git; off for a git checkout, which is deployed
    | and migrated by hand, where finishing on the next tick would race its own deploy. Left null
    | here on purpose: a config cached before this key existed reads it as null too.
    */
    'finish_updates' => env('SELF_UPDATER_FINISH_UPDATES'),

    /*
    | Set by the published Docker image (eventschedule/dockerfiles, image/): such an install is
    | updated by pulling the newer image, where one built from the source is built again.
    */
    'published_image' => env('SELF_UPDATER_PUBLISHED_IMAGE', false),

    'repository_types' => [
        'github' => [
            'type' => 'github',
            'repository_vendor' => env('SELF_UPDATER_REPO_VENDOR', 'eventschedule'),
            'repository_name' => env('SELF_UPDATER_REPO_NAME', 'eventschedule'),
            'repository_url' => 'https://github.com/eventschedule/eventschedule',
            'download_path' => env('SELF_UPDATER_DOWNLOAD_PATH', '/tmp'),
            'private_access_token' => env('SELF_UPDATER_GITHUB_PRIVATE_ACCESS_TOKEN', ''),
            // A branch instead of releases is no longer offered (GithubReleases::configured()).
            'use_branch' => env('SELF_UPDATER_USE_BRANCH', ''),
            // eventschedule.zip, or eventschedule-php8.3.zip for a release that needs a newer
            // PHP. An updater from before AppUpdateService refused such a release matches only
            // eventschedule.zip, so it finds nothing to download instead of installing a release
            // its server cannot run; this one fetches it and asks the PHP first.
            'package_file_name' => env('SELF_UPDATER_PACKAGE_FILE_NAME', 'regex:^eventschedule(?:-php[0-9.]+)?\.zip$'),
        ],
    ],

    /*
    | Folders of the install a release never writes into (ReleaseInstaller).
    */

    'exclude_folders' => [
        '__MACOSX',
        'node_modules',
        'bootstrap/cache',
        'bower',
        'storage/app',
        'storage/framework',
        'storage/logs',
        'storage/self-update',
        // 'vendor',
    ],

    /*
    | How long the download may take, in seconds. Half an hour: the release is some 300 MB, and one
    | that goes quiet is given up on after a minute (App\Services\Updates\ReleaseDownload).
    */

    'download_timeout' => env('SELF_UPDATER_DOWNLOAD_TIMEOUT', 1800),

];
