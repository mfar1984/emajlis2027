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
| `www.emajlis.my` | Laman utama. Tanpa `www` dibawa ke sini |
| `www.emajlis.my/login` | Pelanggan |
| `www.emajlis.my/k/...` | Tetamu, dalam bahasa kad |
| `www.emajlis.my/screen/...` | Skrin dewan pada projektor, dengan alamat rahsia yang boleh ditukar oleh tuan rumah |
| `portal.emajlis.my` | Panel admin (`ADMIN_HOST`, atau `portal.` + domain `APP_URL`) |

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

Jika telefon dan kod pemulihan hilang, matikan pengesahan dua langkah akaun itu dari Terminal, kemudian log masuk dengan kata laluan sahaja:

```sh
php artisan admin:reset-2fa nama@contoh.my
```

- Bahasa lalai ialah English. Setiap staf boleh memilih BM.
- Akaun staf (`staff`) berasingan daripada akaun pelanggan (`customers`). Pelanggan yang didaftarkan oleh staf mendapat kata laluan melalui butang Login link pada halamannya.
- Settings, tab Staff sign-in menetapkan had cubaan log masuk, log keluar automatik dan peraturan kata laluan staf. Setiap staf menghidupkan pengesahan dua langkah sendiri dalam My account. Kodnya dalam `app/Support/TwoFactor.php`.
- Settings, tab API security: kata laluan staf diminta sebelum kunci API diubah, Administrator diberitahu melalui e-mel, dan semua sambungan disemak setiap hari (`php artisan integrations:check`).
- Settings, tab Attacks: `app/Http/Middleware/Guard.php` mengenali suntikan, skrip dan pencarian pintu belakang, dan `app/Support/Firewall.php` mengira serta menyekat alamatnya. Senarai sekatan dibaca daripada `storage/app/private` pada setiap permintaan, bukan pangkalan data. Ini lapisan tambahan; pertanyaan yang diikat, paparan yang dilepaskan dan CSRF tetap perlindungan sebenar.
- Sekatan automatik tidak mengenai alamat yang digunakan staf untuk log masuk dalam 30 hari lepas, alamat dalaman dan Cloudflare. `/chip/webhook` tidak pernah disekat. Jika anda sendiri tersekat, jalankan `php artisan firewall:open ALAMAT`, atau tanpa alamat untuk membuka semuanya.
- Menu, tab dan matrix kebenaran datang daripada `config/admin.php`.
- Settings dan Integrations disimpan dalam jadual `settings` dan mengatasi nilai `.env` melalui `app/Support/Settings.php`. Kod lain hanya membaca `config()`.
- Kunci CHIP, R2, SMTP dan WhatsApp disulitkan dengan `APP_KEY`. Jika `APP_KEY` ditukar, kunci itu perlu dimasukkan semula.
- `storage/app/private/settings.json` ialah salinan jadual `settings` supaya laman utama tidak memerlukan pangkalan data. Padam fail itu selepas memulihkan pangkalan data daripada sandaran, dan ia dibina semula.
- Kad dan tema yang diubah dalam panel disimpan dalam `public/koleksi-kad-panel/` (tidak masuk git) dan mengatasi `public/koleksi-kad/`. Folder ini perlu disandarkan bersama pangkalan data.
- Logo, ikon tab dan gambar perkongsian dimuat naik dalam Settings, tab General. Ia dilukis semula dan disimpan dalam `public/jenama/` (tidak masuk git), jadi sandarkan folder ini juga. SVG tidak diterima kerana ia boleh membawa skrip.
- Wang disimpan dalam sen. Semua perubahan status tempahan dan bayaran melalui `app/Support/Sales.php`.
- Hak sesuatu majlis (kamera, tempoh album, skrin dewan) dikira semula daripada tempahan berbayar oleh `Event::refreshRights()` bersama apa yang dibuka oleh staf (`given_plan`, `given_days`, `given_hall`).
- Staf dengan kebenaran `events.edit` dan `orders.add` boleh membuka pakej dan skrin dewan tanpa tempahan, dalam halaman majlis. Ia direkod dalam Logs dan tidak dikira sebagai jualan. Apa yang sudah dibayar hanya ditarik balik melalui pulangan wang.
- Bayaran ujian CHIP ditanda `is_test` dan tidak dikira dalam angka jualan di Overview.
- Setiap laluan dalam `routes/admin.php` menyemak kebenaran di pelayan melalui `can.do:modul.tindakan`.
- Setiap perubahan data mesti direkodkan dengan `App\Support\Audit`.

