# Koleksi kad digital

Setiap folder ialah satu kad. Tambah folder, dan kad itu terus muncul di katalog, carian, tapisan dan halamannya sendiri. Tiada kod perlu diubah.

## Tambah kad

1. Salin satu folder sedia ada dan beri nama baharu, contohnya `melati-putih`. Huruf kecil, nombor dan sengkang sahaja. Nama ini menjadi alamat halaman: `/kad-digital/melati-putih`.
2. Ubah `kad.json`.
3. Gantikan gambarnya.

| Fail | Wajib | Kegunaan |
| :--- | :--- | :--- |
| `kad.json` | Ya | Nama, kod, harga, tema, jenis majlis dan warna |
| `depan.webp` | Tidak | Lukisan muka depan, 800 x 1480. Tanpanya, kad memakai gambar tuan rumah dalam bingkai |
| `kecil.webp` | Tidak | Lukisan yang sama pada 480 x 888, untuk katalog |
| `corak.svg` | Tidak | Corak berulang pada latar dan pintu kad. Hanya bentuknya digunakan, warnanya daripada `hiasan` |
| `gerak/` | Tidak | Muka depan yang bergerak: `gerak.json` dan gambar lapisannya |
| `gaya.css` | Tidak | Gaya khas untuk kad ini sahaja, bermula dengan `[data-design='nama-folder']` |

## kad.json

| Medan | Isi |
| :--- | :--- |
| `kod` | Kod carian, contohnya `BU004` |
| `harga` | Harga dalam RM. Kad jadi percuma apabila pakej kamera diambil |
| `nama`, `cerita` | Teks dalam `ms`, `en` dan `zh` |
| `tema` | Satu kunci daripada `tema.json`. Tema baharu ditambah di fail itu |
| `majlis` | `wedding`, `engagement`, `aqiqah`, `graduation`, `party`, `corporate`, `gathering` (doa selamat, khatam Quran, rumah terbuka). Yang pertama dipaparkan di katalog |
| `huruf` | `klasik`, `skrip`, `anggun`, `moden`, atau satu kunci daripada `CardLook::FONTS` |
| `bukaan` | Satu kunci daripada `CardLook::OPENINGS`, contohnya `pintu` (berayun), `tirai` (diselak ke tepi) atau `sampul` (atas dan bawah) |
| `segel` | Pilihan: butang tengah. `bentuk` daripada `CardLook::SEALS` kecuali `gambar`, `ikon` daripada `CardLook::MARKS`, dan `warna` hex |
| `corak` | Pilihan: slug kad lain untuk memakai coraknya, atau `none` |
| `ruang_tulisan` | Peratus dari atas dan bawah yang dibiarkan untuk lukisan |
| `bentuk_gambar` | Bentuk bingkai gambar bagi kad tanpa `depan.webp` |
| `warna` | Sembilan warna hex, dan `muka` (pilihan) untuk tulisan di atas lukisan |
| `contoh` | Pilihan: nama contoh untuk majlis kahwin, atau untuk satu kunci lain melalui `majlis` |

## gerak/gerak.json

Kesan gerakan dikongsi semua kad. Folder kad hanya menetapkan gambar, kedudukan dan masa, jadi tiada kod di dalamnya. Contoh lengkap: `mawar-senja/gerak/`.

| Medan | Isi |
| :--- | :--- |
| `latar` | Latar penuh tanpa hiasan, 800 x 1480. Tidak perlu bagi kad yang memakai gambar tuan rumah |
| `tulisan` | `tulis` supaya nama muncul seperti sedang ditulis, `naik` supaya muncul sebaris demi sebaris |
| `bahan` | Gambar lutsinar yang diguna semula. `fail` boleh ada beberapa lapisan yang mekar satu demi satu dari luar ke dalam. `paksi` ialah titik tumbuh, dalam peratus gambar |
| `kumpulan` | Bahan yang ditiup angin bersama pada satu `paksi`, dalam peratus kad |
| `lapisan` | `x`, `y` dan `lebar` dalam peratus kad, `putar` dalam darjah, `mula` ialah saat selepas kad dibuka, `buai` ialah kuatnya gerakan |
| `masuk` | Pilihan pada setiap lapisan: `mekar` (lalai), `tumbuh`, `naik`, `turun`, `kiri`, `kanan`, `pudar`, `lukis`, `pusing`, `lambung` atau `diam` |
| `gerak` | Pilihan pada setiap lapisan, selepas masuk: `buai` (lalai), `apung`, `hanyut`, `kelip`, `nyala`, `pusing` atau `diam` |
| `masa` | Pilihan pada setiap lapisan: saat bagi satu pusingan `gerak`. Nombor negatif memusingkan ke arah sebaliknya |
| `jatuh` | Kelopak yang gugur: `fail` dan `bilangan` (1 hingga 40). `arah` boleh jadi `naik` |

Kekalkan `depan.webp`, kerana katalog dan ringkasan tempahan memakai lukisan itu. Jika `gerak.json` silap, kad masih dipaparkan tanpa gerakan dan sebabnya direkodkan.

Folder yang silap diisi dilangkau dan sebabnya direkodkan dalam `storage/logs`. `php artisan test` menyemak semua folder.
