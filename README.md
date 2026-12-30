# SIM

Aplikasi Symfony 8.2.x dengan EasyAdmin 5, autentikasi berbasis sesi, dan pengelolaan pengguna.

## Instalasi lokal

Siapkan PHP 8.4.1 atau lebih baru dengan ekstensi ctype, iconv, XML, dan pdo_mysql, Composer 2, MariaDB 10.11, serta [Symfony CLI](https://symfony.com/download).

Dari direktori yang berisi `composer.json`, jalankan perintah berikut.

```bash
composer install
composer check-platform-reqs
```

Jika database belum ada, buat sekali melalui MariaDB.

```sql
CREATE DATABASE IF NOT EXISTS symfony_skeleton
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Untuk instalasi baru, buat `.env.local` dan sesuaikan nilai berikut. Pertahankan konfigurasi lokal yang sudah ada jika sudah sesuai. Buat nilai acak untuk APP_SECRET dengan `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`.

```dotenv
APP_SECRET=REPLACE_WITH_RANDOM_SECRET
DATABASE_URL="mysql://USER:PASSWORD@127.0.0.1:3306/symfony_skeleton?serverVersion=10.11.14-MariaDB&charset=utf8mb4"
```

Gunakan URL encoding untuk karakter khusus pada kredensial. Simpan rahasia di `.env.local` yang diabaikan Git. Gunakan akun database khusus aplikasi di luar lingkungan lokal.

## Membuat admin pertama

Aplikasi tidak menyediakan akun bawaan. Untuk membuat **Superadmin** pertama, buka terminal di direktori proyek dan pastikan `DATABASE_URL` di `.env.local` mengarah ke database yang dituju.

1. Jalankan migrasi jika belum dilakukan.

   ```bash
   php bin/console doctrine:migrations:migrate
   ```

2. Jalankan perintah interaktif untuk membuat akun.

   ```bash
   php bin/console app:create-admin
   ```

3. Isi setiap kolom saat diminta, lalu tekan Enter. Terminal menyembunyikan kedua input kata sandi.

   | Kolom | Petunjuk |
   | --- | --- |
   | Username | Gunakan nama unik seperti `admin.sim`. Karakter yang diizinkan adalah huruf A–Z, a–z, angka, titik, garis bawah, dan tanda hubung. |
   | Email | Masukkan alamat email unik, misalnya `admin@example.com`. |
   | First name | Masukkan nama depan atau nama tunggal pengelola akun. |
   | Last name (optional) | Masukkan nama belakang jika ada. |
   | Password | Gunakan minimal 12 karakter dan maksimal 72 bita. |
   | Confirm password | Ketik ulang kata sandi yang sama. |

4. Pastikan terminal menampilkan `Superadmin created.` Akun otomatis mendapat role dengan flag Superadmin. Jika belum ada role tersebut, perintah ini membuat role `SUPERADMIN` dengan level 1.
5. [Jalankan aplikasi](#menjalankan-aplikasi), lalu masuk ke [/admin](http://127.0.0.1:8000/admin) dengan username atau email dan kata sandi yang baru dibuat. Pastikan menu **User Management → Users** dapat dibuka.

## Menjalankan aplikasi

```bash
symfony server:start --no-tls -d
```

Buka [/admin](http://127.0.0.1:8000/admin) dan masuk dengan username atau email. Jika port berbeda, gunakan alamat dari `symfony server:status`. Hentikan server dengan `symfony server:stop`. Gunakan server HTTP ini hanya untuk pengembangan lokal.

- **Bahasa** — Pilih English atau Bahasa Indonesia di [/login](http://127.0.0.1:8000/login) atau melalui pengaturan EasyAdmin. Pilihan berlaku selama sesi.
- **Profil** — Buka menu pengguna → My profile atau [/admin/profile](http://127.0.0.1:8000/admin/profile). Ubah nama dan email dengan memasukkan kata sandi saat ini. Kosongkan kedua kolom kata sandi baru jika tidak ingin menggantinya.
- **Pengguna** — Superadmin dapat membuka User Management → Users untuk membuat akun, mengubah data pengguna lain, mengatur role, mereset kata sandi, dan menonaktifkan akun. Gunakan profil untuk mengubah akun sendiri.
- **Remember me** — Opsi ini berlaku tujuh hari. Akses profil dan pengelolaan pengguna memerlukan login penuh.

## Tema EasyAdmin

Dashboard dan login memakai `public/css/admin.css`, dengan tampilan mengikuti Adminator. Warna aksen diatur melalui `DashboardController::ACCENT_COLOR` dan `LoginController::ACCENT_COLOR`. Nilai `app.admin_stylesheet` di `config/services.yaml` berupa jalur relatif terhadap `public/`.

## Application

Menu **Application** hanya tersedia bagi Superadmin. Kedua halaman memerlukan login penuh.

### Entity

Buka **Application → [Entity](http://127.0.0.1:8000/admin/company-entity)** untuk mengelola kode unik dan nama entitas perusahaan dalam satu holding. Entitas ini juga menjadi pilihan pada formulir keanggotaan pengguna.

Untuk instalasi lama, jalankan `php bin/console doctrine:migrations:migrate` sebelum membuka halaman baru. Migrasi mengganti nama tabel `user_entities` menjadi `company_entities` dan mempertahankan ID serta relasi `user_role_assignments.entity_id`.

### Settings

Buka **Application → [Settings](http://127.0.0.1:8000/admin/settings)** untuk mengatur aplikasi. Perubahan berlaku setelah **Save changes**.

| Pengaturan | Nilai awal | Penggunaan |
| --- | --- | --- |
| Application name | SIM | Nama di login dan dashboard, maksimal 80 karakter |
| Copyright info | Kosong | Teks hak cipta di halaman masuk, maksimal 160 karakter |
| Logo | Kosong | PNG, JPEG, atau WebP hingga 1 MB dan 2048 × 2048 piksel |
| Favicon | Kosong | PNG, JPEG, WebP, SVG, atau ICO hingga 256 KB |
| Login image | Kosong | PNG, JPEG, atau WebP hingga 4 MB dan 4096 × 4096 piksel, dipakai sebagai latar cover sisi kiri halaman masuk |
| Time zone | Asia/Jakarta | Zona waktu tampilan, termasuk Last login |
| Default number format | 1,234.56 | Pemisah ribuan dan desimal |
| Default language | English | Bahasa awal jika pengguna belum memilih bahasa dalam sesi |
| Date format | dd/MM/yyyy | Format tanggal di EasyAdmin dan Twig |

Pengaturan disimpan sebagai pasangan `option_name` dan `option_value` di tabel `options`. Perubahan format tampilan tidak mengubah nilai di database. Kolom logo, favicon, dan gambar login menyimpan nama file. Folder `public/uploads/logos/` harus dapat ditulis oleh proses PHP, diabaikan Git, dan perlu dicadangkan bersama database. Gunakan **Remove current logo**, **Remove current favicon**, atau **Remove current login image** untuk menghapus berkas terkait.

## User Management

Hanya pengguna aktif yang memiliki setidaknya satu penugasan role aktif dengan flag Superadmin yang dapat mengakses menu ini. Login penuh diperlukan. Menu dan rute berikut tersedia dalam bahasa Inggris dan Indonesia.

| Submenu | Rute | Fungsi |
| --- | --- | --- |
| Users | /admin/user | Kelola akun dan tetapkan satu atau beberapa entitas, grup, dan role |
| User Groups | /admin/user-group | Kelola grup berdasarkan kode unik dan nama |
| User Roles | /admin/user-role | Kelola kode unik, nama, level, dan flag Superadmin |

Level berupa bilangan bulat mulai dari 1 untuk urutan persetujuan di kemudian hari. Nilai level tidak memberikan hak akses. Mengaktifkan flag Superadmin memberikan akses pengelolaan pengguna kepada **semua pengguna yang aktif memegang role tersebut**. Lepaskan penugasan sebelum menghapus entitas, grup, atau role.

### Mengatur keanggotaan pengguna

Buka **User Management → Users** dan buat pengguna atau pilih **Edit** pada akun lain. Di bagian **Memberships / Keanggotaan**, klik tombol tambah untuk setiap kombinasi entitas, grup, dan role. Isi semua baris lalu simpan formulir.

| Entitas | Grup | Role | Aktif | Utama | Prioritas |
| --- | --- | --- | --- | --- | --- |
| Cabang A | Keuangan | Reviewer | Ya | Ya | 10 |
| Cabang A | Operasional | Reviewer | Ya | Tidak | 1 |
| Cabang A | Operasional | Operator | Tidak | Tidak | 2 |
| Cabang B | Keuangan | Reviewer | Ya | Ya | 1 |

- Kombinasi entitas, grup, dan role harus unik per akun. Role yang sama dapat dipakai dalam beberapa grup atau entitas.
- **Primary** bersifat opsional. Untuk setiap pengguna, tiap entitas boleh memiliki satu kombinasi grup dan role utama yang aktif. Di dalam masing-masing entitas, baris utama tampil pertama, lalu baris lain diurutkan berdasarkan **Priority** dari angka terkecil, mulai dari 1. Prioritas terpisah dari level role untuk approval.
- Matikan **Active** untuk menyimpan baris tanpa memberikan akses. Lepaskan tanda **Primary** sebelum menonaktifkan baris utama. Tombol hapus melepas satu keanggotaan saat formulir disimpan.
- **Active roles** menampilkan setiap role aktif satu kali. Akses Superadmin berlaku di seluruh aplikasi selama ada setidaknya satu penugasan Superadmin aktif. Perubahan akses ini dapat mengharuskan pengguna masuk kembali.
- Perintah pembuatan Superadmin dapat digunakan sebelum ada entitas dan grup. Akun awal tersebut memiliki penugasan khusus tanpa entitas dan grup.

Migrasi ke struktur ini mempertahankan pasangan lama yang jelas dan berhenti jika pemetaan ambigu. Cadangkan database sebelum migrasi karena daftar lama tidak dapat memulihkan kombinasi dan prioritas baru.

Pada instalasi lama, migrasi memindahkan penanda admin ke role ADMIN biasa. Gunakan perintah pembuatan superadmin untuk mengatur akses pertama.

## Katalog wilayah lokal

[Data by Countries States Cities Database](https://github.com/dr5hn/countries-states-cities-database) · [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/)

Gunakan PHP dengan pdo_sqlite dan zlib. Siapkan direktori privat di luar Git dan web root. Dari [rilis v6.6.0-export.2](https://github.com/dr5hn/countries-states-cities-database/releases/tag/v6.6.0-export.2), simpan `json-countries+states+cities.json.gz`, `json-cities.json.gz` dan kelima `NOTICE-*.txt` tanpa mengubah isinya. Tambahkan [LICENSE dari tag yang sama](https://raw.githubusercontent.com/dr5hn/countries-states-cities-database/v6.6.0-export.2/LICENSE). Pertahankan kredit di atas bersama setiap salinan.

Jalankan sebagai pengguna yang membaca katalog di aplikasi. Tinjau hasil pratinjau sebelum aktivasi.

```bash
export SIM_REGION_SOURCE=/path/to/v6.6.0-export.2
php bin/console app:regions:import "$SIM_REGION_SOURCE" --dry-run
php bin/console app:regions:import "$SIM_REGION_SOURCE"
vendor/bin/phpunit tests/Region
```

CLI memeriksa [SHA-256 yang dipatok](src/Command/ImportRegionsCommand.php) sebelum dekompresi. Harus ada 250 negara, 5.327 state dan 178.546 kota, termasuk tiga kota langsung di bawah negara. SIM mencocokkan kedua hierarki, lalu menyimpan ID, induk dan label en/id dalam SQLite. Pencarian lokal membatasi kota ke induk yang dipilih dan mencocokkan bagian nama tanpa membedakan kapitalisasi. Terjemahan yang kosong memakai nama utama sumber.

Snapshot privat `var/regions/catalog.sqlite` menyimpan tag, kredit, lisensi dan semua NOTICE di tabel `sources`. Cadangkan berkas utuh. Jangan sertakan katalog dalam Git atau ekspor profil. Impor ulang rilis yang sama membandingkan kedua arah dan mengganti berkas dengan rename pada sistem berkas yang sama. Checksum salah, referensi ambigu atau impor gagal mempertahankan snapshot aktif. Jangan mengikuti rilis latest.

### Pembaruan, pemetaan nilai, dan pemulihan snapshot

Gunakan hanya rilis yang dipatok di CLI. Bila tersedia, letakkan `migrations-from-<rilis-aktif>.tar.gz` di direktori sumber atau berikan `--migrations`. Pratinjau membandingkan identitas, label dan jalur induk dengan snapshot lama serta seluruh referensi tersimpan, termasuk field nonaktif. Keluaran hanya berisi jumlah, tanpa nilai profil.

1. Jalankan `php bin/console app:regions:import "$SIM_REGION_SOURCE" --dry-run` dan tinjau jumlah ID yang dihapus, diganti, berpindah induk atau berganti nama.
2. Jika kunci lama akan menunjuk identitas lain, tulis pemetaan yang ditinjau, misalnya `{"reviewed":true,"cities":{"3":30},"states":{},"countries":{}}`, lalu ulangi pratinjau dengan `--mapping`.
3. Aktifkan hanya setelah pratinjau tidak diblokir. Label lama diarsipkan sebelum pergantian. Jalur aktif menampilkan nama terkini. Jalur historis tetap terbaca dan nilainya bertahan saat field lain diedit. Penulisan baru ke jalur yang sudah tidak aktif ditolak.
4. Snapshot sebelumnya disimpan sebagai `var/regions/catalog.sqlite.bak`. Pulihkan dengan `php bin/console app:regions:restore`. Jika pemetaan nilai sudah diterapkan, pulihkan juga cadangan database yang diambil sebelum aktivasi.

Pertahankan kredit, LICENSE dan semua NOTICE pada setiap salinan.

Sertakan kredit dan tautan lisensi saat menampilkan pilihan wilayah. Sebelum penggunaan publik atau redistribusi, tinjau hak tiap sumber di `NOTICE-SOURCES.txt` dan [ODbL §§4.2–4.6](https://opendatacommons.org/licenses/odbl/1-0/), termasuk pemberitahuan, lisensi serupa dan penawaran akses ke katalog turunan atau perubahannya bila berlaku.

## Pemeriksaan

PHPUnit menjalankan tes unit dan tes fungsional controller. Tes controller memakai Symfony BrowserKit dan memerlukan ekstensi `pdo_sqlite`. Setiap tes membuat database SQLite baru di memori. Jalankan `php bin/phpunit tests/Controller` untuk menguji controller saja.

PHPStan memeriksa `src/` dan `tests/` pada level `max`. Semua alat ini terpasang melalui `composer install` dengan dependensi pengembangan.

```bash
php bin/phpunit
vendor/bin/phpstan analyse
php bin/console doctrine:schema:validate
php bin/console lint:container
php bin/console lint:twig templates
php bin/console lint:yaml config translations
```

Tes browser opsional memerlukan Node.js, Playwright, Google Chrome, dan pdo_sqlite. Jalankan `node tests/auth.cjs` dengan modul Playwright tersedia di Node.js. Tes menggunakan SQLite sementara dan port lokal 18767.