## Di mana mengubah apa

| Perkara | Fail |
| :--- | :--- |
| Teks tiga bahasa | `lang/ms.json`, `lang/en.json`, `lang/zh.json` |
| Terma, polisi privasi dan bayaran balik | `lang/{ms,en,zh}/polisi.php`. Tempoh bayaran balik: `refund_days` dan `claim_days` dalam `config/site.php` |
| Halaman hubungi, korporat, rakan niaga dan semakan tempahan | `resources/views/marketing/` |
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
| Rupa dan isi kad yang dipilih pelanggan dalam Studio: fon, latar, warna, cara buka, butang tengah, galeri | `app/Support/CardLook.php` (pilihan, had dan semakan), `resources/js/studio.js`, `resources/views/customer/edit.blade.php`, `resources/views/components/kad/`. Fail fon: `resources/css/huruf.css` |
| Studio yang sama untuk staf (`/events/.../studio` dalam panel admin) | `app/Http/Controllers/Admin/EventStudioController.php`, `resources/views/components/customer/staf.blade.php` |
| Rupa asal setiap rekaan dalam Digital cards, dan salinan rupa lama untuk kad yang sudah aktif | `app/Support/CardStudio.php`, `CardCatalog::keep()`, `events.card_version`. Salinan disimpan dalam `public/koleksi-kad-panel/_lama/` dan tidak boleh dipadam |
| Kad tetamu turun sendiri selepas dibuka: masa menunggu dan kelajuan | `DRIFT` dalam `resources/js/widgets.js` |
| Pemilih lokasi majlis: peta, carian dan pautan Google Maps | `resources/views/components/customer/place.blade.php`, `resources/js/tempat.js`, `resources/js/peta.js`, `app/Support/MapPlace.php`. Penyedia peta: `map` dalam `config/site.php` |
| Kamera tetamu (`/k/.../kamera`) dan album yang mereka lihat | `app/Http/Controllers/CameraController.php`, `resources/js/kamera.js`, `resources/css/kamera.css`, `resources/views/kad/` |
| Paparan kamera tetamu yang memenuhi skrin, kawalan yang terapung di atasnya dan susunan telefon melintang. Gambar disimpan seperti yang kelihatan pada skrin | `.km-penuh` dalam `resources/css/kamera.css`, `seen()` dalam `resources/js/kamera/booth.js` |
| Semakan nama pada kamera tetamu: satu nama untuk satu telefon dalam satu acara. Tetamu boleh mengesahkan nama itu miliknya, dan kamera tetap dibuka jika talian terputus | `app/Support/GuestName.php`, `free()` dalam `resources/js/kamera.js` |
| Paparan bersih kamera tetamu: butang selain butang ambil gambar muncul apabila skrin disentuh, dan peringatan pertama muncul sekali sahaja pada setiap telefon | `bare`, `touched()`, `REST` dan `REMIND` dalam `resources/js/kamera.js`, `data-bersih` dalam `resources/css/kamera.css` |
| Kamera tetamu bermula dengan Original: tanpa tona dan tanpa kesan Cantik, sehingga tetamu memilihnya sendiri. Jika tuan rumah menetapkan satu tona, hanya tona itu dipakai | `tones()` dalam `app/Support/Album.php`, `wake()` dalam `resources/js/kamera.js` |
| Kesan "Cantik" pada kamera tetamu: tahap dan nilai asalnya (`LEVELS`), enjin wajah dan modelnya | `resources/js/kamera/kesan.js`, `resources/js/kamera/enjin.js`, `resources/mesin/`. Matikan di semua acara dengan `CAMERA_RETOUCH=false` |
| Cap nama, tarikh dan masa di tepi gambar tetamu (`events.photo_stamp`): rupa dan tempatnya | `resources/js/kamera/cap.js`, `stamp()` dalam `app/Support/Album.php` |
| Ucapan pada kamera acara tanpa kad (`media.wish`): ditanya selepas setiap gambar dan boleh dilangkau, disimpan pada gambar itu sahaja, dan muncul di skrin dewan sebelum nama tetamu. Suisnya ialah Show wishes (`events.screen_wishes`) | `Event::takesWishes()`, `offer()`, `say()` dan `release()` dalam `resources/js/kamera.js`, `says()` dalam `resources/js/skrin/gaya.js`, `Album::wishes()` |
| Butang kongsi dengan frame acara dan logo skrin dewan (`events.photo_share`), dan empat reka bentuknya (`events.photo_frame`) | `STYLES` dalam `resources/js/kamera/kongsi.js`, `app/Support/ShareFrame.php`, pratonton `public/images/frame-*.webp` |
| Flash: lampu telefon semasa mengambil gambar atau kekal hidup, dan cahaya skrin untuk kamera depan | `shine()` dalam `resources/js/kamera.js`, `.km-cahaya` dan `data-cerah` dalam `resources/css/kamera.css` |
| Zoom kamera tetamu: cubit atau slider di kanan, zoom telefon jika ada, dan had zoom digital supaya gambar tidak kabur | `resources/js/kamera/zum.js`, `zoomTo()` dalam `resources/js/kamera.js` |
| Photo booth 4 gambar: susunan 2 × 2 dan kiraannya, serta jalur yang dikongsi | `resources/js/kamera/booth.js`, `strip()` dalam `resources/js/kamera/kongsi.js` |
| Skrin dewan (`/screen/...`) dan kawalannya | `app/Support/HallScreen.php`, `app/Http/Controllers/ScreenController.php`, `app/Http/Controllers/Customer/ScreenController.php`, `resources/js/skrin.js`, `resources/js/skrin/` (gaya, bar dan panel tetapan), `resources/js/papan.js`, `resources/css/skrin.css`, `resources/css/skrin-gaya.css` |
| Acara kamera sahaja, tanpa kad (`/book/camera`, `events.camera_only`): pakej, jenis acara, borang dan tetapan permulaan. Nama, harga dan jualannya diubah dalam panel admin, Camera packages. Jenis `lain` ditaip sendiri (`events.type_name`, `Event::typeName()`) dan boleh dipilih untuk majlis berkad juga | `plans.camera` dan `camera_occasions` dalam `config/site.php`, `app/Support/EventForm.php`, `resources/views/customer/*camera*.blade.php` |
| Video ringkasan (`/events/.../video`): susunan babak dan lukisan (`lukis.js`), pilihan automatik (`pilih.js`), rentak lagu (`lagu.js`) dan fail MP4 (`rakam.js`) | `app/Support/Recap.php`, `app/Http/Controllers/Customer/RecapController.php`, `resources/js/ringkasan.js`, `resources/js/video/` |
| Nota suara tetamu, dan suisnya bagi setiap acara (`events.voice_on`) | `record()` dalam `resources/js/kamera.js`, `store()` dalam `app/Http/Controllers/CameraController.php` |
| Simpanan gambar, tona filem dan ZIP | `app/Support/Album.php` |
| Masa kamera dibuka dan ditutup bagi setiap acara (`events.camera_from`, `camera_until`, `camera_closed_at`), dan butang tutup, buka semula dan lanjutkan. Kosong bermaksud 12 pagi hari acara hingga 12 tengah hari esoknya | `app/Support/CameraHours.php`, `Event::cameraState()`, `resources/views/components/customer/camera-hours.blade.php`, `HoursCard` dalam `resources/js/admin/event-settings.tsx` |
| Had paling tinggi bagi gambar setiap tetamu (tuan rumah menaip bilangannya sendiri) dan had album | `camera` dalam `config/site.php` |
| Pengesahan e-mel pelanggan | `app/Support/EmailVerification.php`, `app/Notifications/VerifyEmail.php`, `resources/views/customer/verify.blade.php` |
| Pelan meja, dikongsi oleh admin dan pelanggan | `resources/js/admin/floor.tsx`, `resources/js/admin/floor-plan.ts`, `app/Support/FloorItems.php`, `app/Support/Seating.php` |
| Panel admin: skrin, rupa dan teks | `resources/js/admin/`, `resources/css/admin.css`, `lang/{en,ms}/admin.php` |

