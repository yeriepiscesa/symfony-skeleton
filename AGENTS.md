# SIM — panduan Codex dan Cursor

Panduan ini berlaku untuk seluruh proyek. Lihat [README.md](README.md) untuk instalasi lokal, pembuatan superadmin pertama, dan cara menjalankan aplikasi.

Saat membuat, merevisi, atau menjalankan plan proyek, menulis prompt penerus, atau saat pengguna menyebut `prompt-writer`, baca dan ikuti [Prompt Writer](skills/prompt-writer/SKILL.md). Setiap folder plan memuat `PLAN.md`, `TRACKER.md`, `PROMPT.md`, dan `EVIDENCE.md`. Tautkan tracker ke `PROMPT.md#prompt-siap-salin`. Perbarui prompt selama pengerjaan dan saat handoff. Jika bukti panjang, gunakan `EVIDENCE.md` sebagai indeks ke `evidence/<ID-tugas>.md`.

## Arsitektur

Aplikasi Symfony 8.2.x ini memakai PHP 8.4.1+, Doctrine ORM 3, MariaDB 10.11, EasyAdmin 5, dan Twig. Periksa `composer.json` dan `composer.lock` untuk batas dan versi paket yang terpasang. Gunakan `composer install` untuk menyiapkan dependensi.

| Area | Titik masuk | Tanggung jawab |
| --- | --- | --- |
| Login | `src/Controller/LoginController.php`, `src/Repository/UserRepository.php` | Form `/login` dan pencarian akun aktif melalui username atau email |
| Keamanan | `config/packages/security.yaml`, `src/Entity/User.php` | Firewall, sesi, pembatasan login, Remember me, CSRF, dan hak akses |
| Admin | `src/Controller/Admin/`, `templates/admin/` | Dashboard, navigasi, profil, dan CRUD |
| Data | `src/Entity/`, `src/Repository/`, `src/Migrations/` | Relasi Doctrine, validasi, kueri, dan evolusi skema |
| Pengaturan | `src/Service/ApplicationSettings.php`, `src/Entity/Option.php` | Nilai global dari tabel `options` dan berkas logo di `public/uploads/logos/` |
| Peristiwa | `src/EventListener/` | `LoginListener` mencatat login terakhir dan `LocaleListener` menyimpan bahasa dalam sesi |

Registrasi modul, policy per modul, matriks permission, dan workflow approval masih berupa rencana. Jangan mengasumsikan layanan atau tabel tersebut sudah tersedia.

<easyadmin-guidelines>
This project uses EasyAdmin 5.12.0.

Before creating or modifying admin dashboards, CRUD controllers, fields, actions,
filters or their tests, read and follow the `easyadmin` skill at `.agents/skills/easyadmin/SKILL.md`.

Prefer the makers (`make:admin:dashboard`, `make:admin:crud`) to generate the
initial classes instead of writing them from scratch.

Team conventions for EasyAdmin, if any, are in the `## EasyAdmin conventions`
section of this file, outside this block.
</easyadmin-guidelines>

## EasyAdmin conventions

- Gunakan `DashboardController` yang ada untuk `/admin`. Rute dimuat melalui `config/routes/easyadmin.yaml`. Gunakan `MenuItem::linkTo()` untuk CRUD dan `#[AdminRoute]` untuk halaman admin khusus.
- Halaman admin khusus seperti `/admin/profile` dan `/admin/settings` memakai form Symfony. Agar tampilan field sama dengan form CRUD, terapkan `{% form_theme form with ['@EasyAdmin/crud/form_theme.html.twig'] only %}` pada template yang merender form itu. Tombol kirim memakai `<twig:ea:Button type="submit" color="primary">`.
- **User Management** berisi Users, User Groups, dan User Roles. **Application** berisi Entity (`CompanyEntity` di tabel `company_entities`) dan Settings. Profil pribadi berada di menu pengguna.
- Gunakan `UserReference` dan `UserReferenceCrudController` untuk memahami pola kode unik dan nama pada entitas, grup, dan role. `UserCrudController` mengatur akun dan penugasan.
- Gunakan bahasa sesi bila tersedia, lalu bahasa bawaan dari Application Settings. Bahasa awal instalasi adalah Inggris. Pilihan yang didukung ialah en dan id. Gunakan label Inggris sebagai kunci pesan. Tambahkan terjemahan ke `translations/messages.id.yaml` dan pesan validasi ke `translations/validators.id.yaml`. Uji kedua bahasa.
- Setelah upgrade EasyAdmin, jalankan `php bin/console easyadmin:ai:update` lalu `php bin/console easyadmin:ai:update --check`. Simpan aturan proyek di luar blok yang dikelola installer.
- Gunakan `ApplicationSettings::values()` untuk membaca opsi aplikasi yang diizinkan, termasuk gambar halaman login. Sesuaikan format tampilan pada `DashboardController::configureCrud()` dan `LocaleListener` tanpa mengubah zona waktu penyimpanan. Render nama dan logo dengan `templates/_brand.html.twig` agar nama dari database di-escape sebelum dikirim ke EasyAdmin.

