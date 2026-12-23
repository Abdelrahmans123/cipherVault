<?php

return [

    /*
    |--------------------------------------------------------------------------
    | View Storage Paths
    |--------------------------------------------------------------------------
    |
    | This API has no views of its own. The list is empty so that commands such
    | as "php artisan optimize" do not look for a resources/views folder.
    |
    */

    'paths' => [],

    'compiled' => env('VIEW_COMPILED_PATH', storage_path('framework/views')),

];
