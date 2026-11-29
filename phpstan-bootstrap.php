<?php

/*
 * Laravel registers its root-namespace aliases (Log, DB, Str, Artisan, ...) when the app boots,
 * which PHPStan never does, so without this every `\Log::error()` reads as an unknown class.
 * config/app.php adds none of its own, so the framework's defaults are the whole list; if it
 * ever gains an 'aliases' key, merge it here.
 */

use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\Facades\Facade;

AliasLoader::getInstance(Facade::defaultAliases()->toArray())->register();
