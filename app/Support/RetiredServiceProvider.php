<?php

namespace App\Support;

use Illuminate\Support\ServiceProvider;

/**
 * Stands in for the service provider of a Composer package the app no longer ships
 * (OldClassNames::RETIRED), and does nothing.
 *
 * Laravel trusts bootstrap/cache/packages.php and services.php as it finds them, and a release
 * never writes bootstrap/cache. An updater that did not clear them (one before v1.0.125, or one
 * whose migrations stopped before its cache clears) leaves them naming the dropped package's
 * provider, and Laravel builds every provider they name before the app's own run: the class not
 * being there would stop every page and every command, the one that would mend it included.
 */
final class RetiredServiceProvider extends ServiceProvider {}