Maklumat syarikat yang kosong dipaparkan dalam kurungan siku, contohnya `[No. SSM]`.

## Kod promo dan rujukan

- Kod dicipta dalam menu Promotions. Pelanggan memasukkannya semasa memilih pakej, menambah kamera, membeli skrin dewan, atau pada halaman tempahan yang belum dibayar. Staf boleh memasukkannya semasa mencipta tempahan.
- Satu tempahan menerima satu kod. Kad yang percuma dengan kamera kekal percuma, dan kod hanya menolak harga yang benar-benar dibayar.
- Apabila kamera ditambah kemudian, hanya jumlah yang benar-benar dibayar untuk kad ditolak daripada harga kamera.
- Tempahan belum bayar memegang satu penggunaan kod, dan melepaskannya apabila tempahan itu dibatalkan atau dipulangkan.
- Tab Referrals mengira ganjaran bagi setiap tempahan berbayar yang memakai kod pelanggan atau rakan niaga. Wangnya dibayar sendiri, kemudian direkodkan di situ. Bayaran ujian tidak dikira.
- Semakan dan kiraan berada dalam `app/Support/Promotions.php`.

## Skrin dewan

- Dijual sebagai tambahan Hall display. Tetapkan harga dan hidupkannya dalam Camera packages, tab Add-ons. Sebelum itu, pelanggan hanya melihat contoh dan butang untuk menghubungi kami.
- Skrin bertanya kepada pelayan setiap 4 saat, jadi tiada proses yang perlu sentiasa berjalan di cPanel.
- Gambar yang disorok atau dipadam hilang dari skrin pada pertanyaan seterusnya. Nota suara tidak dipaparkan.
- Gambar baharu memintas gambar yang sedang dipaparkan, biasanya dalam beberapa saat selepas dihantar. Beberapa gambar baharu ditunjukkan satu demi satu mengikut turutan masuk, kemudian gambar yang dipintas kembali dan tayangan bersambung. Semua gambar majlis berada dalam pusingan itu.
- Ada sembilan gaya: tali lampu, tirai songket, album pengantin, dinding Polaroid, roll filem, taman bunga, langit malam, bunga api (countdown) dan lampu stadium (hari sukan). Bunga api dan konfeti dilukis oleh `skrin/kilau.js`. Kekalkan kilatan yang lembut dan jarang (bukan lebih daripada kira-kira dua kali sesaat) kerana kelipan laju boleh mencetuskan sawan. Gaya baharu memerlukan entri dalam `HallScreen::STYLES`, `skrin/gaya.js`, `skrin-gaya.css`, `components/skrin/gaya.blade.php` dan fail bahasa. Tuan rumah atau staf memilihnya (`screen_style`), dan skrin yang sedang dibuka bertukar dalam beberapa saat.
- Tuan rumah atau staf boleh meletakkan latar sendiri dan sehingga 12 logo di atas mana-mana gaya, dan mengalihkan atau menutup tulisan acara (`events.screen_decor`, `app/Support/ScreenDecor.php`, `resources/js/hiasan.js`). Kedudukan logo ialah peratus ruang yang tinggal, jadi logo tidak terkeluar pada skrin yang berbeza nisbahnya. Gaya baharu mesti menyorokkan pemandangannya apabila `data-latar` ada; lihat bahagian "Latar dan logo tuan rumah" dalam `skrin-gaya.css`.
- Panel Tetapan di sebelah kanan sama bagi setiap gaya. Ia menukar gaya, latar, masa, muzik, kod QR, bahasa dan logo untuk komputer itu sahaja. Nilainya disimpan dalam pelayar, tidak dihantar ke pelayan. Gaya yang dipilih di skrin kekal sehingga tuan rumah memilih gaya lain.
- Muzik datang daripada menu Songs, dengan lesen yang masih sah, atau fail daripada komputer dewan itu sendiri.
- Cabutan bertuah dimulakan oleh tuan rumah, pembantunya atau staf (`/screen/draw`, `app/Support/Draws.php`, `skrin/cabutan.js`). Pelayan memilih pemenang; skrin hanya memainkan animasinya. Setiap telefon mendapat satu peluang tanpa mengira jumlah gambar, dan telefon yang menang tidak dipilih lagi (`lucky_draws`). Hanya gambar yang boleh dipaparkan di skrin dikira. Nama pemenang dipadam bersama gambar album.
- Alamatnya boleh dibuka sebelum hari majlis untuk menguji projektor, dan ditutup tengah hari selepas hari majlis, atau bersama kamera jika kamera dijadualkan terbuka lebih lama.
- Acara jenis Countdown tahun baru memaparkan kiraan detik ke tengah malam pada penghujung hari acara (`Event::countsTo()`). Sepuluh saat terakhir memenuhi skrin. Tarikhnya mesti 31 Disember: borang menolak 26 hingga 30 Disember dan 1 Januari. Jika tarikh dibetulkan, skrin yang sedang terbuka mengikutnya sendiri.