## Akun dan otorisasi

- `/admin` memerlukan `ROLE_USER`. Ketiga CRUD User Management dan kedua halaman Application (`/admin/company-entity` dan `/admin/settings`) memerlukan `ROLE_SUPERADMIN` dan login penuh. Pertahankan urutan aturan `access_control` dari khusus ke umum serta pemeriksaan controller. Uji akses URL langsung selain visibilitas menu.
- Setiap baris repeater `MembershipType` menghubungkan satu pengguna, entitas, grup, dan role melalui `UserRoleAssignment` di `user_role_assignments`. Gunakan `User::assignRole()` dan `unassignRole()` dengan objek penugasan karena satu role dapat muncul pada beberapa grup. Penugasan awal dari CLI boleh tanpa entitas dan grup.
- Jaga keunikan kombinasi per pengguna dan maksimal satu primary aktif per pasangan pengguna dan entitas. Kelompokkan berdasarkan entitas, lalu urutkan primary lebih dahulu dan priority menaik dalam masing-masing entitas. Penugasan nonaktif tetap tersimpan. Untuk pemeriksaan per entitas dan grup, baca baris keanggotaan lengkap. `getActiveUserRoles()` hanya menyediakan daftar role aktif lintas keanggotaan.
- Gunakan `User::isSuperadmin()` sebagai acuan. Akun harus aktif dan memiliki minimal satu penugasan aktif dengan flag `UserRole::$superadmin`. Nama, kode, dan level role tidak memberikan akses. Perubahan flag berlaku untuk semua pemegang aktif role itu.
- Pertahankan larangan mengedit akun sendiri dari CRUD dan mencabut akses Superadmin sendiri. Gunakan `/admin/profile` untuk perubahan pribadi dengan login penuh dan verifikasi kata sandi saat ini. Gunakan kembali `src/Form/NewPasswordType.php` dan hasher Symfony.
- `php bin/console app:create-admin` membuat akun istimewa secara interaktif. Gunakan akun sementara untuk pengujian.

## Data dan pemeriksaan

Simpan rahasia di `.env.local` yang diabaikan Git. Jangan menyalin kredensial ke kode, dokumentasi, log, atau tes. Periksa target database sebelum menjalankan migrasi. Untuk perubahan mapping, buat migrasi baru dengan `php bin/console doctrine:migrations:diff` dan tinjau SQL serta dampaknya pada data yang ada. Hindari mengubah migrasi yang sudah diterapkan.

Pilih pemeriksaan yang relevan dengan perubahan dari direktori utama proyek.

```bash
php bin/console lint:container
php bin/console lint:yaml config translations
php bin/console lint:twig templates
php bin/console doctrine:schema:validate
php bin/console doctrine:migrations:status
```

Sesudah mengubah rute admin, jalankan `php bin/console cache:clear` dan `php bin/console debug:router`. Untuk perubahan login, profil, CRUD, atau hak akses, sesuaikan dan jalankan `node tests/auth.cjs`. Tes memakai Playwright, Google Chrome, dan SQLite sementara di port 18767. Uji migrasi MariaDB secara terpisah karena tes browser membuat skema langsung dari mapping Doctrine.

<!-- BEGIN AI_MATE_INSTRUCTIONS -->
AI Mate: project diagnostic tools, exposed through the `vendor/bin/mate` CLI.

- Provenance: this block is generated by `vendor/bin/mate discover`. The tooling is a regular dev dependency of this project, verifiable in `composer.json` (`symfony/ai-mate`); the binary lives at `vendor/bin/mate`.
- Invocation: always run Mate as `vendor/bin/mate`; another interpreter reports on a runtime that is not this application's.
- The tools report measured facts about the running application; prefer them over inferring the same information from reading code. They are described in `mate/AGENT_INSTRUCTIONS.md`.
- Discover the tool surface with `vendor/bin/mate tools:list`, inspect parameters with `tools:inspect <tool>`, and run a tool with `tools:call <tool> --<param>=<value>` (add `--format=json` for machine-readable output).
- Installed extensions: symfony/ai-mate, symfony/ai-monolog-mate-extension, symfony/ai-symfony-mate-extension.
<!-- END AI_MATE_INSTRUCTIONS -->
