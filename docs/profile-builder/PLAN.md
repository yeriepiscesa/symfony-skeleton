# Rencana Profile Builder

**PB-00 · Cakupan v1 disetujui** · [Tracker pekerjaan](TRACKER.md) · [Prompt siap salin](PROMPT.md#prompt-siap-salin) · [Bukti verifikasi](EVIDENCE.md)

Superadmin dapat membuat kelompok field (Profile Set), memasangnya pada `User` atau `CompanyEntity`, lalu mengatur cara pengisian dan tampilan setiap field. Kode PHP memakai kunci yang tetap. Tim dapat memindahkan konfigurasi antarinstalasi melalui Git tanpa membawa isi profil.

Profile Builder dirancang sebagai komponen PHP berbasis Symfony yang bisa dipakai lintas jenis profil. SIM menjadi pemakai pertama untuk `User` dan `CompanyEntity`. Profil mitra bisnis dapat ditambahkan melalui integrasi target saat dibutuhkan.

## 1. Hasil review D1–D8

Arah komponen, dua target pertama dan sumber wilayah ditetapkan pengguna. Pengguna menyetujui cakupan v1, termasuk foto profil untuk kedua target. Lihat [status keputusan](TRACKER.md#review-desain) dan [dasar teknis](evidence/PB-00.md).

| ID | Hasil review | Dampak |
| --- | --- | --- |
| D1 | V1 memakai satu jenis target per set, berlaku untuk semua record jenis itu. Satu jenis bisa memiliki banyak set. | Form sama, nilai per record. Tidak ada seleksi set per entitas atau role. |
| D2 | Dua tabel definisi dan JSON per record. Khusus `company.npwp`, SIM memakai kolom teks opsional dengan indeks unik di `company_entities`. | Superadmin dapat mencari NPWP. Tolak nomor yang sama pada perusahaan lain setelah normalisasi. [Aturan NPWP](#npwp-perusahaan) |
| D3 | V1 memuat sepuluh tipe pada §3. Komponen membatasi widget, formatter dan opsi per tipe. Hanya choice bisa jamak. | Tipe baru memerlukan kode dan tes. |
| D4 | V1 mencakup editor Superadmin serta ekspor dan impor eksplisit melalui UI dan CLI. Database menjadi sumber aktif, satu JSON versi 1 per set. | Satu pembanding dan validasi untuk kedua jalur. Git hanya membawa definisi. |
| D5 | V1 menyembunyikan field pengguna dari pemilik secara bawaan. Superadmin dapat memberi hak baca atau edit per field. Perusahaan khusus Superadmin. | Semua perubahan pribadi lewat My profile dengan login penuh dan verifikasi kata sandi, termasuk untuk Superadmin sendiri. |
| D6 | Kunci dan bentuk nilai tetap. Pertahankan data melalui penonaktifan dan tolak perubahan yang merusak nilai lama. | Perubahan destruktif memerlukan migrasi terpisah. |
| D7 | Komponen lokal di `components/ProfileBuilder/`, namespace `ProfileBuilder\` via PSR-4 Composer proyek. SIM merangkai layanan dan kebijakan. | Target ketiga dapat diintegrasikan tanpa perubahan komponen. |
| D8 | Gunakan [Countries States Cities Database](https://github.com/dr5hn/countries-states-cities-database) melalui kontrak katalog lokal untuk `region`. | SIM memverifikasi snapshot, menyajikan pilihan dan melindungi referensi lama. |

### Batas komponen dan aplikasi

| Lapisan | Tanggung jawab |
| --- | --- |
| Komponen Profile Builder | Model definisi, kunci target dan field, daftar tipe/widget/formatter, aturan validasi dan penggabungan nilai parsial, tipe form Symfony, serta format JSON dan perbandingan definisi. Terima locale, definisi, nilai dan daftar akses field dari pemanggil. Gunakan kontrak katalog wilayah untuk pencarian, label dan validasi hierarki. Dependensi Symfony mengikuti kebutuhan, terutama Form dan Validator. |
| Integrasi SIM | Daftarkan `user` dan `company_entity`, petakan record ke kunci target dan nilai, serta tentukan izin baca/tulis per field dari akun, kepemilikan, dan status login. SIM memiliki layanan `ProfileValues`, mapping Doctrine, transaksi, penyimpanan dan pengiriman foto privat, editor EasyAdmin, rute, CLI, pemilihan locale, dan penyimpanan katalog wilayah. |

Autoload `App\` dan pemindaian `src/` saat ini tidak mencakup komponen. Deklarasikan layanan yang diperlukan di `config/services.yaml` serta ikat kontrak katalog ke penyedia SIM. Uji di `tests/ProfileBuilder/` dengan PHPUnit biasa, definisi dan katalog di memori. Gunakan factory Form dan ValidatorExtension tanpa kernel, Doctrine, EasyAdmin, container maupun entity SIM. Untuk menambahkan target seperti `business_partner`, aplikasi mendaftarkan kunci target, menyediakan penyimpanan, menetapkan kebijakan akses, dan memasang form pada halaman target. Model dan aturan dasar komponen tetap dapat dipakai untuk semua target. Kode definisi menyimpan kunci target yang terdaftar di aplikasi.

**Tahap BusinessPartner** akan mencakup lampiran dokumen. Tentukan format, jumlah, ukuran, pemeriksaan berkas, retensi dan izin unduh bersama target tersebut. Gunakan kembali pengelolaan berkas privat SIM. Lampiran umum belum diterima oleh tipe `image` atau impor definisi v1.

## 2. Alur Superadmin

1. Buka **Profile Builder → Profile Sets**, pilih **New**, isi label, kode, target, dan urutan. Set baru dimulai nonaktif.
2. Pilih **Add field** di dalam set. Tentukan tipe data, kode, dan label. Atur batas nilai, pilihan, serta jumlah nilai sesuai tipe.
3. Pilih widget dan format tampilan yang kompatibel. Atur wajib isi, bantuan, urutan, dan akses pemilik. Periksa pratinjau form dalam bahasa Inggris dan Indonesia.
4. Aktifkan set. Field muncul di halaman yang sesuai. Perubahan label atau urutan tidak mengubah kunci maupun nilai.
5. Gunakan **Export JSON** untuk mengunduh definisi atau **Import JSON** untuk meninjau perubahan sebelum menerapkannya.

### Contoh hasil konfigurasi

| Target | Set | Field | Tipe | Widget | Akses pemilik |
| --- | --- | --- | --- | --- | --- |
| `user` | `personal` | `photo` | `image` | Foto tunggal | Edit |
| `user` | `personal` | `gender` | `choice` | Radio | Edit |
| `user` | `personal` | `marital_status` | `choice` | Dropdown | Edit |
| `company_entity` | `company` | `photo` | `image` | Foto tunggal | Khusus Superadmin |
| `company_entity` | `company` | `address` | `text` | Textarea | Khusus Superadmin |
| `company_entity` | `company` | `region` | `region` | Negara, wilayah administratif, kota | Khusus Superadmin |
| `company_entity` | `company` | `npwp` | `text` | Satu baris | Khusus Superadmin |

NPWP berupa teks opsional yang bisa dicari dan harus unik bila diisi. Pertahankan angka nol di awal. Alamat dan NPWP melekat pada perusahaan. Keanggotaan seorang pengguna di beberapa perusahaan tidak menyalin nilai itu ke akun pengguna.

## 3. Pengaturan field

Pisahkan **tipe** yang menentukan nilai tersimpan, **widget** yang menentukan cara mengisi, dan **formatter** yang menentukan cara menampilkan. Contohnya, `marital_status` dapat berganti dari dropdown ke radio. PHP tetap menerima kode `married` dan tampilan Indonesia menunjukkan “Menikah”.

| Tipe | Widget JSON | Pengaturan khusus | Nilai dan formatter JSON |
| --- | --- | --- | --- |
| `text` | `text`, `textarea` | Panjang maksimum, jumlah baris untuk textarea | String, `plain` atau `lines` (pertahankan baris) |
| `email`, `url`, `tel` | Sama dengan tipe | Panjang maksimum, URL hanya HTTP/HTTPS | String, `plain` |
| `integer` | `number` | Minimum, maksimum | Integer, `plain` atau `number` sesuai aplikasi |
| `date` | `date` | Tanggal minimum dan maksimum | String `YYYY-MM-DD`, `date` sesuai aplikasi atau `iso` |
| `boolean` | `radio` | Pilihan ya/tidak eksplisit | Boolean, `label` lokal |
| `choice` | `select` atau `radio` untuk satu, `multiselect` atau `checkboxes` untuk banyak | Kode, label, urutan dan status opsi, batas jumlah pilihan | String atau daftar kode, `label` lokal |
| `image` | `file` | Satu foto, opsional, batas tetap di SIM | Referensi privat, `image` dengan teks alternatif |
| `region` | `region` | Pilihan bertingkat dan pencarian kota di katalog lokal | Objek negara, state dan kota, `label` dari katalog |

- Validasi server memeriksa tipe ketat setelah transformasi form. Jaga nol awal teks. Periksa panjang, Email, Url dengan protokol HTTP/HTTPS, dan untuk tel batasi panjang tanpa menjanjikan verifikasi nomor. Tolak pecahan dan overflow untuk integer, tanggal kalender tidak sah serta rentang terbalik. Tanggal tanpa jam tidak dikonversi zona waktu. Untuk boolean wajib, cek tipe dan NotNull agar `false` sah. Jangan mengandalkan atribut HTML required.
- Untuk versi awal hanya `choice` mendukung banyak nilai. Tolak kode ganda dan batasi jumlah pilihan di server. Simpan daftar menurut urutan opsi saat penulisan. Simpan kode opsi yang unik dalam field, bukan label terjemahan.
- Satu daftar tipe di komponen menyediakan kombinasi yang valid untuk editor, impor, form Symfony, validasi dan pembacaan nilai. Tolak kombinasi yang tidak terdaftar, termasuk nama kelas, ekspresi PHP, atau opsi Symfony bebas dari JSON.
- Label, bantuan dan opsi dinamis memakai teks `en` dengan terjemahan `id` opsional. Gunakan bahasa sesi lalu default aplikasi. Jika teks Indonesia kosong, tampilkan teks Inggris. Escape teks saat dirender. Pesan UI dan validasi statis mengikuti `translations/messages.id.yaml` dan `translations/validators.id.yaml`.
- Saat mengirim form penuh, validasi semua field wajib aktif yang bisa diedit di sana, termasuk jika kunci hilang. Saat menulis parsial lewat PHP, periksa kewajiban pada field yang ditulis. Jangan menghalangi login, `app:create-admin`, atau perubahan karena field tersembunyi. Tampilkan dampak pada record lama sebelum menjadikan field wajib.

### Foto profil

- Satu foto opsional per field pada kedua target. Komponen mengenal referensi tunggal, `required: false` dan `settings: {}`. SIM menangani unggahan lewat FileType tanpa mapping, penggantian, penghapusan eksplisit dan tampilan. Tanpa unggahan atau permintaan hapus, foto lama tetap ada. Tolak unggah dan hapus bersamaan.
- Ikuti batas awal logo SIM dengan validasi Image di server. Periksa ekstensi jpg, jpeg, png atau webp terhadap isi, maksimal 1 MB (1.000.000 byte) dan 2048 × 2048 piksel. Tolak SVG, dokumen dan berkas yang tidak lolos validasi. Jangan percaya nama, MIME atau path dari klien. [Dasar pemilihan dan keterbatasan runtime](evidence/PB-00.md#perubahan-cakupan-saat-review)
- SIM memberi nama acak dan menyimpan berkas di luar `public/`. JSON record hanya menyimpan ID berkas yang diterbitkan SIM. Rute baca memeriksa login penuh, target, record, field aktif, hak baca dan kecocokan dengan referensi saat ini pada setiap permintaan. Kirim tipe terverifikasi dengan `nosniff` dan cache privat `no-store`. Lindungi operasi tulis seperti field lain. Jangan kirim isi foto, path atau ID berkas ke sesi, log atau ekspor definisi.
- Siapkan berkas baru setelah validasi dan otorisasi. Jika penyimpanan atau transaksi gagal, bersihkan berkas baru dan pertahankan foto lama. Bersihkan berkas lama hanya setelah commit penggantian, penghapusan eksplisit atau penghapusan record. Penonaktifan field tidak menghapus berkas. Sertakan penyimpanan privat dalam cadangan dan pemulihan bersama database.

### Katalog negara, wilayah administratif, dan kota

- Kandidat PB-12 adalah [build v6.6.0-export.2](https://github.com/dr5hn/countries-states-cities-database/releases) dengan `json-countries+states+cities.json.gz`. Cocokkan cakupan dan relasi dengan `json-cities.json.gz` dari build yang sama. Patok tag, nama dan SHA-256 setiap aset, verifikasi sebelum dekompresi, lalu cek bentuk JSON, ID unik, jumlah dan relasi. Jangan mengikuti latest. [Digest terbitan dan batas verifikasi](evidence/PB-00.md#d8-rilis-dan-hierarki-wilayah)
- Beri kredit “Data by Countries States Cities Database” dengan tautan repositori dan [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/) di UI dan dokumentasi. Simpan lisensi, kredit sumber dan semua `NOTICE-*.txt` bersama setiap salinan. Pisahkan katalog dari profil, jangan sertakan dataset dalam Git atau ekspor definisi. Tinjau hak sumber dan kewajiban ODbL §§4.2–4.6 sebelum penggunaan publik atau redistribusi, termasuk berbagi serupa dan penawaran data turunan atau berkas perubahan bila berlaku.
- SIM mengimpor lewat CLI ke katalog lokal berindeks. Kontrak komponen mencakup pencarian bertahap berdasarkan induk, pembacaan label dan validasi kombinasi aktif. Rute SIM memakai izin form dan field yang sama. Aktifkan field wilayah hanya jika katalog tersedia. Pratinjau dampak sebelum mengganti snapshot secara atomik.
- Nilai `region` berisi tepat `country_code` (ISO alpha-2 kapital), `state_id` dan `city_id` (integer positif upstream atau null). Negara wajib untuk nilai terisi. Negara saja atau negara dan state sah. Kota tanpa state hanya sah bila katalog mencatat hubungan langsung. Jangan menyimpulkannya dari induk yang hilang saat impor. Gunakan relasi eksplisit kota dengan negara dan state, termasuk teritori lintas negara yang dibuktikan sumber. Hentikan aktivasi jika ada ambiguitas. County dan kode pos tidak menjadi tingkat pilihan. Kosongkan turunan yang tidak kompatibel saat induk berubah dan validasi ulang di server termasuk lewat PHP.
- Gunakan nama dari katalog dan terjemahan jika tersedia, dengan nama utama dataset sebagai fallback. Alamat jalan tetap field terpisah. Aturan yang sama berlaku saat tipe `region` dipakai di profil pengguna atau target mendatang.
- Saat memperbarui snapshot, bandingkan identitas, label dan jalur induk dengan snapshot lama serta seluruh referensi tersimpan, termasuk field nonaktif. Gunakan arsip `migrations-from-<release>.tar.gz` yang sesuai bila tersedia. Induk dapat berubah walau ID tetap. Blokir pergantian bila kunci lama akan menunjuk identitas lain tanpa pemetaan yang ditinjau. Arsipkan label sebelum perubahan nama. Tampilkan nama terkini untuk jalur aktif. Pertahankan referensi dan label historis untuk jalur lama yang sudah tidak aktif, termasuk ketika pengguna menyimpan perubahan pada field lain. Pilihan historis yang sudah tidak aktif tidak tersedia untuk penulisan baru. Tinjau pemetaan sebelum migrasi nilai profil. Pertahankan snapshot aktif bila pemeriksaan atau impor gagal. [Catatan perubahan ID dan artefak migrasi](https://github.com/dr5hn/countries-states-cities-database/releases)

## 4. Penyimpanan dan perubahan data

SIM memilih mapping berikut untuk integrasi pertamanya.

| Lokasi | Isi |
| --- | --- |
| `profile_sets` | ID lokal, kode unik global, target, label, posisi, aktif |
| `profile_fields` | ID lokal, relasi ke set, kode unik dalam set, tipe, widget, formatter, akses pemilik, label, bantuan, wajib, posisi, aktif, pengaturan spesifik tipe dalam JSON |
| `users.profile_data` dan `company_entities.profile_data` | Peta nilai per record selain NPWP perusahaan, dalam bentuk `{ "personal": { "marital_status": "married" } }`. Record lama dapat bernilai SQL NULL dan dibaca sebagai profil kosong. |
| `company_entities.npwp` | String digit hasil normalisasi, nullable, indeks UNIQUE. Satu-satunya penyimpanan nilai `company.npwp`. |

Gunakan kode ASCII `snake_case` tanpa titik, maksimal 64 karakter, berpola `^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$` dengan pencocokan seluruh string. Identitas field di PHP dan Git adalah `set.field`. Kunci set, target, kunci field, tipe, dan bentuk tunggal atau jamak dikunci setelah dibuat. Untuk mengganti tipe, buat field baru dan rencanakan pemindahan nilai secara eksplisit. Opsi yang dinonaktifkan tetap dapat ditampilkan untuk nilai lama dan tidak dapat dipilih lagi sebagai nilai baru.

Simpan perubahan parsial setelah seluruh kiriman lolos pemeriksaan, gabungkan hanya field yang boleh diedit. Bedakan kunci absen dari pengosongan eksplisit. Pertahankan opsi atau jalur wilayah historis yang sudah tersimpan pada record itu bila tidak diubah, termasuk saat form dikirim ulang. Tolak penambahan kembali opsi nonaktif setelah dilepas. Pertahankan nilai tersembunyi, nonaktif, dan set lain. Tolak aturan baru yang membuat nilai lama tidak valid sampai datanya disesuaikan, kecuali kewajiban mengisi nilai kosong yang berlaku pada penyimpanan berikutnya. Periksa juga saat reaktivasi. UI editor dan impor memakai pemeriksaan dampak yang sama dan menampilkan jumlah terdampak tanpa nilai pribadi.

Tambahkan mapping hanya pada `User` dan `CompanyEntity`. Sejak PB-02 batasi pencarian umum Entity ke `code` dan `name` di controller perusahaan agar JSON tidak ikut dicari. Pertahankan daftar pencarian Users dan jangan ubah kelas dasar bersama grup dan role. Keluarkan data profil dari `User::__serialize()` agar tidak tersalin ke sesi. Pertahankan data inti akun, role, relasi keanggotaan, dan opsi `ApplicationSettings` di tempatnya.

### NPWP perusahaan

Pengguna meminta pencarian dan keunikan NPWP. Aturan teknis v1 berikut berlaku di SIM.

- Petakan kunci `company.npwp` pada target `company_entity` ke kolom khusus. Editor dan impor SIM hanya menerima definisi ini sebagai `text` tunggal opsional, widget `text`, formatter `plain` dan akses pemilik `hidden`. Tolak pemakaian kode field `npwp` pada set perusahaan lain agar tidak ada jalur kedua melalui JSON. Komponen tetap menerima definisi teks biasa tanpa mengenal NPWP atau Doctrine.
- Gunakan normalisasi yang sama saat menulis, mencari dan memeriksa duplikat. Terima string, abaikan spasi, titik dan tanda hubung, pertahankan nol awal dan seluruh digit. Tolak karakter lain atau masukan berisi pemisah saja. Pada penyimpanan, perlakukan null atau teks kosong setelah trim sebagai SQL NULL. Beberapa perusahaan boleh belum mengisi NPWP. Jangan menebak kesetaraan nomor dengan panjang berbeda.
- Terapkan keunikan pada seluruh `company_entities`. Pemeriksaan awal mengabaikan record yang sedang diedit. Indeks unik melindungi penulisan bersamaan. Saat terjadi konflik pada indeks NPWP, batalkan transaksi dan laporkan kesalahan field dalam en/id tanpa membuka nomor atau data perusahaan lain. Pertahankan nilai dan indeks saat set atau field dinonaktifkan. Pengosongan eksplisit melepaskan nomor.
- Pada PB-02, periksa skema dan data lama sebelum migrasi. Record tanpa NPWP tetap NULL. Bila ada sumber lama, periksa benturan setelah normalisasi dan nilai tidak valid sebelum migrasi. Hentikan jika ada konflik dan minta penyelesaian data, tanpa memilih pemenang atau membuang nilai. Verifikasi pemindahan sebelum menghapus salinan lama lewat migrasi yang ditinjau.
- Pada PB-09 sediakan pencarian NPWP di Application → Entity dengan kecocokan persis pada kolom terindeks. Tolak kueri kosong. Gunakan form POST ber-CSRF agar nomor tidak masuk URL. Periksa login penuh, ROLE_SUPERADMIN dan hak baca atas field aktif pada setiap permintaan. Jangan tampilkan nomor di hasil daftar atau log. Pencarian biasa berdasarkan kode dan nama tetap tersedia.

## 5. Kontrak PHP

Layanan SIM `ProfileValues` menghubungkan objek target ke definisi, nilai, dan izin field yang digunakan komponen. Kontrak komponen memakai kunci target dan peta nilai sehingga form dan validasi bisa dipakai oleh pemanggil lain. Contoh berikut mengasumsikan Superadmin yang sudah login penuh dan target pengguna lain.

```php
$fields = $profiles->definitions($user);
$status = $profiles->get($user, 'personal.marital_status');
$npwp = $profiles->get($companyEntity, 'company.npwp');

$profiles->set($user, 'personal.marital_status', 'married');
$profiles->set($companyEntity, 'company.address', $address);
$entityManager->flush();
```

- `definitions()` memberikan definisi aktif sesuai target dan izin baca. `get()` mengembalikan nilai sesuai tipe atau `null` jika belum diisi. Daftar pilihan jamak yang kosong dibaca sebagai `[]`.
- `set()` memeriksa akses, target, definisi, tipe, pilihan dan batas. Gunakan `null` untuk mengosongkan field opsional, atau `[]` untuk pilihan jamak opsional. Hapus kunci JSON yang dikosongkan. Pertahankan `0` dan `false`. Validasi sebelum mengubah objek. Pemanggil mengendalikan transaksi dan `flush()`.
- Untuk `company.npwp`, `ProfileValues` membaca dan menulis kolom khusus sesuai §4 tanpa menyalin nilai ke JSON. `get()` memberi string digit atau null. `set()` menerapkan normalisasi dan pemeriksaan awal. Pemanggil menangani konflik indeks saat flush. Perubahan parsial pada field lain tidak menyentuh NPWP.
- Untuk `image`, `get()` memberi ID privat atau `null`. `set()` menerima unggahan yang harus divalidasi SIM atau `null` untuk hapus. Tolak ID mentah, URL, path dan base64 sebagai input. Gunakan alur transaksi SIM yang sama dengan form untuk menyelesaikan atau membatalkan perubahan berkas.
- Tolak kunci asing, target salah, field nonaktif, nilai tidak valid, dan akses tanpa izin secara eksplisit. Bedakan kegagalan dari nilai kosong. Form dan pemanggil PHP memakai aturan yang sama. Jangan sediakan akses tulis langsung ke seluruh JSON lewat form.
- SIM menentukan aktor dari sesi dengan login penuh. Pada objek pengguna sendiri selalu terapkan akses pemilik, termasuk bagi Superadmin. Untuk perubahan pribadi, layanan hanya menerima penulisan setelah verifikasi kata sandi saat ini melalui alur My profile. Jangan menerima penanda izin dari request. Tolak akses tanpa identitas. CLI sinkronisasi hanya menulis definisi, pemeriksaan dampak internal membaca data yang diperlukan tanpa menampilkan nilainya.

## 6. Konfigurasi JSON dan Git

Database SIM menjadi sumber definisi yang dibaca aplikasi. Simpan hasil ekspor di `config/profile-builder/<set_code>.json`. Ekspor NPWP hanya memuat definisi teks. Pemetaan kolom dan aturan keunikannya ditentukan SIM serta tidak bisa diubah lewat JSON. Untuk tipe `image`, ekspor hanya memuat definisi. Untuk tipe `region`, ekspor berisi konfigurasi field saja dan katalog disiapkan melalui proses impor wilayah tersendiri. Berikut contoh lengkap set kecil untuk `config/profile-builder/personal.json`.

```json
{
    "schema_version": 1,
    "code": "personal",
    "target": "user",
    "label": { "en": "Personal information", "id": "Data pribadi" },
    "position": 10,
    "active": true,
    "fields": [
        {
            "code": "photo",
            "label": { "en": "Profile photo", "id": "Foto profil" },
            "help": { "en": "JPEG, PNG or WebP.", "id": "JPEG, PNG atau WebP." },
            "type": "image",
            "widget": "file",
            "formatter": "image",
            "owner_access": "edit",
            "required": false,
            "position": 5,
            "active": true,
            "settings": {}
        },
        {
            "code": "marital_status",
            "label": { "en": "Marital status", "id": "Status perkawinan" },
            "help": { "en": "Select one option.", "id": "Pilih satu opsi." },
            "type": "choice",
            "widget": "select",
            "formatter": "label",
            "owner_access": "edit",
            "required": false,
            "position": 10,
            "active": true,
            "settings": {
                "multiple": false,
                "options": [
                    { "code": "single", "label": { "en": "Single", "id": "Belum menikah" }, "active": true },
                    { "code": "married", "label": { "en": "Married", "id": "Menikah" }, "active": true }
                ]
            }
        }
    ]
}
```

Wajibkan properti set dan field sesuai contoh. `help` boleh kosong. Simpan `owner_access` sebagai `hidden` (nilai awal editor), `read` atau `edit`. Untuk perusahaan wajib `hidden`. `settings` berupa objek, kosong bila tak ada pengaturan. Gunakan `max_length` untuk string, `rows` khusus textarea, `min` dan `max` untuk integer atau tanggal. Untuk choice wajibkan `multiple` dan `options` seperti contoh, dengan `max_choices` hanya untuk jamak. Batas panjang, jumlah dan baris berupa integer positif.

### Alur pengiriman konfigurasi

1. Edit di lingkungan pengembangan, lalu ekspor. CLI menulis berkas ke direktori proyek. UI mengunduh berkas ke browser. Ekspor hanya properti definisi yang diizinkan, tanpa ID database, waktu ekspor, nilai profil, atau rahasia. Hindari data pribadi pada label dan bantuan.
2. Tinjau diff, commit dan push berkas konfigurasi bersama perubahan PHP yang memerlukan field tersebut. Gunakan UTF-8, indentasi empat spasi, LF, urutan properti tetap, field menurut posisi lalu kode, dan opsi menurut urutan editor. Ekspor berulang harus identik.
3. Di lingkungan tujuan, jalankan migrasi skema jika diperlukan, lalu pratinjau impor. Periksa penambahan, perubahan, definisi yang hanya ada di tujuan, dan konflik. Cadangkan definisi tujuan sebelum menerapkan perubahan. Simpan salinan terpisah dari direktori impor agar berkas sumber tidak tertimpa.
4. Terapkan setelah review. Impor kedua atas berkas yang sama menghasilkan nol perubahan. Lakukan uji baca PHP dan periksa form pada kedua target.

Usulan perintah dari direktori proyek, dengan direktori konfigurasi yang sama untuk ekspor dan impor.

```bash
php bin/console app:profile:export
php bin/console app:profile:import --dry-run
php bin/console app:profile:import
```

### Aturan impor dan pemulihan

- UI memproses satu berkas dan CLI memproses seluruh direktori. Keduanya menggunakan validasi dan perbandingan yang sama. Pastikan hasil ekspor dapat diimpor kembali dengan batas yang sama. Batasi masukan per berkas menjadi 1 MiB dan kedalaman JSON 16 tingkat di kedua jalur. CLI memeriksa kesamaan nama berkas dengan kode set. UI tidak memakai nama unggahan sebagai path. Tolak JSON rusak, versi asing, properti asing, kode ganda, dan pengaturan yang tidak kompatibel. Laporkan lokasi kesalahan tanpa mencetak isi profil.
- Cocokkan berdasarkan kode. Tampilkan perubahan akses pemilik secara eksplisit. Ikat konfirmasi UI ke konten dan keadaan tujuan yang ditinjau. Bila berubah, minta pratinjau baru. Validasi ulang sebelum menulis. Kegagalan satu definisi membatalkan seluruh impor dalam satu transaksi.
- Berkas atau field yang hilang tidak menghapus definisi di tujuan. Laporkan selisihnya. Gunakan `active: false` untuk menonaktifkan secara eksplisit. Tolak penghilangan kode opsi lama dari field yang diperbarui agar nilainya tetap dapat diterjemahkan.
- Pulihkan konfigurasi dengan meninjau dan mengimpor kembali versi Git sebelumnya. Nonaktifkan tambahan yang tidak ada pada versi lama. Jika terjadi konflik data, gunakan cadangan dan migrasi yang ditinjau terpisah. Git tidak memulihkan isi profil.

## 7. Integrasi dan batas akses

| Permukaan | Perilaku yang diharapkan |
| --- | --- |
| Dashboard dan builder | Tambah menu **Profile Builder** terpisah dari menu **User Management** dan **Application**. Gunakan dashboard yang ada dan `#[AdminRoute]` untuk halaman khusus. Lindungi builder, pratinjau, ekspor dan impor dengan `ROLE_SUPERADMIN` serta login penuh. |
| Users | Di `UserCrudController`, tampilkan set pengguna pada form tambah dan edit akun lain. Pertahankan larangan edit sendiri dan perlindungan role. |
| Application → Entity | Tambahkan set perusahaan di `CompanyEntityCrudController` setelah field bawaan. Sediakan pencarian NPWP terpisah sesuai §4. User Groups dan User Roles tetap seperti semula. |
| My profile | Di `ProfileController` dan `templates/admin/profile.html.twig`, tampilkan field pemilik sesuai `hidden`, `read`, atau `edit`. Render hanya field yang boleh dibaca, dengan subform tanpa mapping untuk yang bisa diedit. Pertahankan login penuh, verifikasi kata sandi, tema EasyAdmin, tombol submit dan `NewPasswordType`. |
| Form dan URL langsung | Aturan khusus di `security.yaml` mendahului aturan umum admin. Periksa izin di controller dan layanan nilai. Pisahkan rute foto dan pencarian wilayah untuk pemilik dari awalan URL khusus Superadmin. Gunakan CSRF untuk perubahan lewat web. Tolak kiriman field tersembunyi atau hanya-baca. Jangan tampilkan nilai dinamis di daftar umum atau log. |

**Versi awal** mencakup komponen lokal, dua integrasi target SIM, sepuluh tipe termasuk foto privat, pencarian dan keunikan NPWP perusahaan, katalog wilayah lokal, akses PHP, antarmuka pengaturan, dan sinkronisasi JSON. Publikasi paket, integrasi mitra bisnis, repeater, lampiran umum, relasi ke entity lain, aturan kondisional, pencarian JSON dan sinkronisasi otomatis saat request berada di luar v1.

## 8. Ukuran keberhasilan

Superadmin dapat membuat kedua set contoh tanpa mengubah kode. Pencarian NPWP menemukan perusahaan yang tepat dan penulisan duplikat ditolak meski format berbeda. Nilai yang disimpan lewat form dapat dibaca lewat PHP dan sebaliknya. Mengganti widget atau bahasa mempertahankan nilai. Foto dapat diunggah, dilihat, diganti dan dihapus sesuai hak akses pada kedua target. Katalog lokal menyediakan pilihan wilayah yang valid pada kedua target. Instalasi kedua dengan snapshot wilayah yang sama menghasilkan form dan definisi PHP yang sama setelah impor, dengan profil tetap kosong. Tes komponen menjalankan alur definisi, form dan validasi pada target contoh ketiga tanpa kernel SIM. Lihat [urutan pengerjaan](TRACKER.md) dan [bukti uji per tugas](EVIDENCE.md).

## Referensi desain

Pola pengelompokan dan pertukaran definisi mengikuti [ACF Local JSON](https://www.advancedcustomfields.com/resources/local-json/). Kontrak PHP terinspirasi dari [get_field](https://www.advancedcustomfields.com/resources/get_field/) dan [update_field](https://www.advancedcustomfields.com/resources/update_field/). Pemisahan input dan tampilan mengikuti [Drupal Forms and Widgets](https://www.drupal.org/docs/user_guide/en/structure-widgets.html) dan [View Modes and Formatters](https://www.drupal.org/docs/user_guide/en/structure-view-modes.html). Komponen mengikuti pola penggunaan pustaka Symfony secara mandiri dan dapat memakai form events untuk field dinamis. Format JSON versi 1 dimiliki komponen. [Symfony Components](https://symfony.com/doc/current/components/index.html) · [Symfony Form Events](https://symfony.com/doc/current/form/dynamic_form_modification.html)