## Video ringkasan

- Dijual sebagai tambahan Recap video. Ubah harganya (cadangan RM39) dan hidupkannya dalam Camera packages, tab Add-ons. Sebelum itu, pelanggan tidak melihatnya. Staf boleh membukanya untuk satu majlis tanpa tempahan.
- Tuan rumah (Tetapan kamera) dan staf (kad Kamera dan album) boleh menutupnya bagi satu acara dengan `events.recap_show`. Hak yang sudah dibeli kekal.
- MP4 dibina dalam pelayar tuan rumah dengan WebCodecs (pustaka `mediabunny`), jadi pelayan tidak membina atau menyimpan video. Pelayan hanya menghantar gambar dan mengingati pilihan mereka (`events.recap`).
- Sebelum membayar, tuan rumah melihat pratonton gambar mereka sendiri dengan tulisan "Contoh". Gambar penuh hanya dihantar selepas dibayar.
- Kegemaran masuk dahulu, kemudian gambar yang tajam dan cukup cahaya dari seluruh majlis. Gambar yang disorok atau dipadam tidak pernah masuk, dan gambar yang dibuang dari skrin dewan hanya masuk jika tuan rumah memilihnya sendiri.
- Hanya lagu dengan lesen yang masih sah ditawarkan. Tuan rumah menyimpan dan berkongsi video itu, jadi lesennya mesti membenarkan lagu dipakai dalam video.
- Gambar R2 dihantar melalui pelayan sendiri, kerana pelayar mengunci kanvas yang melukis gambar dari domain lain.
- Memerlukan pelayar yang boleh mengekod H.264: Chrome, Edge atau Safari terkini. Pelayar tanpa pengekod AAC memuat turun pengekod tambahan kira-kira 300 KB.

