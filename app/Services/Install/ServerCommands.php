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

    /** The command that gives an account a password without a mail (SetPassword). */
    public static function setPassword(string $email = 'you@example.com'): string
    {
        return self::artisan('app:set-password '.(preg_match('/^[A-Za-z0-9._%+@-]+$/', $email) ? $email : escapeshellarg($email)));
    }
}
