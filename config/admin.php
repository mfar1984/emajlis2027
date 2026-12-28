<?php

/*
 | Panel admin. Senarai ini ialah sumber tunggal untuk menu sidebar, matrix
 | kebenaran dan halaman setiap modul. Nama dan tab berada dalam lang/{en,ms}/admin.php.
 |
 | actions  apa yang boleh ditanda dalam matrix kebenaran
 */
$all = ['view', 'add', 'edit', 'delete'];

return [

    // Panel ada domain sendiri. Jika ADMIN_HOST kosong: portal.emajlis.my bagi www.emajlis.my, portal.localhost bagi localhost.
    'host' => env('ADMIN_HOST') ?: 'portal.'.preg_replace('/^www\./', '', (string) parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),

    'locales' => ['en' => 'English', 'ms' => 'Bahasa Melayu'],

    'default_locale' => 'en',

    // Salinan tetapan daripada pangkalan data, supaya laman hadapan tidak perlu membuat pertanyaan.
    'settings_file' => env('SETTINGS_FILE', storage_path('app/private/settings.json')),

    'timezone' => 'Asia/Kuala_Lumpur',

    'invitation_days' => 7,

    // Nilai permulaan bagi Settings, tab Security.
    'security' => [
        'require_two_factor' => false,
        'login_attempts' => 5,
        'lock_minutes' => 15,
        // 0 bermaksud tiada log keluar automatik selain tempoh sesi biasa.
        'idle_minutes' => 0,
        'password_min' => 10,
        'password_mixed' => false,
        'password_numbers' => false,
        'password_symbols' => false,
    ],

    // Nilai permulaan bagi Settings, tab API keys.
    'keys' => [
        'confirm_password' => true,
        'mail_changes' => true,
        'daily_check' => true,
        // 0 bermaksud tiada peringatan.
        'remind_months' => 12,
    ],

    'remind_choices' => [0, 6, 12],

    // Nilai permulaan bagi Settings, tab Attacks. Kerjanya dalam app/Support/Firewall.php.
    'attacks' => [
        'auto_block' => true,
        'block_after' => 10,
        'block_hours' => 24,
        'trap' => true,
        'alarm' => true,
    ],

    'block_after_choices' => [5, 10, 20],

    'block_hours_choices' => [1, 24, 168],

    // Salinan alamat yang disekat, supaya setiap permintaan tidak perlu bertanya kepada pangkalan data.
    'firewall_file' => env('FIREWALL_FILE', storage_path('app/private/firewall.json')),

    'lock_choices' => [5, 15, 30, 60],

    // Tidak boleh melebihi SESSION_LIFETIME, kerana sesi itu sendiri tamat pada masa itu.
    'idle_choices' => [0, 15, 30, 60, 120],

    'actions' => $all,

    'groups' => [
        'sales' => [
            'orders' => ['icon' => 'cart', 'actions' => $all],
            'transactions' => ['icon' => 'pay', 'actions' => ['view']],
            'promotions' => ['icon' => 'tag', 'actions' => $all],
        ],
        'events' => [
            'events' => ['icon' => 'ring', 'actions' => $all],
            'customers' => ['icon' => 'users', 'actions' => $all],
        ],
        'catalogue' => [
            'cards' => ['icon' => 'card', 'actions' => $all],
            'songs' => ['icon' => 'song', 'actions' => $all],
            'packages' => ['icon' => 'cam', 'actions' => ['view', 'edit']],
            'halls' => ['icon' => 'plan', 'actions' => $all],
        ],
        'support' => [
            'tickets' => ['icon' => 'tick', 'actions' => $all],
        ],
        'system' => [
            'settings' => ['icon' => 'cog', 'actions' => ['view', 'edit']],
            'integrations' => ['icon' => 'plug', 'actions' => ['view', 'edit']],
            'users' => ['icon' => 'user', 'actions' => $all],
            'roles' => ['icon' => 'grid', 'actions' => $all],
            'logs' => ['icon' => 'log', 'actions' => ['view']],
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
