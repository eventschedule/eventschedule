<?php

namespace App\Services\Install;

/**
 * The commands a page gives to whoever runs the server, written for the install it is on: in the
 * container where the app runs from the Docker image, in the app's own folder otherwise.
 */
final class ServerCommands
{
    public static function inContainer(): bool
    {
        return @file_exists('/.dockerenv') || @file_exists('/run/.containerenv');
    }

    /** `php artisan ...`, as it is typed where the docker-compose.yml, or the app, is. */
    public static function artisan(string $command, ?bool $container = null): string
    {
        return ($container ?? self::inContainer() ? 'docker compose exec app ' : '').'php artisan '.$command;
    }

    /** What the containers of the Docker image last said, where the docker-compose.yml is. */
    public static function containerLog(): string
    {
        return 'docker compose logs --tail=50';
    }

    /**
     * The line that runs this install's scheduled tasks every minute, ready to paste into crontab: this
     * app's own folder, and the PHP that serves it where its command-line program can be found.
     */
    public static function cronLine(?string $php = null, ?string $artisan = null): string
    {
        // Cron reads a bare % as the end of the command.
        $path = fn (string $path) => str_replace('%', '\\%', preg_match('#^[\w./%:@+-]+$#', $path) ? $path : escapeshellarg($path));

        return '* * * * * '.$path($php ?? self::php()).' '.$path($artisan ?? base_path('artisan')).' schedule:run';
    }

    /** PHP's command-line program: never php-fpm's or the web server's own, which cannot run artisan. */
    private static function php(): string
    {
        if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && PHP_BINARY !== '') {
            return PHP_BINARY;
        }

        foreach ([PHP_BINDIR.'/php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, PHP_BINDIR.'/php'] as $php) {
            if (@is_executable($php)) {
                return $php;
            }
        }

        return 'php';
    }

    /** The command that gives an account a password without a mail (SetPassword). */
    public static function setPassword(string $email = 'you@example.com'): string
    {
        return self::artisan('app:set-password '.(preg_match('/^[A-Za-z0-9._%+@-]+$/', $email) ? $email : escapeshellarg($email)));
    }
}