## Pelan dewan

- Percuma untuk setiap majlis, dengan atau tanpa kamera. Pelanggan dan orang yang dijemputnya menyusunnya. Staf dengan kebenaran `events.edit` boleh mengubah pelan yang sama dalam tab Seating, dan staf lain hanya melihatnya.
- Meja, penanda dan tag boleh dinamakan apa sahaja, hingga 40 huruf. Warna meja disenaraikan dalam `FloorItems::COLOURS` dan `TONES` dalam `floor-plan.ts`; kedua-duanya mesti sama.
- Setiap orang dalam satu jemputan mempunyai kerusinya sendiri, dalam `rsvps.places`, dan boleh duduk di meja yang berlainan daripada keluarganya. Apabila jawapan RSVP berubah, setiap nama kekal di kerusinya dan nama baharu belum duduk.

## E-mel

- E-mel hanya keluar melalui SMTP yang diisi dalam Integrations, tab SMTP. Selagi ia kosong, tiada e-mel dihantar.
- Butang Send a test email di tab itu menghantar e-mel sebenar ke alamat yang ditaip, dan menunjukkan sebabnya jika gagal. Penerimanya direkodkan dalam Logs. Test now hanya log masuk ke pelayan e-mel tanpa menghantar apa-apa.
- Pelanggan menerima pautan pengesahan semasa mendaftar dan selepas menukar e-mel. Pautan itu sah selama 3 hari.
- Staf boleh menghantar pautan itu dengan butang Send confirmation email di halaman pelanggan. Butang Mark as confirmed di sebelahnya menanda e-mel sebagai sah tanpa menghantar apa-apa. Kedua-duanya direkodkan dalam Logs.
- Semua e-mel dihantar terus semasa atau sejurus selepas permintaan melalui `app/Support/Post.php`, tanpa queue. Hanya amaran pemadaman album dan semakan sambungan harian yang memerlukan cron.
- Setiap e-mel direkodkan dalam Logs, tab Emails, dan 10 yang terakhir pada halaman pelanggan (`mail_records`). Isi dan pautannya tidak disimpan, dan rekod dibuang selepas 90 hari. Sent bermaksud pelayan e-mel menerimanya, bukan bahawa ia sampai ke peti masuk.
- Pengesahan ini hanya peringatan. Pelanggan yang belum mengesahkan e-mel masih boleh membayar dan mengurus majlis, dan peringatan tidak muncul selagi SMTP belum disambungkan.

