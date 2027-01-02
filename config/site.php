<?php

/*
 | Maklumat jenama dan pakej untuk laman hadapan.
 | Nilai kosong dipaparkan sebagai ruang isian yang jelas supaya tiada
 | maklumat syarikat rekaan yang tersiar.
 */
return [
    'name' => env('SITE_NAME', 'e-majlis'),

    'company' => env('SITE_COMPANY'),
    'ssm' => env('SITE_SSM'),
    'address' => env('SITE_ADDRESS'),
    'email' => env('SITE_EMAIL'),
    'whatsapp' => env('SITE_WHATSAPP'), // format antarabangsa tanpa +, cth: 60123456789
    'hours' => env('SITE_HOURS'),
    'tiktok' => env('SITE_TIKTOK'),
    'instagram' => env('SITE_INSTAGRAM'),
    'facebook' => env('SITE_FACEBOOK'),

    // Diisi dalam panel admin, Settings. Selagi kosong, teks dalam lang/*.json dan gambar asal digunakan.
    'description' => null,
    'notice' => null,
    'images' => ['logo' => null, 'icon' => null, 'share' => null],

    // Ditukar dalam panel admin, Settings.
    'maintenance' => false,
    'hidden_locales' => [],

    // Bahasa asal laman hadapan dan akaun baharu. Halamannya tiada awalan, contohnya /login. Boleh ditukar dalam panel admin, Settings.
    'default_locale' => 'en',

    // Kod => [atribut lang, label suis bahasa]. Kod ini juga awalan alamat bagi bahasa selain bahasa asal, contohnya /ms/login.
    'locales' => [
        'ms' => ['html' => 'ms', 'label' => 'BM', 'name' => 'Bahasa Melayu', 'og' => 'ms_MY'],
        'en' => ['html' => 'en', 'label' => 'EN', 'name' => 'English', 'og' => 'en_US'],
        'zh' => ['html' => 'zh-Hans', 'label' => '中文', 'name' => '中文', 'og' => 'zh_CN'],
    ],

    // Jenis majlis di hero. Warnanya mengubah latar, kad dan taburan hero. Butang laman kekal terracotta.
    'events' => [
        'wedding' => ['accent' => '#B85D3B', 'soft' => '#EFCDBD', 'shape' => 'petal', 'main' => 'merenjis', 'focus' => '78% 50%', 'shot' => 'akad', 'side' => 'tabur'],
        'engagement' => ['accent' => '#A8475F', 'soft' => '#F0CBD2', 'shape' => 'petal', 'main' => 'sarung', 'focus' => '28% 0%', 'shot' => 'cincin', 'side' => 'tangan'],
        'aqiqah' => ['accent' => '#4A6741', 'soft' => '#CFDDC4', 'shape' => 'dot', 'main' => 'tapak', 'focus' => '50% 50%', 'shot' => 'bayi', 'side' => 'ungu'],
        'graduation' => ['accent' => '#3F5A7D', 'soft' => '#C6D4E4', 'shape' => 'paper', 'main' => 'topi', 'focus' => '50% 60%', 'shot' => 'jubah', 'side' => 'graduan'],
        'party' => ['accent' => '#C2476B', 'soft' => '#F9D3C0', 'shape' => 'paper', 'main' => 'belon', 'focus' => '50% 60%', 'shot' => 'kek', 'side' => 'lilin'],
        'corporate' => ['accent' => '#8A6426', 'soft' => '#EAD7AC', 'shape' => 'paper', 'main' => 'lampu', 'focus' => '50% 50%', 'shot' => 'jamuan', 'side' => 'meja'],
        // Tanpa tab di hero: kenduri dan majlis agama hanya di menu, katalog dan kad.
        'gathering' => ['accent' => '#5B6B2F', 'soft' => '#DDE0BD', 'shape' => 'petal', 'main' => 'nasi', 'focus' => '50% 50%', 'shot' => 'satay', 'side' => 'sejadah', 'tab' => false],
    ],

    // Menu "Jenis majlis": tajuk => gambar dan [majlis => suasana di atas]. Kunci majlis juga dipakai pada URL katalog (?majlis=).
    'occasions' => [
        'wedding' => ['image' => 'merenjis', 'focus' => '78% 50%', 'items' => ['walimatulurus' => 'wedding', 'akad-nikah' => 'wedding', 'pertunangan' => 'engagement', 'resepsi' => 'wedding']],
        'family' => ['image' => 'tapak', 'focus' => '50% 50%', 'items' => ['aqiqah' => 'aqiqah', 'doa-selamat' => 'gathering', 'khatam-quran' => 'gathering', 'rumah-terbuka' => 'gathering', 'konvokesyen' => 'graduation']],
        'party' => ['image' => 'belon', 'focus' => '50% 60%', 'items' => ['hari-jadi' => 'party', 'baby-shower' => 'party', 'bridal-shower' => 'party', 'ulang-tahun' => 'party', 'reunion' => 'party']],
        'corporate' => ['image' => 'lampu', 'focus' => '50% 50%', 'items' => ['makan-malam' => 'corporate', 'anugerah' => 'corporate', 'pelancaran' => 'corporate', 'hari-keluarga' => 'corporate']],
    ],

    // Acara yang hanya memerlukan kamera, dengan suasananya. Ia dijual di /book/camera dan tidak muncul dalam katalog kad.
    // 'countdown' juga memaparkan kiraan detik ke tengah malam pada skrin dewan. 'lain' ditaip sendiri (events.type_name), dan boleh dipilih untuk majlis berkad juga.
    'camera_occasions' => ['countdown' => 'party', 'konsert' => 'party', 'karnival' => 'party', 'hari-sukan' => 'corporate', 'lain' => 'gathering'],

    // Dropdown Ciri: peringkat majlis => gambar dan [teks => sauh di laman utama, ikon]
    'menu_features' => [
        'before' => ['image' => 'cincin', 'items' => ['rsvp' => ['card', 'M3 5h14v10H3zM3 5l7 6 7-6'], 'map' => ['card', 'M10 18s6-5.2 6-10A6 6 0 0 0 4 8c0 4.8 6 10 6 10zM10 10.2a2.2 2.2 0 1 0 0-4.4 2.2 2.2 0 0 0 0 4.4z'], 'table' => ['how', 'M3 3h5v5H3zM12 3h5v5h-5zM3 12h5v5H3zM12 12h2v2h-2zM15 15h2v2h-2z']]],
        'during' => ['image' => 'merenjis', 'items' => ['camera' => ['demo', 'M3 6.5h3L7.5 4h5L14 6.5h3V16H3zM10 14a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'], 'voice' => ['voices', 'M10 3a2.5 2.5 0 0 1 2.5 2.5v4a2.5 2.5 0 0 1-5 0v-4A2.5 2.5 0 0 1 10 3zM4.5 9.5a5.5 5.5 0 0 0 11 0M10 15v3'], 'gift' => ['gift', 'M3 8h14v9H3zM2 5h16v3H2zM10 5v12M10 5C8 1 4 3 6 5M10 5c2-4 6-2 4 0'], 'wall' => ['hall-screen', 'M2.5 4h15v10h-15zM7 17h6M10 14v3']]],
        'after' => ['image' => 'akad', 'items' => ['album' => ['album', 'M3 3h14v14H3zM3 13l4-4 4 4 2.5-2.5L17 14M13 7.5h.01'], 'zip' => ['how', 'M10 3v10M6 9l4 4 4-4M3 17h14']]],
    ],

    // Contoh kad digital. Nama dan tempat ialah contoh; teksnya di lang/*.json (kad.<majlis>.*).
    'cards' => [
        'wedding' => ['design' => 'songket', 'image' => 'merenjis', 'focus' => '78% 50%', 'initials' => 'A & F', 'at' => '2027-01-16T11:00:00+08:00', 'times' => ['11.00', '12.30', '13.00', '15.30']],
        'engagement' => ['design' => 'wisteria', 'image' => 'cincin', 'focus' => '50% 50%', 'initials' => 'H & I', 'at' => '2027-02-06T10:00:00+08:00', 'times' => ['10.00', '10.30', '11.30', '12.30']],
        'aqiqah' => ['design' => 'gerbang-nur', 'image' => 'tapak', 'focus' => '50% 50%', 'initials' => 'Z', 'at' => '2027-04-03T10:30:00+08:00', 'times' => ['10.30', '11.00', '11.30', '12.00']],
        'graduation' => ['design' => 'malam-kristal', 'image' => 'graduan', 'focus' => '50% 30%', 'initials' => 'ML', 'at' => '2027-05-08T15:00:00+08:00', 'times' => ['15.00', '15.30', '16.00', '17.00']],
        'party' => ['design' => 'belon-pesta', 'image' => 'belon', 'focus' => '50% 60%', 'initials' => 'AR', 'at' => '2027-07-17T15:00:00+08:00', 'times' => ['15.00', '15.30', '16.30', '18.00']],
        'corporate' => ['design' => 'malam-kristal', 'image' => 'dewan-malam', 'focus' => '50% 50%', 'initials' => 'MG', 'at' => '2027-12-10T19:00:00+08:00', 'times' => ['19.00', '20.00', '21.00', '22.30']],
        'gathering' => ['design' => 'gerbang-nur', 'image' => 'nasi', 'focus' => '50% 50%', 'initials' => 'RT', 'at' => '2027-03-20T12:00:00+08:00', 'times' => ['12.00', '12.30', '13.30', '16.00']],
    ],
    // Reka bentuk di laman utama dan di kepala katalog. Semua kad lain datang terus daripada public/koleksi-kad.
    'card_designs' => ['songket', 'payung-madinah', 'gerbang-nur', 'wisteria', 'belon-pesta', 'malam-kristal'],
    // Tiga kad pilihan dalam menu "Kad digital".
    'card_picks' => ['payung-madinah', 'mawar-senja', 'emas-hitam'],
    'card_showcase' => ['mawar-senja', 'payung-madinah', 'kolam-cahaya', 'emas-hitam', 'belon-pesta'],

    // Pakej kamera yang boleh ditambah pada kad. Kad jadi percuma apabila salah satu diambil.
    'camera_plans' => ['basic', 'double'],

    // Harga dalam RM. Isi 'was' hanya jika harga itu pernah benar-benar dikenakan. 'days' ialah tempoh galeri
    // dan 'events' bilangan majlis. Semuanya boleh diubah dalam panel admin, Camera packages.
    'plans' => [
        'basic' => ['price' => 99, 'was' => null, 'days' => 90, 'events' => 1, 'route' => 'tempah', 'features' => 5],
        'double' => ['price' => 149, 'was' => null, 'days' => 120, 'events' => 2, 'route' => 'tempah', 'features' => 5],
        // Kamera sahaja, untuk acara tanpa kad. Selagi belum disimpan dalam panel admin, harga dan tempohnya mengikut pakej Asas.
        // 'names' menggantikan nama asal dalam lang/*.json, dan 'on' menutup jualannya di seluruh laman.
        'camera' => ['price' => 99, 'was' => null, 'days' => 90, 'events' => 1, 'route' => 'tempah.kamera', 'features' => 5, 'on' => true, 'names' => ['ms' => null, 'en' => null, 'zh' => null]],
        'corporate' => ['price' => 499, 'was' => null, 'days' => 180, 'events' => 5, 'route' => 'korporat', 'features' => 3],
    ],
    // Tempahan yang tidak dibayar dibatalkan secara automatik selepas tempoh ini.
    'order_days' => 7,

    // Polisi bayaran balik: hari selepas bayaran untuk menukar fikiran, dan hari selepas majlis untuk melaporkan masalah.
    'refund_days' => 7,
    'claim_days' => 14,

    // Harga kad yang sudah dibayar ditolak daripada harga kamera apabila kamera ditambah kemudian.
    'card_credit' => true,

    'recommended_plan' => 'basic',

    // Tambahan yang boleh dijual bersama pakej. Dimatikan sehingga harganya ditetapkan dalam panel admin.
    'addons' => [
        'hall' => ['price' => null, 'on' => false],
        'extend' => ['price' => null, 'on' => false, 'days' => 90],
        'print' => ['price' => null, 'on' => false],
        // Harga cadangan. Ia belum dijual sehingga dihidupkan dalam panel admin.
        'video' => ['price' => 39, 'on' => false],
    ],

    // Tona filem yang ditawarkan kepada tetamu. Rupanya ditetapkan oleh [data-tone] dalam app.css.
    'tones' => ['warm', 'classic', 'mono'],

    // Had kamera tetamu. 'shots' ialah bilangan gambar paling banyak yang boleh ditetapkan bagi setiap tetamu (lajurnya memuatkan hingga 255). 'most' ialah jumlah fail satu majlis, supaya pautan yang tersebar tidak memenuhi storan.
    'camera' => ['shots' => 200, 'voices' => 3, 'seconds' => 30, 'wish' => 100, 'most' => 10000, 'late_days' => 7,
        // Kesan "Cantik" dalam telefon tetamu. CAMERA_RETOUCH=false menutupnya di semua acara tanpa mengubah kamera.
        'retouch' => env('CAMERA_RETOUCH', true)],

    // Peta pada pemilih lokasi, percuma dan tanpa kunci API. Kedua-duanya milik OpenStreetMap, yang membenarkan penggunaan kecil
    // sahaja dan tidak menjamin perkhidmatannya. Hanya tuan rumah yang memuatkannya, bukan tetamu. Untuk bertukar penyedia, ubah alamatnya.
    'map' => [
        'tiles' => env('MAP_TILES', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'search' => env('MAP_SEARCH', 'https://nominatim.openstreetmap.org/search'),
        'countries' => 'my,sg,bn',
    ],

    // Selepas tempoh album tamat, gambar disimpan 'grace' hari lagi sebelum dipadam. Tuan rumah diberi amaran melalui e-mel
    // dahulu, lihat app/Support/AlbumLife.php. Boleh diubah dalam panel admin, Settings.
    'album' => ['delete' => true, 'grace' => 30],

    // Nilai permulaan pelan dewan: kerusi bagi setiap jenis meja, penanda yang ditawarkan dan peraturan meja VIP.
    'floor' => [
        'round_seats' => 10,
        'half_seats' => 6,
        'square_seats' => 8,
        'long_seats' => 12,
        'markers' => ['pelamin', 'buffet', 'cake', 'entrance'],
        'seat_numbers' => true,
        'lock_reserved' => true,
    ],

    'payments' => ['FPX', 'DuitNow QR', 'Visa', 'Mastercard', 'TNG eWallet', 'GrabPay', 'ShopeePay'],

    // Testimoni sebenar sahaja: ['name' => '', 'event' => '', 'quote' => '', 'image' => 'meja']
    // Seksyen testimoni disembunyikan selagi senarai ini kosong.
    'testimonials' => [],

    // Gambar contoh, Flickr CC BY 2.0. Ganti dengan gambar sendiri sebelum pelancaran.
    'credits' => json_decode(file_get_contents(resource_path('data/image-credits.json')), true),
];
