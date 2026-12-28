<?php

/*
 | Panel admin. Senarai ini ialah sumber tunggal untuk menu sidebar, matrix
 | kebenaran dan halaman setiap modul. Nama dan tab berada dalam lang/{en,ms}/admin.php.
 |
 | actions  apa yang boleh ditanda dalam matrix kebenaran
 | ready    false = modul belum dibina, halamannya hanya menerangkan apa yang akan ada
 */
$all = ['view', 'add', 'edit', 'delete'];

return [

    // Panel ada domain sendiri. Jika ADMIN_HOST kosong: portal.e-majlis.my bagi www.e-majlis.my, portal.localhost bagi localhost.
    'host' => env('ADMIN_HOST') ?: 'portal.'.preg_replace('/^www\./', '', (string) parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),

    'locales' => ['en' => 'English', 'ms' => 'Bahasa Melayu'],

    'default_locale' => 'en',

    // Salinan tetapan daripada pangkalan data, supaya laman hadapan tidak perlu membuat pertanyaan.
    'settings_file' => env('SETTINGS_FILE', storage_path('app/private/settings.json')),

    'timezone' => 'Asia/Kuala_Lumpur',

    'invitation_days' => 7,

    'actions' => $all,

    'groups' => [
        'sales' => [
            'orders' => ['icon' => 'cart', 'actions' => $all, 'ready' => true],
            'transactions' => ['icon' => 'pay', 'actions' => ['view'], 'ready' => true],
            'promotions' => ['icon' => 'tag', 'actions' => $all, 'ready' => false],
        ],
        'events' => [
            'events' => ['icon' => 'ring', 'actions' => $all, 'ready' => true],
            'customers' => ['icon' => 'users', 'actions' => $all, 'ready' => true],
        ],
        'catalogue' => [
            'cards' => ['icon' => 'card', 'actions' => $all, 'ready' => true],
            'songs' => ['icon' => 'song', 'actions' => $all, 'ready' => true],
            'packages' => ['icon' => 'cam', 'actions' => ['view', 'edit'], 'ready' => true],
            'halls' => ['icon' => 'plan', 'actions' => $all, 'ready' => true],
        ],
        'support' => [
            'tickets' => ['icon' => 'tick', 'actions' => $all, 'ready' => true],
        ],
        'system' => [
            'settings' => ['icon' => 'cog', 'actions' => ['view', 'edit'], 'ready' => true],
            'integrations' => ['icon' => 'plug', 'actions' => ['view', 'edit'], 'ready' => true],
            'users' => ['icon' => 'user', 'actions' => $all, 'ready' => true],
            'roles' => ['icon' => 'grid', 'actions' => $all, 'ready' => true],
            'logs' => ['icon' => 'log', 'actions' => ['view'], 'ready' => true],
        ],
    ],

    // Kebenaran khas, ditanda berasingan daripada matrix.
    'special' => ['refund', 'export', 'photos'],

    // Kumpulan permulaan. Hanya dicipta sekali, semasa Administrator pertama didaftarkan.
    'starter_roles' => [
        'Customer support' => ['orders.view', 'orders.edit', 'transactions.view', 'events.view', 'events.add', 'events.edit', 'customers.view', 'customers.edit', 'cards.view', 'halls.view', 'tickets.view', 'tickets.add', 'tickets.edit'],
        'Finance' => ['orders.view', 'transactions.view', 'promotions.view', 'promotions.add', 'promotions.edit', 'customers.view', 'logs.view', 'special.refund', 'special.export'],
        'Card designer' => ['cards.view', 'cards.add', 'cards.edit', 'songs.view', 'songs.add', 'songs.edit', 'packages.view', 'halls.view', 'halls.add', 'halls.edit'],
    ],

];
