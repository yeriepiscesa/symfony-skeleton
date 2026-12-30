# Bukti Profile Builder

[Rencana](PLAN.md) · [Tracker dan progres](TRACKER.md) · [Prompt siap salin](PROMPT.md#prompt-siap-salin)

## PB-00

Selesai setelah koreksi D2. Paket v1 disetujui dengan image untuk User dan CompanyEntity. Lampiran BusinessPartner menyusul. NPWP perusahaan opsional, dapat dicari dan unik bila diisi. SIM menyimpannya di kolom khusus. [Pemeriksaan proyek, uji Symfony dan sumber wilayah](evidence/PB-00.md). Ada risiko pencarian JSON bawaan di Entity. Uji boolean mandiri lulus. Rilis wilayah memuat perubahan induk tanpa perubahan ID. Pemeriksaan JSON, dependensi dan tautan lokal lulus.

## PB-01

Selesai. Autoload PSR-4, model definisi JSON v1 untuk sepuluh tipe dan kontrak region tersedia. Composer, PHPStan dan PHPUnit mandiri lulus (100 tes, 278 asersi), tanpa memuat kernel, SIM, Doctrine atau EasyAdmin. [Pemeriksaan dan hasil uji](evidence/PB-01.md)

## PB-02

PB-02 selesai. Pengguna mengonfirmasi pesan sukses akhir tes Chrome dengan SQLite sementara, termasuk pencarian kode dan nama dalam en/id, menu, URL langsung, akun, profil, role dan keanggotaan. [Rincian PB-02](evidence/PB-02.md#hasil-browser-dari-terminal-pengguna)

PHPUnit (134 tes), komponen mandiri (100 tes) dan lint DI kembali lulus. [Instalasi baru dan upgrade MariaDB 10.11.14](evidence/PB-02.md#migrasi-mariadb-101114) lulus pada sesi sebelumnya.

## PB-12

Selesai. Kedua GZIP v6.6.0-export.2, LICENSE dan lima NOTICE terverifikasi. Katalog aktif berisi 250 negara, 5.327 state dan 178.546 kota. Pratinjau, impor ulang atomik dan penolakan konflik lulus. PHPUnit 137 tes dan 674 asersi, PHPStan --debug dan lint DI lulus. Tanpa migrasi. [Rincian PB-12](evidence/PB-12.md)

## PB-03

Selesai. Layanan nilai, NPWP kolom khusus dan foto privat tersedia. PHPUnit 190 tes, komponen 139 tes, PHPStan, lint DI dan tes Chrome en/id lulus. Mapping tidak berubah. [Rincian PB-03](evidence/PB-03.md#verifikasi-chrome-dan-penutupan)

## PB-13

Selesai. Fixture ID hilang, ID diganti dan kota berpindah induk lulus. Label serta nilai historis bertahan, penulisan baru ke jalur tidak aktif ditolak, dan pratinjau hanya menampilkan jumlah. PHPUnit 199 tes, komponen 140 tes, PHPStan, lint dan tes Chrome lulus. Mapping tidak berubah. Snapshot v6.6.0-export.2 tetap aktif. [Rincian PB-13](evidence/PB-13.md#verifikasi-akhir)

## PB-08

Selesai. Tipe form komponen, pencarian wilayah lokal, FileType non-mapped dan rute foto privat tersedia. PHPUnit 209 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome en/id lulus. Mapping tidak berubah. [Rincian PB-08](evidence/PB-08.md#verifikasi-akhir)

## PB-09

Selesai. Form Profile Builder terpasang pada Users dan Application → Entity. Pencarian NPWP POST ber-CSRF menemukan nomor setelah normalisasi. Duplikat, kueri kosong, akses langsung, foto, isolasi, edit diri sendiri dan keutuhan role diuji. PHPUnit 213 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome en/id lulus. Mapping tidak berubah. [Rincian PB-09](evidence/PB-09.md#verifikasi-akhir)

## PB-10

Selesai. My profile menampilkan field pemilik `read` dan `edit`, memakai subform tanpa mapping, login penuh dan kata sandi saat ini. Unggah, ganti dan hapus foto, kata sandi salah, akses hanya-baca, kiriman tersembunyi dan ganti kata sandi diuji. PHPUnit 216 tes, komponen 146 tes, PHPStan, lint, rute dan tes Chrome en/id lulus. Mapping tidak berubah. [Rincian PB-10](evidence/PB-10.md#verifikasi-akhir)

## PB-04

Terbuka. Ekspor deterministik dan perbandingan definisi tersedia di komponen. Tes mandiri 151 tes, PHPStan, lint dan tes Chrome lulus. PHPUnit tanpa `SIM_REGION_SOURCE` melewati 2 tes karena sumber GZIP terverifikasi tidak ada. Dataset tidak diunduh. [Rincian PB-04](evidence/PB-04.md)

## Pencatatan per tugas

Gunakan judul sesuai ID tugas, misalnya `## PB-00`. Catat pemeriksaan atau perintah, hasil aktual, rujukan ke keputusan atau skenario terkait, dan hambatan. Simpan riwayat kegagalan serta hasil uji ulang tanpa kredensial atau nilai profil.

Jika bukti menjadi panjang, pindahkan rincian ke satu berkas per tugas dalam folder `evidence/`, misalnya `evidence/PB-00.md`. Pertahankan judul tiap ID di sini sebagai indeks berisi ringkasan hasil dan tautan ke berkas terkait agar tautan dari tracker tetap berlaku.
