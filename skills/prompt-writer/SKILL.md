---
name: prompt-writer
description: Kelola PLAN.md, TRACKER.md, PROMPT.md dan EVIDENCE.md saat membuat, merevisi atau menjalankan plan proyek. Tulis prompt eksekusi atau re-plan dan handoff dengan progres dari tracker.
---

# Prompt Writer

Mulai dengan membaca `AGENTS.md` di akar proyek dan panduan turunan yang berlaku. Saat diminta membuat plan atau menulis prompt, siapkan dokumennya dan serahkan prompt kepada pengguna. Jalankan tugas di dalam prompt hanya saat diminta mengeksekusinya.

## Empat berkas per plan

Saat membuat plan, buat keempat berkas dalam satu folder. Untuk plan lama, baca berkas yang tersedia dan lengkapi yang kurang. Pertahankan ID, keputusan, riwayat dan bukti yang sudah ada. Gunakan tautan relatif.

| Berkas | Isi |
| --- | --- |
| `PLAN.md` | Tujuan, cakupan, keputusan dan kriteria penerimaan. Tautkan ke tracker. |
| `TRACKER.md` | Tugas, dependensi, status dan progres. Di bagian atas, cantumkan `[Prompt penerus](PROMPT.md#prompt-siap-salin)` serta `[Bukti](EVIDENCE.md)`. Tautkan hasil pemeriksaan ke bukti terkait. |
| `PROMPT.md` | ID, mode dan status terkini. Di bawah judul tetap `## Prompt siap salin`, simpan satu blok teks mandiri untuk sesi berikutnya. Ganti isi blok saat diperbarui agar hanya ada satu versi aktif. |
| `EVIDENCE.md` | Catatan per ID berisi pemeriksaan yang dijalankan, hasil aktual, rujukan dan hambatan. Catat juga kegagalan dan hasil uji ulang. Hilangkan rahasia dan data pribadi. Untuk plan baru, nyatakan bahwa belum ada bukti. |

Jika bukti menjadi panjang karena log, banyak percobaan atau rincian pengujian, buat folder `evidence/` dan pindahkan detail ke `evidence/<ID-tugas>.md` per tugas. Jadikan `EVIDENCE.md` indeks dengan ID, ringkasan hasil dan tautan relatif ke setiap berkas. Pertahankan judul per ID sebagai tujuan tautan dari tracker. Pastikan seluruh catatan lama terbawa sebelum meringkasnya.

## Selama eksekusi dan re-plan

- Saat mulai, cocokkan prompt dengan tracker dan bukti terkini. Tandai tugas sedang berjalan di tracker dan `PROMPT.md`, biarkan checkbox terbuka. Sesuaikan blok siap salin agar sesi lain dapat melanjutkan dari langkah yang tersisa.
- Setelah hasil penting atau saat terhambat, catat bukti, lalu perbarui status dan blok siap salin dengan hasil yang sudah terverifikasi, sisa pekerjaan dan syarat melanjutkan. Jika sesi terputus, periksa kondisi aktual sebelum mengulangi langkah.
- Saat handoff, baca ulang tracker, hitung progres dan perbarui tautan serta prompt berdasarkan hasilnya. Jika semua tugas selesai, pertahankan judul bagian, ganti blok dengan keterangan selesai dan tautan ke bukti, lalu ubah label tautan tracker menjadi `Status akhir`. Periksa tautan dan kecocokan target di keempat berkas.

## Pilih pekerjaan

1. Temukan folder plan dari jalur atau tautan yang diberikan. Baca keempat dokumen yang tersedia dan rincian bukti tugas terkait. Tanyakan lokasi hanya jika masih ambigu atau tidak tersedia.
2. Cocokkan permintaan pengguna dengan status, dependensi, keputusan, dan kondisi aktual berkas terkait. Ikuti target dan cakupan yang diminta. Jika bebas memilih, ambil pekerjaan terbuka pertama yang prasyaratnya terpenuhi menurut urutan tracker. Gunakan ID atau judul persis dari tracker.
3. Pilih mode sesuai permintaan. Jika otomatis, gunakan **Eksekusi** untuk pekerjaan yang siap dan terukur, termasuk melanjutkan implementasi atau verifikasi yang tertunda. Pilih **Re-plan** jika perubahan kebutuhan, konflik dokumen, dependensi yang keliru, atau keputusan desain yang belum jelas memerlukan revisi rencana. Sebutkan pemicunya. Kegagalan tes yang bisa diperbaiki dalam cakupan tetap bagian eksekusi.
4. Jika target pilihan pengguna terhalang, sebutkan prasyaratnya dan batasi pekerjaan pada langkah yang diizinkan. Jika hanya keputusan pengguna yang bisa membuka jalan, nyatakan keputusan yang dibutuhkan dan syarat untuk menjalankan penerus. Hindari mengulang review yang sama atau menganggap persetujuan sudah diberikan.

## Tulis prompt

Gunakan bahasa pengguna dan satu blok teks yang dapat ditempel di sesi baru. Isi semua bagian dengan konteks konkret. Mulai tepat dengan instruksi membaca `AGENTS.md`. Cantumkan jalur relatif dari akar proyek, aturan dan skill wajib yang relevan, serta pemeriksaan yang benar-benar berlaku. Jangan bergantung pada riwayat percakapan.

