<?php

// Store name as a logo: "Fin<dibs>" with the dibs part in the accent colour.
$storeWordmark = preg_replace('/^(.+?)(dibs)$/i', '$1<span class="wordmark-accent">$2</span>', e(env('STORE_NAME', 'Findibs')));

return [

    // IMPORTANT NOTE: The configurations here get overridden by theme config files.
    //
    // Eg. If you're using theme-tabler and config/backpack/theme-tabler.php
    // has "breadcrumbs" set as false, then THAT value will be used instead
    // of the value in this file.

    /*
    |--------------------------------------------------------------------------
    | Theme (User Interface)
    |--------------------------------------------------------------------------
    */
    // Change the view namespace in order to load a different theme than the one Backpack provides.
    // You can create child themes yourself, by creating a view folder anywhere in your resources/views
    // and choosing that view_namespace instead of the default one. Backpack will load a file from there
    // if it exists, otherwise it will load it from the fallback namespace.

    'view_namespace' => 'backpack.theme-tabler::',
    'view_namespace_fallback' => 'backpack.theme-tabler::',

    /*
    |--------------------------------------------------------------------------
    | Look & feel customizations
    |--------------------------------------------------------------------------
    |
    | To make the UI feel yours.
    |
    | Note that values set here might be overridden by theme config files
    | (eg. config/backpack/theme-tabler.php) when that theme is in use.
    |
    */

    // Date & Datetime Format Syntax: https://carbon.nesbot.com/docs/#api-localization
    'default_date_format' => 'D MMM YYYY',
    'default_datetime_format' => 'D MMM YYYY, HH:mm',

    // Direction, according to language
    // (left-to-right vs right-to-left)
    'html_direction' => 'ltr',

    // ----
    // HEAD
    // ----

    // Project name - shown in the window title
    'project_name' => env('STORE_NAME', 'Findibs').' Admin',

    // Content of the HTML meta robots tag to prevent indexing and link following
    'meta_robots_content' => 'noindex, nofollow',

    // ------
    // HEADER
    // ------

    // When clicking on the admin panel's top-left logo/name,
    // where should the user be redirected?
    // The string below will be passed through the url() helper.
    // - default: '' (project root)
    // - alternative: 'admin' (the admin's dashboard)
    'home_link' => '',

    // Menu logo. You can replace this with an <img> tag if you have a logo.
    'project_logo' => '<span class="admin-brand"><span class="admin-brand-mark"><svg viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="13" style="fill:var(--mark-bg,#0f5c47)"/><circle cx="21" cy="21" r="10.25" fill="none" style="stroke:var(--mark-fg,#fff)" stroke-width="4.5"/><path d="M28.6 28.6 36 36" fill="none" style="stroke:var(--mark-fg,#fff)" stroke-width="5.5" stroke-linecap="round"/><path d="M21 15.6c.55 3.4 2 4.85 5.4 5.4-3.4.55-4.85 2-5.4 5.4-.55-3.4-2-4.85-5.4-5.4 3.4-.55 4.85-2 5.4-5.4Z" style="fill:var(--mark-spark,#fb923c)"/></svg></span><span>'.$storeWordmark.'</span></span>',

    // Show / hide breadcrumbs on admin panel pages.
    'breadcrumbs' => true,

    // ------
    // FOOTER
    // ------

    // Developer or company name. Shown in footer.
    'developer_name' => false,

    // Developer website. Link in footer. Type false if you want to hide it.
    'developer_link' => false,

    // Show powered by Laravel Backpack in the footer? true/false
    'show_powered_by' => false,

    // ---------
    // DASHBOARD
    // ---------

    // Show "Getting Started with Backpack" info block?
    'show_getting_started' => env('APP_ENV') == 'local',

    // -------------
    // GLOBAL STYLES
    // -------------

    // CSS files that are loaded in all pages, using Laravel's asset() helper
    'styles' => [
        // 'styles/example.css',
        // 'https://some-cdn.com/example.css',
    ],

    // CSS files that are loaded in all pages, using Laravel's mix() helper
    'mix_styles' => [ // file_path => manifest_directory_path
        // 'css/app.css' => '',
    ],

    // CSS files that are loaded in all pages, using Laravel's @vite() helper
    // Please note that support for Vite was added in Laravel 9.19. Earlier versions are not able to use this feature.
    'vite_styles' => [ // resource file_path
        // 'resources/css/app.css',
    ],

    // --------------
    // GLOBAL SCRIPTS
    // --------------

    // JS files that are loaded in all pages, using Laravel's asset() helper
    'scripts' => [
        // Confirm dialogs (no browser confirm()) and button spinners on every admin page.
        base_path('resources/js/admin-actions.js'),
        // 'js/example.js',
        // 'https://cdn.jsdelivr.net/npm/vue@2.4.4/dist/vue.min.js',
        // 'https://cdn.jsdelivr.net/npm/react@16/umd/react.production.min.js',
        // 'https://cdn.jsdelivr.net/npm/react-dom@16/umd/react-dom.production.min.js',
    ],

    // JS files that are loaded in all pages, using Laravel's mix() helper
    'mix_scripts' => [ // file_path => manifest_directory_path
        // 'js/app.js' => '',
    ],

    // JS files that are loaded in all pages, using Laravel's @vite() helper
    'vite_scripts' => [ // resource file_path
        // 'resources/js/app.js',
    ],

    'classes' => [
        /**
         * Use this as fallback config for themes to pass classes to the table displayed in List Operation
         * It defaults to: "table table-striped table-hover nowrap rounded card-table table-vcenter card-table shadow-xs border-xs".
         */
        'table' => null,

        /**
         * Use this as fallback config for themes to pass classes to the table wrapper component displayed in List Operation.
         */
        'tableWrapper' => null,
    ],

];