## Penghujung album

- Apabila tempoh album tamat, tetamu tidak lagi boleh melihatnya. Gambar disimpan sekurang-kurangnya 30 hari lagi untuk tuan rumah, kemudian gambar dan nota suara dipadam terus. Kad, RSVP dan ucapan bertulis kekal.
- Tuan rumah menerima dua e-mel: 14 hari sebelum tempoh album tamat, dan sekurang-kurangnya 7 hari sebelum pemadaman. Jika e-mel tidak dapat dihantar atau alamatnya belum disahkan, tiada apa-apa dipadam.
- Ubah 30 hari itu, atau matikan pemadaman, dalam Settings, tab Albums. Untuk satu majlis sahaja, lanjutkan album atau pilih Never delete the photos pada halaman majlis itu.
- Dijalankan oleh `php artisan album:expire` pada 10 pagi dan 4 petang melalui cron job di bawah. Peraturannya dalam `app/Support/AlbumLife.php`.

## Urus bersama

- Pemilik menjemput pasangan atau keluarga di halaman Manage together. Pautan jemputan sah 7 hari, sekali guna, dan dihantar sendiri melalui WhatsApp. Ruang e-mel muncul apabila SMTP disambungkan.
- Tiga peranan: semua, tetamu dan meja, atau lihat sahaja. Halaman bagi setiap peranan disenaraikan dalam `app/Models/EventHelper.php`; laluan baharu di bawah `events/{event}` tertutup kepada pembantu sehingga ditambah di situ.
- Bayaran, pembelian dan senarai pembantu hanya untuk pemilik. Akses disemak pada setiap permintaan oleh `OwnEvent`, jadi pembantu yang dibuang terus terkeluar.
- Aktiviti terkini direkodkan selagi majlis ada pembantu, dan dipadam selepas 6 bulan.

## Belum siap

