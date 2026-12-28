# e-majlis

Kamera tetamu dan album majlis. Repositori ini mengandungi laman utama dalam English, BM dan 中文, serta panel admin di domainnya sendiri (`portal.`).

Laravel 13 (PHP 8.3 ke atas) dan Vite. Laman utama: Blade, Tailwind CSS 4 dan Alpine.js. Panel admin: React, TypeScript dan Inertia.

## Jalankan di komputer

```sh
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run build
php artisan serve
```

Selagi kunci CHIP belum diisi, `CHIP_SIMULATE=true` dalam `.env` membuka halaman bayaran ujian, jadi seluruh tempahan boleh dicuba tanpa akaun CHIP. Bayaran itu ditanda ujian, dan halaman ini tidak pernah aktif apabila `APP_ENV=production`.

Ujian: `php artisan test`. Semakan TypeScript: `npm run types`.

Panel admin dibuka di `http://portal.localhost:8000`, dan laman awam di `http://localhost:8000`.

## Domain, pautan dan bahasa

| Alamat | Untuk |
| :--- | :--- |
| `www.e-majlis.my` | Laman utama. Tanpa `www` dibawa ke sini |
| `www.e-majlis.my/login` | Pelanggan |
| `www.e-majlis.my/k/...` | Tetamu, dalam bahasa kad |
| `portal.e-majlis.my` | Panel admin (`ADMIN_HOST`, atau `portal.` + domain `APP_URL`) |

- Kedua-dua domain memakai folder `public` yang sama. Laman awam tidak dibuka di domain panel, dan sebaliknya.
- Semua alamat dalam bahasa Inggeris. Nama laluan dalam kod kekal, contohnya `lroute('log-masuk')` menghasilkan `/login`.
- Bahasa asal (English) tiada awalan. Bahasa lain memakai `/ms`, `/zh` atau `/en`. Tukar bahasa asal dalam Settings, tab Languages.
- Dashboard dan e-mel mengikut bahasa yang dipilih oleh setiap pelanggan.

## Panel admin

Daftarkan Administrator pertama, kemudian buka pautan yang dipaparkan untuk memilih kata laluan:

```sh
php artisan admin:create
```

Arahan yang sama dengan e-mel yang sama memulihkan akses jika Administrator terlupa kata laluan.

- Bahasa lalai ialah English. Setiap staf boleh memilih BM.
- Akaun staf (`staff`) berasingan daripada akaun pelanggan (`customers`). Pelanggan yang didaftarkan oleh staf mendapat kata laluan melalui butang Login link pada halamannya.
- Menu, tab dan matrix kebenaran datang daripada `config/admin.php`. Tukar `ready` kepada `true` apabila sesuatu modul siap.
- Settings dan Integrations disimpan dalam jadual `settings` dan mengatasi nilai `.env` melalui `app/Support/Settings.php`. Kod lain hanya membaca `config()`.
- Kunci CHIP, R2, SMTP dan WhatsApp disulitkan dengan `APP_KEY`. Jika `APP_KEY` ditukar, kunci itu perlu dimasukkan semula.
- `storage/app/private/settings.json` ialah salinan jadual `settings` supaya laman utama tidak memerlukan pangkalan data. Padam fail itu selepas memulihkan pangkalan data daripada sandaran, dan ia dibina semula.
- Kad dan tema yang diubah dalam panel disimpan dalam `public/koleksi-kad-panel/` (tidak masuk git) dan mengatasi `public/koleksi-kad/`. Folder ini perlu disandarkan bersama pangkalan data.
- Wang disimpan dalam sen. Semua perubahan status tempahan dan bayaran melalui `app/Support/Sales.php`.
- Hak sesuatu majlis (kamera, tempoh album, skrin dewan) dikira semula daripada tempahan berbayar oleh `Event::refreshRights()`.
- Bayaran ujian CHIP ditanda `is_test` dan tidak dikira dalam angka jualan di Overview.
- Setiap laluan dalam `routes/admin.php` menyemak kebenaran di pelayan melalui `can.do:modul.tindakan`.
- Setiap perubahan data mesti direkodkan dengan `App\Support\Audit`.

## Di mana mengubah apa

