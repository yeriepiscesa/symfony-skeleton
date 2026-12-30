# Tracker Profile Builder

**Progres** · 9/14 tugas selesai (64,29%) · 5 tersisa

**PB-04 · Eksekusi · Terhambat** · [Prompt penerus](PROMPT.md#prompt-siap-salin) · [Bukti per tugas](EVIDENCE.md) · [Rencana](PLAN.md)

Paket v1 disetujui dengan image untuk User dan CompanyEntity. Lampiran BusinessPartner menyusul. PB-00 selesai setelah koreksi D2. PB-01 selesai. [Tes mandiri](evidence/PB-01.md) lulus 100 tes dan 278 asersi. [Rincian pemeriksaan dan sumber](evidence/PB-00.md)

PB-02 selesai. Pengguna mengonfirmasi pesan sukses akhir tes Chrome dengan SQLite sementara, termasuk pencarian kode dan nama dalam en/id, menu, URL langsung, akun, profil, role dan keanggotaan. [Rincian PB-02](evidence/PB-02.md#hasil-browser-dari-terminal-pengguna)

Pada PB-02, PHPUnit (134 tes), komponen mandiri (100 tes) dan lint DI kembali lulus. Bukti instalasi baru dan upgrade MariaDB 10.11.14 berasal dari pengujian sebelumnya.

[PB-12 selesai](evidence/PB-12.md#verifikasi-akhir). Snapshot v6.6.0-export.2 aktif. [PB-03 selesai](evidence/PB-03.md#verifikasi-chrome-dan-penutupan). PHPUnit 190 tes, komponen 139 tes, PHPStan, lint dan tes Chrome en/id lulus. [PB-13 selesai](evidence/PB-13.md#verifikasi-akhir). PHPUnit 199 tes, komponen 140 tes, PHPStan, lint dan tes Chrome lulus. [PB-08 selesai](evidence/PB-08.md#verifikasi-akhir). PHPUnit 209 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome lulus. [PB-09 selesai](evidence/PB-09.md#verifikasi-akhir). PHPUnit 213 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome lulus. [PB-10 selesai](evidence/PB-10.md#verifikasi-akhir). PHPUnit 216 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome lulus. PB-04 terhambat: ekspor dan diff komponen sudah ada, tetapi sumber GZIP terverifikasi untuk PHPUnit tidak tersedia secara lokal. [Rincian PB-04](evidence/PB-04.md)

## Review desain

| ID | Status | Hasil review |
| --- | --- | --- |
| D1 | Disetujui | Satu set berlaku untuk semua record satu jenis, banyak set per jenis. Nilai melekat pada record, terpisah dari keanggotaan. |
| D2 | Dikoreksi pengguna | [NPWP perusahaan](PLAN.md#npwp-perusahaan) dapat dicari dan unik bila diisi. SIM menyimpan digit dengan nol awal di `company_entities.npwp` nullable berindeks unik, tanpa salinan JSON. |
| D3 | Disetujui | Sepuluh tipe termasuk image tunggal sesuai [matriks](PLAN.md#3-pengaturan-field), hanya choice jamak. Validasi server yang sama untuk UI dan PHP. Nol dan false sah. |
| D4 | Disetujui | Definisi aktif dari database, satu JSON v1 per set. UI dan CLI berbagi validasi, diff dan impor atomik. Tanpa nilai profil, berkas foto, ID berkas atau katalog. |
| D5 | Disetujui | Pemilik hidden secara bawaan, read atau edit per field via My profile. Login penuh dan kata sandi saat menyimpan, termasuk Superadmin sendiri. Perusahaan dan administrasi khusus Superadmin dengan login penuh. |
| D6 | Disetujui | Kunci dan bentuk tetap. Nonaktifkan tanpa menghapus, gabungkan perubahan parsial, blokir aturan yang merusak nilai lama. Wajib baru berlaku saat field dapat diedit sesuai §3. |
| D7 | Arah ditetapkan, teknis dipilih | Komponen PSR-4 mandiri. SIM memiliki DI, target, izin, berkas privat, transaksi dan ProfileValues. Uji target ketiga fiktif tanpa kernel, ORM, EasyAdmin atau entity SIM. |
| D8 | Rilis terverifikasi | Katalog lokal SIM melalui kontrak komponen. [Metadata v6.6.0-export.2](evidence/PB-00.md#d8-rilis-dan-hierarki-wilayah), ODbL, atribusi dan risiko perubahan induk tercatat. [Berkas terverifikasi](EVIDENCE.md#pb-12). Nilai lama di PB-13. |

- [x] **PB-00** Catat hasil review D1–D8 dan sepakati cakupan versi pertama. Selesai. [Bukti](EVIDENCE.md#pb-00)

## Pekerjaan implementasi

Urutan mengikuti dependensi. Tandai selesai setelah kriteria pada baris terkait lulus. Catat hasil di [EVIDENCE.md](EVIDENCE.md) dan tautkan dari tugas serta skenario terkait. Hitung progres dari seluruh checkbox tugas utama PB, termasuk PB-00 dan PB-11.

### 1. Komponen dan integrasi penyimpanan

- [x] **PB-01** Setelah PB-00, siapkan komponen lokal, autoload PSR-4, model definisi dan format JSON versi 1. Tetapkan kode stabil, label dua bahasa, kombinasi tipe, widget, formatter, opsi, dan kontrak katalog `region`. Uji contoh JSON, definisi image tunggal opsional (file/image, settings kosong), definisi tidak valid dan target ketiga dengan katalog di memori tanpa kernel, Doctrine, EasyAdmin atau entity SIM. Ekspor dan diff masuk PB-04. Selesai. [Bukti](EVIDENCE.md#pb-01)
- [x] **PB-02** Setelah PB-01, daftarkan `user` dan `company_entity` di SIM. Buat mapping set dan field, batas unik, serta kolom nilai pada kedua target. Tambahkan kolom NPWP nullable dengan indeks unik. Periksa konflik data lama dan uji beberapa NULL. Kecualikan profil dari sesi dan pencarian umum CRUD. Batasi pencarian umum Entity ke code dan name. Tinjau migrasi baru pada MariaDB dengan record lama. Pastikan akun dan keanggotaan tetap utuh. Selesai. [Bukti](EVIDENCE.md#pb-02)

### 2. Katalog wilayah dan layanan nilai

- [x] **PB-12** Setelah PB-01, verifikasi dan patok build ekspor Countries States Cities Database sesuai §3. Uji SHA-256, kelengkapan kedua JSON, relasi teritori, lisensi, atribusi dan berkas NOTICE. Hubungkan penyedia katalog di DI SIM. Buat impor CLI dan pencarian lokal berindeks melalui kontrak katalog. Uji validasi induk, pratinjau, impor ulang, pembaruan atomik, dan kegagalan yang mempertahankan snapshot aktif. Selesai. [Bukti](EVIDENCE.md#pb-12)
- [x] **PB-03** Setelah PB-02 dan PB-12, rangkai layanan komponen di DI SIM. Terapkan `definitions()`, `get()` dan `set()` pada layanan SIM dengan kebijakan akses per field serta validasi dan penggabungan nilai parsial dari komponen. Uji simpan, muat ulang, nilai kosong, salah target dan perubahan parsial lewat PHP. Petakan company.npwp ke kolom khusus. Uji normalisasi, duplikat, edit record yang sama dan konflik saat flush. Implementasikan penyimpanan foto privat SIM dan uji validasi, penolakan ID mentah, commit, kegagalan dan pembersihan berkas. Selesai. [Bukti](EVIDENCE.md#pb-03)
- [x] **PB-13** Setelah PB-03 dan PB-12, uji pembaruan dengan ID yang dihapus, diganti, dan berpindah induk. Tampilkan dampak pada profil di pratinjau, pertahankan label dan nilai historis, serta publikasikan langkah pemetaan nilai dan pemulihan snapshot. Selesai. [Bukti](EVIDENCE.md#pb-13)

### 3. Form dan integrasi

- [x] **PB-08** Setelah PB-03 dan PB-13, buat tipe form Symfony di komponen. Hubungkan pencarian negara, wilayah, dan kota ke katalog lokal melalui SIM. Tampilkan kredit dan tautan ODbL sesuai §3. Uji setiap tipe, widget, label dan pesan validasi dalam `en` dan `id`, hierarki wilayah, serta akses rute pencarian. Hubungkan FileType non-mapped dan rute foto privat SIM. Uji akses URL langsung dan isolasi record. Jalankan form dan validasi untuk target contoh ketiga tanpa kernel SIM. Selesai. [Bukti](EVIDENCE.md#pb-08)
- [x] **PB-09** Setelah PB-08, pasang form pada Users dan Application → Entity. Tambahkan pencarian NPWP persis setelah normalisasi bagi Superadmin dengan login penuh. Uji penolakan duplikat serta akses langsung. Uji foto dan profil saat pembuatan serta pengeditan, isolasi data kedua target, larangan mengedit diri sendiri dan keutuhan role. User Groups dan User Roles tidak berubah. Selesai. [Bukti](EVIDENCE.md#pb-09)
- [x] **PB-10** Setelah PB-08, pasang field yang diizinkan pada My profile. Uji unggah, ganti dan hapus foto oleh pemilik dengan login penuh, kata sandi salah, akses hanya-baca, kiriman field tersembunyi, dan penggantian kata sandi. Selesai. [Bukti](EVIDENCE.md#pb-10)

### 4. Konfigurasi, Git dan editor

- [ ] **PB-04** Setelah PB-02, buat ekspor deterministik dan perbandingan definisi di komponen. Pastikan file hanya berisi definisi dan tetap identik saat diekspor ulang, termasuk field wilayah, image dan NPWP tanpa referensi berkas atau nilai pribadi. Terhambat: sumber GZIP v6.6.0-export.2 untuk PHPUnit tidak ada secara lokal. [Bukti](EVIDENCE.md#pb-04)
- [ ] **PB-05** Setelah PB-04 dan PB-03, buat pemeriksaan dampak pada nilai lama, impor transaksional dan perintah CLI ekspor serta impor. Tolak aktivasi region tanpa katalog dan definisi NPWP yang melanggar §4. Uji pratinjau tanpa penulisan, impor ke instalasi kosong, konflik, impor ulang, konfigurasi lokal yang hilang dari file dan pemulihan versi.
- [ ] **PB-06** Setelah PB-05 dan PB-08, gunakan pemeriksaan dampak yang sama dan buat menu Profile Builder dan editor set serta field di SIM. Terapkan izin pada menu dan URL langsung. Uji pengurutan, perubahan widget, pratinjau dua bahasa, validasi opsi, batas definisi NPWP dan penonaktifan tanpa kehilangan data.
- [ ] **PB-07** Setelah PB-05 dan PB-06, hubungkan unduhan dan unggahan JSON di editor ke mekanisme CLI yang sama. Tampilkan perubahan izin dan konflik sebelum konfirmasi. Uji CSRF, file rusak dan pratinjau yang kedaluwarsa.

### 5. Penerimaan

- [ ] **PB-11** Setelah PB-07, PB-09, PB-10 dan PB-13, jalankan V1–V12 di bawah. Dokumentasikan penggunaan PHP, registrasi target baru di aplikasi termasuk rencana lampiran BusinessPartner, perlindungan dan pemulihan foto, sinkronisasi definisi, serta pemasangan, pembaruan dan pemulihan snapshot wilayah.

## Verifikasi penerimaan

Gunakan akun dan database sementara. Isi kolom bukti dengan tautan ke bagian tugas di [EVIDENCE.md](EVIDENCE.md). Tanda “—” berarti belum diuji.

| ID | Skenario dan hasil yang diharapkan | Bukti |
| --- | --- | --- |
| V1 | Buat dua set contoh di UI. Pengguna yang tergabung di dua entitas memiliki satu profil pribadi. Setiap entitas menyimpan alamat dan NPWP sendiri. Cari NPWP dengan dan tanpa pemisah. Hasil harus tepat, nol awal utuh, kueri kosong ditolak dan pencarian umum tidak mencocokkan JSON. | [Pencarian umum](EVIDENCE.md#pb-02) · [Pencarian NPWP CRUD](EVIDENCE.md#pb-09) (parsial, editor set belum) |
| V2 | Tulis lewat PHP lalu baca di UI dan sebaliknya setelah memuat ulang. Untuk NPWP, uji beberapa NULL, edit tanpa mengubah nomor, pengosongan, penolakan duplikat lintas perusahaan meski format berbeda, dan ketiadaan salinan JSON. Uji string berawalan nol, integer nol, `false`, tanggal, pilihan jamak, dan nilai kosong. Tolak kode asing, tipe salah, tanggal tidak sah, URL non-HTTP(S), pecahan pada integer, pilihan ganda berulang atau berlebih dan akses tanpa izin, tanpa mutasi parsial. | [Penyimpanan dan indeks](EVIDENCE.md#pb-02) · [Nilai PHP dan NPWP](EVIDENCE.md#pb-03) · [Form CRUD](EVIDENCE.md#pb-09) · [My profile](EVIDENCE.md#pb-10) (parsial, penerimaan menyeluruh belum) |
| V3 | Ganti widget pilihan tunggal dari dropdown ke radio dan bahasa dari Inggris ke Indonesia. Kode tersimpan tetap sama. Tolak opsi palsu dan kombinasi widget yang tidak sesuai. | [Widget dan label](EVIDENCE.md#pb-01) · [Form en/id](EVIDENCE.md#pb-08) · [Label CRUD](EVIDENCE.md#pb-09) (parsial, editor widget belum) |
| V4 | Siapkan snapshot sama di kedua instalasi. Ekspor A → impor ke B tanpa definisi atau nilai → ekspor B. Berkas identik, data profil, foto dan referensi privat tidak terbawa, impor ulang mengubah nol definisi. Bandingkan keluaran UI dan CLI. | [Ekspor dan diff komponen](EVIDENCE.md#pb-04) (parsial, impor dan CLI belum) |
| V5 | Impor satu batch berisi file valid dan file konflik. Pratinjau dan kegagalan impor tidak mengubah database. Uji versi asing, kode ganda, batas ukuran dan kedalaman, properti asing, penghapusan opsi lama, definisi NPWP yang tidak sesuai, perubahan izin dan konfirmasi kedaluwarsa. | [Validasi satu JSON](EVIDENCE.md#pb-01) saja |
| V6 | Nonaktifkan field, edit field lain, lalu aktifkan kembali. Nilai awal tetap ada. Pertahankan opsi historis tanpa bisa memilih ulang setelah dilepas. Uji aturan lebih ketat di editor dan impor, field wajib baru pada form penuh dan penulisan parsial, konfigurasi yang hanya ada di tujuan dan pemulihan dari versi Git sebelumnya. | [Perubahan parsial dan opsi lama](EVIDENCE.md#pb-03) (parsial, editor dan impor belum) |
| V7 | Uji menu dan URL langsung sebagai tamu, pengguna biasa, sesi Remember me dan Superadmin dengan login penuh. Coba ubah field terlarang melalui POST, CSRF tidak valid dan label berisi HTML. Pastikan pencarian NPWP memerlukan Superadmin, login penuh dan field aktif. Nomor tidak muncul di URL atau log. Uji akses pemilik hidden/read/edit termasuk Superadmin sendiri, kata sandi salah dan penulisan PHP tanpa hak. Kiriman terlarang tidak mengubah atau membocorkan data. Label tampil sebagai teks. | [Menu dan URL melalui kernel dan Chrome](EVIDENCE.md#pb-02) · [Izin layanan PHP dan regresi Chrome](EVIDENCE.md#pb-03) · [Rute pencarian dan foto](EVIDENCE.md#pb-08) · [CRUD dan pencarian NPWP](EVIDENCE.md#pb-09) · [Akses pemilik My profile](EVIDENCE.md#pb-10) (parsial, penerimaan menyeluruh belum) |
| V8 | Di MariaDB, uji dua transaksi menulis NPWP yang sama. Hanya satu berhasil. Uji penghentian migrasi bila data lama berbenturan. Uji instalasi baru dan upgrade MariaDB, sesi tanpa isi profil, pembuatan superadmin, login, profil, pengaturan aplikasi, menu User Management dan Application, serta perlindungan Superadmin. | [Migrasi, sesi, CLI dan regresi browser](EVIDENCE.md#pb-02) · [Konflik saat flush di SQLite](EVIDENCE.md#pb-03) (parsial) |
| V9 | Daftarkan target contoh ketiga di tes komponen. Jalankan definisi, form, validasi dan penggabungan nilai parsial tanpa kernel SIM, Doctrine, EasyAdmin, `User` atau `CompanyEntity`. | [Definisi target ketiga](EVIDENCE.md#pb-01) · [Validasi dan penggabungan](EVIDENCE.md#pb-03) · [Form target ketiga](EVIDENCE.md#pb-08) |
| V10 | Gunakan field wilayah di profil pengguna dan entitas. Uji negara, wilayah dan kota di Indonesia, kasus teritori, kota tanpa state hanya jika relasi langsung terbukti (gunakan fixture bila tidak ada), penggantian induk, label di kedua bahasa dan kiriman kombinasi ID palsu lewat form serta PHP. Uji izin rute pencarian dan pastikan form memakai snapshot lokal. | [Kontrak](EVIDENCE.md#pb-01) dan [katalog lokal](EVIDENCE.md#pb-12) · [Jalur aktif lewat PHP](EVIDENCE.md#pb-03) · [Nilai historis](EVIDENCE.md#pb-13) · [Form dan rute pencarian](EVIDENCE.md#pb-08) · [Wilayah CRUD](EVIDENCE.md#pb-09) · [Wilayah My profile](EVIDENCE.md#pb-10) (parsial, penerimaan menyeluruh belum) |
| V11 | Uji pembaruan katalog dengan nama berubah, ID hilang atau diganti, dan kota berpindah induk. Nilai historis tetap terbaca dan bertahan saat field lain diedit. Checksum salah, referensi ambigu atau kegagalan impor harus mempertahankan snapshot aktif. Periksa kredit dan NOTICE. Instalasi kedua dengan snapshot yang sama mendapatkan pilihan setara setelah impor definisi. | [Impor atomik, kegagalan dan kredit](EVIDENCE.md#pb-12) · [Pembaruan historis](EVIDENCE.md#pb-13) (parsial, impor definisi belum) |
| V12 | Pada User dan CompanyEntity, uji foto sah lewat PHP dan form, tampil sesuai izin, ganti, kosongkan, hapus dan nonaktifkan. Tolak tipe palsu, SVG, ukuran atau dimensi berlebih, ID asing, akses URL lintas record dan unggah sekaligus hapus. Kata sandi salah, CSRF gagal atau transaksi gagal mempertahankan foto lama tanpa berkas baru tersisa. Periksa pembersihan setelah commit dan pemulihan cadangan. | [Definisi image](EVIDENCE.md#pb-01) · [Penyimpanan foto lewat PHP](EVIDENCE.md#pb-03) · [FileType dan rute foto](EVIDENCE.md#pb-08) · [Unggah CRUD](EVIDENCE.md#pb-09) · [Foto pemilik My profile](EVIDENCE.md#pb-10) (parsial, penerimaan menyeluruh belum) |

## Pemeriksaan teknis saat implementasi

- **PB-01** Jalankan `composer validate`, `composer dump-autoload --no-scripts` dan `vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/ProfileBuilder`. Ulangi tes mandiri saat komponen berubah.
- **PB-02 dan PB-12** Pastikan target database benar sebelum `php bin/console doctrine:migrations:diff` untuk perubahan mapping. Tinjau SQL, uji migrasi di MariaDB 10.11 terpisah, lalu jalankan `php bin/console doctrine:migrations:status` dan `php bin/console doctrine:schema:validate`.
- **Integrasi SIM** Jalankan `php bin/console lint:container` sesudah perubahan DI. Sebelum mengubah EasyAdmin atau tesnya, baca `.agents/skills/easyadmin/SKILL.md`. Sesuaikan dan jalankan `node tests/auth.cjs` pada setiap perubahan profil, CRUD, login atau akses. Uji kedua bahasa serta menu dan URL langsung.
- **Rute admin** Setelah perubahan rute, jalankan `php bin/console cache:clear` dan `php bin/console debug:router`. Verifikasi urutan aturan di `config/packages/security.yaml` dan pemeriksaan controller.
- **PB-11** Jalankan tes mandiri komponen, tes layanan nilai SIM dan tes CLI definisi serta katalog. Perbarui dan jalankan `node tests/auth.cjs` untuk alur browser dengan Chrome dan SQLite sementara di port 18767. Uji migrasi MariaDB secara terpisah karena skema SQLite dibuat dari mapping.
- **PB-11** Jalankan `php bin/console lint:container`, `php bin/console lint:yaml config translations` dan `php bin/console lint:twig templates`. Catat hasil verifikasi V1–V12 sebelum menandai tahap selesai.
