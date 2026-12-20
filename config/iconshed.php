<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Iconify API
    |--------------------------------------------------------------------------
    |
    | The API icons are downloaded from. Change the URL if you host your own
    | Iconify server. The timeout is in seconds.
    |
    */

    'api' => [
        'url' => env('ICONSHED_API_URL', 'https://api.iconify.design'),
        'timeout' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scanned Paths
    |--------------------------------------------------------------------------
    |
    | Directories searched for icon usages, relative to the application root.
    | Add folders such as "Modules" or "packages" here. Composer and npm
    | dependencies and the root "storage" directory are always excluded.
    |
    */

    'paths' => [
        'app',
        'resources/views',
        'routes',
        'config',
    ],

    /*
    |--------------------------------------------------------------------------
    | Icons To Keep
    |--------------------------------------------------------------------------
    |
    | Icons that are always kept, even when the scan does not find them. List
    | the icons your dynamic usages can resolve to, e.g. "heroicon-o-home".
    |
    */

    'keep' => [],

    /*
    |--------------------------------------------------------------------------
    | Library Mode Downloads
    |--------------------------------------------------------------------------
    |
    | Environments in which a missing icon may be downloaded while rendering.
    | In every other environment rendering never touches the network.
    |
    */

    'download' => [
        'environments' => ['local'],
    ],

];
