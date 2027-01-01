<?php

use App\Providers\AppServiceProvider;
use App\Providers\InstallMailServiceProvider;
use App\Providers\SiteAddressServiceProvider;

return [
    AppServiceProvider::class,
    SiteAddressServiceProvider::class,
    InstallMailServiceProvider::class,
];