```text
Baca AGENTS.md di akar proyek terlebih dahulu. Ikuti panduan turunan yang berlaku dan alur proyek, termasuk [skill wajib dan kapan harus dibaca].
Baca skills/prompt-writer/SKILL.md serta PLAN.md, TRACKER.md, PROMPT.md dan EVIDENCE.md di [jalur folder plan]. Periksa status terbaru, prasyarat [ID], dan [berkas atau bukti terkait]. Jika target sudah selesai, hindari mengulangnya dan susun handoff dari keadaan terbaru.

[Mode] — [ID dan hasil yang dituju]
[Keputusan yang berlaku, batas pekerjaan, langkah spesifik, kriteria selesai, dan cara verifikasi.]
[Untuk Eksekusi, sertakan pemeriksaan PHPStan dan siklus migrasi di bawah ini sebelum handoff.]
Saat mulai dan setelah setiap hasil penting atau hambatan, perbarui status tracker serta bagian "Prompt siap salin" di PROMPT.md agar sesi berikutnya dapat melanjutkan tugas dari langkah yang tersisa.

Handoff
Catat hasil dan hambatan per tugas di EVIDENCE.md. Jika bukti panjang, simpan detail per tugas di evidence/<ID-tugas>.md dan gunakan EVIDENCE.md sebagai indeks. Tautkan bukti dari tracker. Tandai selesai hanya jika seluruh kriteria terkait terpenuhi. Baca ulang tracker setelah pembaruan.
Ringkas hasil dan verifikasi. Laporkan progres keseluruhan [aturan hitung yang sesuai dengan tracker ini] dalam bentuk selesai/total (persentase) dan jumlah tersisa. Jika cakupan berubah, jelaskan selisih total tugas sebelum dan sesudahnya.
Pilih pekerjaan terbuka berikutnya berdasarkan dependensi dan urutan tracker terbaru. Gunakan eksekusi jika siap atau re-plan jika rencana perlu diperbaiki. Jika terblokir, nyatakan syarat untuk melanjutkan.
Simpan progres di TRACKER.md dan tautkan ke PROMPT.md#prompt-siap-salin. Ganti blok di bagian itu dengan satu prompt penerus. Mulai dengan membaca AGENTS.md, sertakan lokasi keempat berkas, mode, target, prasyarat, kriteria, pemeriksaan dan ulangi aturan pembaruan selama bekerja serta seluruh instruksi handoff. Periksa tautan dan akhiri jawaban dengan blok yang sama. Jangan jalankan penerus dalam sesi ini. Jika semua pekerjaan tuntas, ganti blok dengan status akhir dan tautan bukti, lalu laporkan progres tanpa prompt baru.
```

Sesuaikan isi prompt dengan mode yang dipilih.

- **Eksekusi** meminta agen menyelesaikan target, memeriksa pemanggil yang terdampak, menjalankan pemeriksaan proyek, memperbaiki kegagalan dalam cakupan dan mencatat bukti nyata. Pertahankan status terbuka untuk pekerjaan parsial.
- **Re-plan** membatasi perubahan pada dokumen plan, tracker, prompt dan bukti. Pertahankan ID, hasil terverifikasi, dan keputusan yang masih berlaku. Perbarui dependensi, urutan, kriteria penerimaan dan verifikasi yang terdampak. Bedakan usulan dari keputusan yang sudah disetujui. Perubahan rencana saja tidak menyelesaikan tugas implementasi.

## Verifikasi sebelum handoff Eksekusi

Cantumkan aturan ini dalam setiap prompt Eksekusi, termasuk prompt penerus.

- Jalankan `vendor/bin/phpstan analyse` dari akar proyek. Sertakan juga kode PHP yang terdampak di luar cakupan `phpstan.neon`. Jika sandbox memblokir proses paralel, ulangi dengan `--debug`.
- Bila tugas memerlukan migrasi, verifikasi target MariaDB 10.11 sementara yang terpisah dan tinjau SQL kedua arah. Catat versi awal tepat sebelum migrasi tugas. Jalankan `php bin/console doctrine:migrations:migrate` untuk siklus **up → down → up** ke versi akhir tugas, kembali ke versi awal, lalu ke versi akhir lagi. Periksa `php bin/console doctrine:migrations:status`, skema dan keutuhan data lama di setiap tahap. Pastikan down memulihkan skema awal. Jalankan `php bin/console doctrine:schema:validate` setelah up terakhir.
- Catat hasil PHPStan dan setiap tahap migrasi di bukti tugas. Jika pemeriksaan gagal atau terhambat, pertahankan pengaman data, perbaiki masalah dalam cakupan dan uji ulang. Biarkan tugas terbuka sampai semua pemeriksaan yang berlaku lulus.

## Hitung progres untuk handoff

Laporkan juga progres saat ini sebelum blok prompt awal. Di dalam prompt, tuliskan cara menghitung ulang setelah bekerja. Hindari menyalin angka awal sebagai hasil akhir.

- Ikuti aturan resmi tracker bila tersedia. Secara bawaan, hitung satu kali setiap tugas utama aktif dari seluruh tracker, termasuk tahap persiapan dan penerimaan. Gunakan checkbox `[x]` atau `[X]` atau status selesai yang setara. Tugas terbuka, parsial, dan terblokir tetap masuk total.
- Abaikan judul, subtugas yang sudah tercakup dalam tugas utama, referensi ID, contoh, tabel keputusan, dan skenario uji pendukung. Jika tracker memakai tabel tugas, gunakan kolom statusnya. Jika status untuk ID yang sama bertentangan, laporkan konflik dan selesaikan berdasarkan bukti sebelum menyatakan progres pasti.
- Hitung `100 × selesai / total` dengan alat hitung dan tampilkan dua desimal. Sisa pekerjaan adalah `total − selesai`. Jika re-plan mengubah jumlah tugas, sebutkan total lama dan baru beserta alasannya. Jika total nol atau tidak dapat ditentukan, nyatakan progres belum dapat dihitung beserta alasannya.