| Perkara | Fail |
| :--- | :--- |
| Teks tiga bahasa | `lang/ms.json`, `lang/en.json`, `lang/zh.json` |
| Kad digital: reka bentuk, harga dan warna | `public/koleksi-kad/`, lihat [README](public/koleksi-kad/README.md) |
| Nama sistem kamera | `camera.name` dalam `lang/*.json` |
| Harga pakej kamera, kaedah bayaran, testimoni | `config/site.php` |
| Nama syarikat, SSM, alamat, WhatsApp | `SITE_*` dalam `.env` |
| Seksyen laman utama | `resources/views/components/marketing/` |
| Warna, fon dan animasi | `resources/css/app.css` |
| Kamera demo dan interaksi | `resources/js/` |
| Laluan awam tanpa sesi | `routes/marketing.php` |
| Tempahan dan akaun pelanggan | `routes/web.php`, `app/Http/Controllers/Customer/`, `resources/views/customer/` |
| Dashboard pelanggan: rupa dan halaman | `resources/css/dash.css`, `resources/views/customer/`, `resources/views/components/customer/` |
| Kad sebenar dan RSVP tetamu (`/k/...`) | `app/Http/Controllers/CardPageController.php`, `resources/views/kad/` |
| Kamera tetamu (`/k/.../kamera`) dan album yang mereka lihat | `app/Http/Controllers/CameraController.php`, `resources/js/kamera.js`, `resources/css/kamera.css`, `resources/views/kad/` |
| Simpanan gambar, tona filem dan ZIP | `app/Support/Album.php` |
| Pilihan gambar setiap tetamu dan had album | `camera` dalam `config/site.php` |
| Pelan meja, dikongsi oleh admin dan pelanggan | `resources/js/admin/floor.tsx`, `resources/js/admin/floor-plan.ts`, `app/Support/FloorItems.php`, `app/Support/Seating.php` |
| Panel admin: skrin, rupa dan teks | `resources/js/admin/`, `resources/css/admin.css`, `lang/{en,ms}/admin.php` |

Maklumat syarikat yang kosong dipaparkan dalam kurungan siku, contohnya `[No. SSM]`.

## Belum siap

- Panel admin: hanya Promotions belum dibina.
- CHIP, R2, SMTP dan WhatsApp belum pernah diuji dengan akaun sebenar. Masukkan kuncinya dalam Integrations. Selagi SMTP belum disambungkan, pautan jemputan staf, resit dan balasan tiket perlu disalin dan dihantar sendiri.
- Dashboard pelanggan: urus bersama dan skrin dewan belum ada. Tanpa kamera, pelanggan hanya boleh bertukar kepada kad yang sama harga atau lebih murah.
- E-mel pelanggan belum disahkan semasa mendaftar.
- Halaman korporat, rakan niaga, semakan tempahan, hubungi dan polisi masih halaman "sedang disediakan" (`site.upcoming`).
- Nota suara di laman utama masih paparan contoh. Rakaman sebenar ada dalam kamera tetamu.
- Kamera tetamu diuji dengan Chromium sahaja, belum dengan iPhone dan telefon Android sebenar.
- Gambar tidak dipadam secara automatik selepas tempoh album tamat. Tetamu tidak lagi boleh melihatnya, tetapi tuan rumah masih boleh.
- Babak hero ialah animasi, menunggu video sebenar.
- Gambar ialah contoh daripada Flickr (CC BY 2.0, kredit di kaki laman). Ganti sebelum pelancaran.
- Testimoni disembunyikan sehingga ada yang sebenar.

## cPanel

Tetapkan document root kedua-dua domain kepada folder `public` yang sama. `public/build` tidak disimpan dalam Git, jadi jalankan `npm run build` di pelayan atau muat naik folder itu selepas membinanya.
Tetapkan `APP_URL` kepada alamat sebenar laman, iaitu `https://www.e-majlis.my`. Pautan kata laluan dalam e-mel dibina daripadanya.
Selepas mengubah `.env`, jalankan `php artisan optimize`.
Tambah satu cron job setiap minit supaya tempahan yang tidak dibayar dibatalkan, rekod webhook lama dibuang dan fail album yang tertinggal dibersihkan:

```sh
* * * * * cd /home/AKAUN/e-majlis && php artisan schedule:run >/dev/null 2>&1
```

Kamera tetamu hanya terbuka pada alamat HTTPS, kerana pelayar menyekat kamera pada HTTP. Sambungan PHP `gd`, `exif` dan `fileinfo` diperlukan.

Gambar tetamu disimpan dalam `storage/app/private/majlis/` sehingga R2 disambungkan dan lulus ujian dalam Integrations. Selepas itu gambar baharu terus ke R2, dan gambar lama kekal boleh dibuka di pelayan. Anggarkan 1 hingga 5 MB bagi setiap gambar. Telefon mengecilkan gambar mengikut `upload_max_filesize`, jadi naikkan had PHP kepada `upload_max_filesize=8M` dan `post_max_size=10M` untuk gambar yang lebih tajam.

Selepas domain sudah HTTPS, buka Integrations, tab CHIP. Isi API key dan Brand ID, uji sambungan, kemudian tekan Connect now dalam kotak Webhook. Satu tekan mendaftarkan webhook dengan CHIP. Webhook yang dicipta sendiri dalam portal CHIP boleh dipakai dengan menampal Public Key-nya. Ulang langkah webhook apabila bertukar daripada kunci ujian kepada kunci sebenar.
Jalankan `php artisan migrate --force` selepas setiap kemas kini, dan gunakan `SESSION_SECURE_COOKIE=true` apabila domain sudah HTTPS.
Jika domain melalui proksi Cloudflare, tetapkan proksi dipercayai dahulu (`trustProxies` dalam `bootstrap/app.php`), supaya log dan had log masuk melihat IP sebenar.
