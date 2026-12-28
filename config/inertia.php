<?php

/*
 | Hanya panel admin menggunakan Inertia. Nilai lain mengikut lalai pakej.
 */
return [

    // cPanel tidak menjalankan pelayan Node, dan panel admin tidak perlu dibaca enjin carian.
    'ssr' => ['enabled' => false],

    'pages' => [
        'ensure_pages_exist' => true,
        'paths' => [resource_path('js/admin/pages'), resource_path('js/customer/pages')],
        'extensions' => ['tsx'],
    ],

    'testing' => ['ensure_pages_exist' => true],

];
