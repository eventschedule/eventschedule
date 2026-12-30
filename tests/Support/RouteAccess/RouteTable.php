<?php

namespace Tests\Support\RouteAccess;

use Illuminate\Routing\Route;
use Tests\Support\QueryGuard;

/** tests/route-access.php and the registered routes, under one name for each: "POST /{subdomain}/store-event". */
final class RouteTable
{
    /** A route is listed once, by the methods that change something, or by GET when it answers nothing else. */
    public static function key(string $methods, string $uri): string
    {
        $methods = array_diff(explode('|', $methods), ['HEAD', 'OPTIONS']);
        $writes = array_values(array_diff($methods, ['GET']));

        return ($writes ? implode('|', $writes) : 'GET').' /'.ltrim($uri, '/');
    }

    public static function keyOf(Route $route): string
    {
        return self::key(implode('|', $route->methods()), $route->uri());
    }

    /** @return array{writes: array<string, string>, reads: array<string, string>} */
    public static function listed(): array
    {
        static $listed = null;

        return $listed ??= require QueryGuard::basePath().'/tests/route-access.php';
    }

    /** The first word of what the list says about a route: who may use it. */
    public static function word(string $key, ?string $orElse = null): string
    {
        $listed = self::listed();
        $says = $listed['writes'][$key] ?? $listed['reads'][$key] ?? $orElse ?? throw new \LogicException("{$key} is not in tests/route-access.php");

        return explode(':', $says, 2)[0];
    }
}