- Skrin dewan diuji dengan Chromium sahaja, belum dengan projektor dan TV sebenar. Pelayar dalam TV lama mungkin tidak menyokongnya, jadi gunakan komputer yang disambung ke TV.
- Video ringkasan diuji dengan Chromium sahaja, belum dengan iPhone dan telefon Android sebenar, dan belum dengan gambar dalam R2.
- CHIP, R2, SMTP dan WhatsApp belum pernah diuji dengan akaun sebenar. Masukkan kuncinya dalam Integrations. Selagi SMTP belum disambungkan, pautan jemputan staf, resit dan balasan tiket perlu disalin dan dihantar sendiri.
- Dashboard pelanggan: sebelum bayar, pelanggan boleh bertukar kepada kad yang sama harga atau lebih murah daripada tempahannya. Selepas bayar, rekaan dikunci (`Event::cardFixed()`) dan hanya staf boleh menukarnya dalam panel. Dengan pakej kamera, pelanggan bebas memilih semua rekaan pada bila-bila masa.
- Gambar kongsi WhatsApp bagi kad masih menunjukkan rekaan asal, bukan rupa yang dipilih dalam Studio.
- Tarikh Hijri memerlukan sambungan PHP `intl`. Tanpanya, pilihan itu tidak ditunjukkan.
- Terma, polisi privasi dan polisi bayaran balik ialah draf yang belum disemak oleh peguam.
- Nota suara di laman utama masih paparan contoh. Rakaman sebenar ada dalam kamera tetamu.
- Kamera tetamu diuji dengan Chromium sahaja, belum dengan iPhone dan telefon Android sebenar.
- Babak hero ialah animasi, menunggu video sebenar.
- Gambar ialah contoh daripada Flickr (CC BY 2.0, kredit di kaki laman). Ganti sebelum pelancaran.
- Testimoni disembunyikan sehingga ada yang sebenar.

## cPanel

Tetapkan document root kedua-dua domain kepada folder `public` yang sama. `public/build` tidak disimpan dalam Git, jadi jalankan `npm run build` di pelayan atau muat naik folder itu selepas membinanya.
Tetapkan `APP_URL` kepada alamat sebenar laman, iaitu `https://www.emajlis.my`. Pautan kata laluan dalam e-mel dibina daripadanya.
Selepas mengubah `.env`, jalankan `php artisan optimize`.
Tambah satu cron job setiap minit supaya tempahan yang tidak dibayar dibatalkan, sambungan API disemak setiap hari, sekatan alamat yang tamat dibuang, rekod webhook lama dibuang, album lama dipadam selepas amaran dan fail album yang tertinggal dibersihkan:

```sh
* * * * * cd /home/AKAUN/e-majlis && php artisan schedule:run >/dev/null 2>&1
```

Kamera tetamu hanya terbuka pada alamat HTTPS, kerana pelayar menyekat kamera pada HTTP. Sambungan PHP `gd`, `exif` dan `fileinfo` diperlukan.

Kesan "Cantik" berjalan dalam telefon tetamu, jadi pelayan tidak memerlukan apa-apa tambahan. Telefon memuat turun kira-kira 8 MB sekali, dan menghantar dua fail bagi setiap gambar: yang cantik dan yang asal. Jika kesan itu bermasalah semasa majlis, tetapkan `CAMERA_RETOUCH=false` dalam `.env` dan jalankan `php artisan optimize`; kamera kembali seperti biasa.

Gambar tetamu disimpan dalam `storage/app/private/majlis/` sehingga R2 disambungkan dan lulus ujian dalam Integrations. Selepas itu gambar baharu terus ke R2, dan gambar lama kekal boleh dibuka di pelayan. Anggarkan 1 hingga 5 MB bagi setiap gambar. Telefon mengecilkan gambar mengikut `upload_max_filesize`, jadi naikkan had PHP kepada `upload_max_filesize=8M` dan `post_max_size=10M` untuk gambar yang lebih tajam.

Selepas domain sudah HTTPS, buka Integrations, tab CHIP. Isi API key dan Brand ID, uji sambungan, kemudian tekan Connect now dalam kotak Webhook. Satu tekan mendaftarkan webhook dengan CHIP. Webhook yang dicipta sendiri dalam portal CHIP boleh dipakai dengan menampal Public Key-nya. Kotak Webhook menunjukkan Connected hanya selepas panggilan pertama dengan kunci itu sampai. Ulang langkah webhook apabila bertukar daripada kunci ujian kepada kunci sebenar.
Jalankan `php artisan migrate --force` selepas setiap kemas kini, dan gunakan `SESSION_SECURE_COOKIE=true` apabila domain sudah HTTPS.
Proksi Cloudflare sudah dikenali (`config/proxies.php`), jadi log dan sekatan melihat IP sebenar pelawat. Jika Cloudflare menukar senarai alamatnya, kemas kini fail itu daripada https://www.cloudflare.com/ips/.
