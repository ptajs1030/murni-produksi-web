# Rencana Implementasi: Backup DB (Lokal + Google Drive + Telegram) & Dev Panel

Dokumen perencanaan implementasi fitur Backup Database dan Standalone Developer Panel di **Murni Produksi Web** (`murni-produksi-web`), mengacu pada blueprint `inventory-toko-murni-v2/docs/update-backup-db/REUSABLE_IMPLEMENTATION_GUIDE.md` dan implementasi aktual di `inventory-toko-murni-v2`.

> **Status:** Draft Final untuk Review (belum ada kode aplikasi yang diubah).

---

## 1. Perbandingan Stack & Kondisi Project Saat Ini

| Aspek | `inventory-toko-murni-v2` (Referensi) | `murni-produksi-web` (Target) | Implikasi Adaptasi |
| --- | --- | --- | --- |
| Framework | Laravel 12, PHP `^8.2` | Laravel 12, PHP `^8.2` | Kompatibel langsung |
| Frontend | Inertia.js v2 + Vue 3 + Bootstrap 5 | Inertia.js v2 + Vue 3 + Bootstrap 5 + Tailwind | Kompatibel langsung; `npm run build` juga menjalankan SSR (`vite build --ssr`) |
| Log Viewer | `rap2hpoutre/laravel-log-viewer:^2.5` | Belum terpasang | Perlu `composer require rap2hpoutre/laravel-log-viewer:^2.5` |
| Sistem Role | Spatie Permission (`hasRole('Super Admin')`, `SysMenu`) | Kolom string `users.role` (`owner`, `admin`, `operator`) + `RoleMiddleware` (`role:owner,admin`) + `User::isOwner()` | Sesuaikan cek role di Model & Controller (lihat Bagian 2) |
| Menu Sidebar | Tabel `sys_menu` (via migration) | Statis di `resources/js/Config/menus.js` | Tidak perlu migrasi `sys_menu`; tambah entri di `menus.js` |
| SoftDeletes `User` | Ya (`->withTrashed()` di relasi `creator()`) | **Tidak** (`users` tidak punya `deleted_at`) | Hapus `->withTrashed()` di `DatabaseBackup::creator()` |
| Middleware Lokal | Ada `AutoLoginLocal` | Tidak ada | Tidak perlu pengecualian di `AutoLoginLocal` |
| `app_name` Override | Dari tabel `app_settings` | Dari tabel `app_settings` (`HandleInertiaRequests` & `SettingController`) | Pakai `config('backup.app_name')` yang baca `env('APP_NAME', 'Laravel')` |
| Flash Toast | Helper `toast_success()` / `toast_error()` | Helper `toast_success()` / `toast_error()` (`app/Helpers/helpers.php`) | Kompatibel langsung |
| Optimasi Sistem | `SystemOptimizeController` | Sudah ada `SystemOptimizeController` (`/system/optimize`) | Dibiarkan tetap berjalan, tidak bentrok dengan Dev Panel |
| Fitur API | - | Sanctum API (`routes/api.php`) + Scramble docs (`/docs/api`) | Dipantau read-only di Dev Panel (*API & Token Overview*) |
| Log Produksi | - | Model `LogProduksi` (tabel `log_produksi`) | Dipantau read-only di Dev Panel (*Log Produksi Viewer*) |
| Storage Upload | - | `Storage::disk('public')` (`CoreProductImage` & `app_logo`) | Dipantau read-only di Dev Panel (*Status Storage & Symlink*) |
| Queue / Scheduler | Tidak aktif | Tidak ada `dispatch()` / `ShouldQueue` aktif di `app/`; `routes/console.php` default | Queue monitor tidak ditambahkan |

---

## 2. Hak Akses & Fitur Riwayat Backup — **DIKUNCI**

Mengikuti struktur role yang sudah ada di `murni-produksi-web` serta kebutuhan hemat kuota Google Drive 15 GB:

- **Hak Akses Hapus Riwayat & File Google Drive (Locked)**:
  - **Hanya `owner`** (di aplikasi utama) dan **developer** (di Dev Panel) yang boleh menghapus riwayat backup maupun file di Google Drive.
  - Non-`owner` (`admin`, dll.) **tidak** melihat tombol hapus dan akan mendapat `403 Forbidden` bila memanggil endpoint `DELETE`.
  - Saat menghapus, tersedia opsi **hapus catatan riwayat saja** atau **hapus sekaligus file di Google Drive** (`delete_from_drive=1`, untuk mengosongkan kuota 15 GB).
  - *Pengaman:* jika opsi hapus di Google Drive dicentang tetapi API Google Drive gagal menghapus file (selain sudah tidak ada), catatan DB **tidak** dihapus supaya tidak meninggalkan file "yatim" yang diam-diam memakan kuota.
- **Route Aplikasi Utama** (`routes/web.php`):
  - Diletakkan di dalam grup middleware `auth` + `role:owner,admin` (selaras dengan seluruh menu web lain di `murni-produksi-web`, tanpa `verified`).
  - 4 route (`destroy` diproteksi `role:owner` + pengecekan `$user->isOwner()` di controller):
    ```php
    Route::prefix('system/database-backups')->name('database-backups.')->group(function () {
        Route::get('/', [DatabaseBackupController::class, 'index'])->name('index');
        Route::post('/', [DatabaseBackupController::class, 'store'])->name('store');
        Route::get('/{databaseBackup}/download', [DatabaseBackupController::class, 'download'])->name('download');
        Route::delete('/{databaseBackup}', [DatabaseBackupController::class, 'destroy'])
            ->middleware('role:owner')
            ->name('destroy');
    });
    ```
- **Menu Sidebar** (`resources/js/Config/menus.js`):
  - Diletakkan di bawah divider `SYSTEM` dengan `roles: ["owner", "admin"]` (ikon `fas fa-database`, nama `Backup Database`).
- **Pembatasan Data di Controller & Model** (`DatabaseBackup::scopeAccessibleBy` / `canBeAccessedBy`):
  - **`owner`** (`$user->isOwner()`, setara `Super Admin`): lihat, download ulang, & hapus **semua** riwayat backup lintas user (beserta opsi hapus file di Google Drive).
  - **Selain `owner`** (`admin`, serta aman bila suatu hari `operator` diberi akses): hanya lihat & download ulang riwayat backup **milik sendiri** (`created_by = $user->id`). **Tidak bisa menghapus.**
  - Semua user yang bisa membuka halaman boleh menekan tombol **Buat Backup & Unduh** (`POST /system/database-backups`).

---

## 3. Fitur Inti Backup Database

1. **Format & Driver Dump**: `.sql.gz`, mode hybrid `auto`:
   - Prioritas `mysqldump` (via `--defaults-extra-file` berizin `0600` yang dihapus di `finally`, agar password DB tidak muncul di `ps`).
   - Otomatis fallback ke pure PHP (`PDO` + `gzwrite`, batch insert default `300` baris) bila `proc_open` atau binary dibatasi di shared hosting.
2. **Isi SQL**:
   - Header: `SET FOREIGN_KEY_CHECKS=0;`
   - Tanpa `DROP TABLE IF EXISTS`
   - Footer: `SET FOREIGN_KEY_CHECKS=1;`
3. **Pola Nama File**: `backup_{DB_BACKUP_ENV_LABEL}_YYYYMMDD_HHMMSS_user{id}.sql.gz` (atau `_devpanel` bila dari Dev Panel).
4. **Penyimpanan Temp (0 MB permanen di server)**:
   - Simpan sementara di `storage/app/backups/` → upload Resumable ke Google Drive (OAuth 2.0, scope `drive.file`, chunk 5 MB) → simpan `gdrive_file_id` & `gdrive_url` → kirim notifikasi Telegram (fail-safe) → stream download ke browser (`->deleteFileAfterSend(true)`).
   - Jika upload Google Drive gagal: status tercatat `gdrive_failed` + `error_message`, file **tetap** di-download lokal agar backup tidak hilang.
5. **Download Ulang**: stream langsung dari Google Drive API via `gdrive_file_id` (cek metadata dulu agar error 404/403 tidak dikirim sebagai file korup).
6. **Notifikasi Telegram**:
   - Format pesan standar identik dengan `inventory-toko-murni-v2` (BERHASIL / LOKAL BERHASIL, UPLOAD GDRIVE GAGAL / GAGAL / TES KONEKSI).
   - Wajib HTML-escape & truncate `error_message` (maks. 1.200 karakter), dibungkus `try/catch` (fail-safe).
7. **UI Ramah Pengguna & Anti-Bocor** (`DatabaseBackups/Index.vue`):
   - Tidak menampilkan info teknis (`ENV`, `DRIVER`, `GOOGLE DRIVE`, kolom `Driver`, atau exception mentah).
   - Tombol hapus riwayat **hanya muncul untuk `owner`** (`isOwner === true`), disertai konfirmasi apakah ingin sekaligus menghapus file di penyimpanan cloud (untuk mengosongkan kuota).
   - Status ramah pengguna: `Berhasil`, `Tersimpan Lokal`, `Gagal`, `Diproses`.
   - Error HTTP `500` ke user memakai pesan generik; detail error asli tetap tercatat di `database_backups.error_message`, Dev Panel, Telegram, dan `laravel.log`.
   - `fetch()` download Blob membaca cookie `XSRF-TOKEN` (`X-XSRF-TOKEN`) dengan fallback `<meta name="csrf-token">`, aman terhadap 419 CSRF di navigasi SPA Inertia dan aman untuk **SSR** (akses `document`/`window` hanya di dalam event handler).

---

## 4. Skema Tabel `database_backups`

Dijalankan dengan `php artisan migrate` biasa (**jangan** `migrate:fresh`).

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | `BIGINT PK` | Auto increment |
| `file_name` | `VARCHAR UNIQUE` | Nama file `.sql.gz` |
| `size_bytes` | `BIGINT NULL` | Ukuran file |
| `backup_driver` | `VARCHAR(30) NULL` | `mysqldump` \| `php_pdo` |
| `backup_type` | `VARCHAR(30)` | `manual_app` \| `manual_dev_panel` |
| `gdrive_file_id` | `VARCHAR NULL INDEX` | File ID Google Drive |
| `gdrive_url` | `TEXT NULL` | `webViewLink` Google Drive |
| `local_downloaded_at` | `TIMESTAMP NULL` | Waktu backup di-download |
| `status` | `VARCHAR(30)` | `processing` \| `completed` \| `gdrive_failed` \| `failed` |
| `error_message` | `TEXT NULL` | Error teknis (hanya tampil di Dev Panel, Telegram, & log) |
| `created_by` | `FOREIGN ID NULL` | Relasi ke `users.id` (`nullOnDelete()`; `null` dari Dev Panel) |
| `timestamps` | `TIMESTAMP` | `created_at`, `updated_at` |

Index tambahan: `['created_by', 'created_at']` dan `status`.

---

## 5. Standalone Developer Panel (`/dev-panel`)

Seluruh arsitektur, auth terpisah, dan tampilan Blade standalone CSS inline (tanpa Vite/CDN) disamakan persis dengan `inventory-toko-murni-v2`, ditambah **3 menu read-only** khusus `murni-produksi-web`.

### Mekanisme Auth & Isolasi
- Middleware `DevPanelAuth`: jika `DEV_PANEL_ENABLED=false` → `abort(404)`.
- Session key terpisah (`dev_panel_authenticated`, `dev_panel_username`, `dev_panel_logged_in_at`), **tidak** menyentuh `Auth::check()`.
- `POST /login` dilindungi `throttle:5,1`, verifikasi username `hash_equals()`, password mendukung hash bcrypt/argon (`password_verify()`) maupun plain text (`hash_equals()`).
- Logout **hanya** menghapus session key Dev Panel (tidak memutus login user aplikasi utama).
- Caption login generik tanpa menyebut `.env`, nama variabel, atau detail session.
- Didaftarkan di `bootstrap/app.php` lewat `withRouting(then: ...)` dengan middleware `web` dan prefix dari `config('backup.dev_panel.prefix')`.

### Daftar Menu Dev Panel (8 Identik + 3 Tambahan Read-Only)

**Menu Inti (Identik + Tombol Hapus untuk Developer):**
1. **Riwayat Backup DB** (`/dev-panel/backups`) — semua riwayat lintas user, kolom `Driver`, `error_message` teknis, download stream Google Drive, tombol backup manual (`manual_dev_panel`, `created_by = null`), **dan tombol hapus riwayat** (`DELETE /dev-panel/backups/{databaseBackup}`) dengan opsi sekaligus hapus file di Google Drive (`delete_from_drive=1`) untuk jaga-jaga saat kuota 15 GB penuh.
2. **Laravel Logs** (`/dev-panel/logs`, `target="_blank"`) — integrasi langsung `rap2hpoutre/laravel-log-viewer`.

**Tools Tim Dev (Identik):**
3. **Info Server & Env** (`/dev-panel`) — read-only: versi PHP/Laravel/DB, `APP_ENV`, `APP_DEBUG`, driver backup, status `proc_open`/`exec`/`mysqldump`, ekstensi (`pdo_mysql`, `zlib`, `curl`), disk free/total, limit PHP, status cache config/route, status konfigurasi Google Drive & Telegram *(tanpa secret `.env`)*.
4. **Test Google Drive** (`/dev-panel/drive-test`) — validasi OAuth token + akses folder + tombol **Buat Folder Backup Otomatis** (scope `drive.file`, default nama folder: `murni-produksi-backup-{env_label}`).
5. **Test Telegram** (`/dev-panel/telegram-test`) — kirim pesan uji ke channel, tampilkan `chat_id` ter-masking, serta panduan setup urut bila belum terkonfigurasi.
6. **DB Health & Audit FK** (`/dev-panel/db-health`) — read-only: total tabel, perkiraan baris, ukuran data+index per tabel, dan deteksi otomatis orphan foreign key.
7. **Migration Status** (`/dev-panel/migrations`) — output read-only `php artisan migrate:status --no-ansi`.
8. **Clear Cache / Optimize** (`/dev-panel/optimize`) — tombol aman (`optimize:clear`, `cache:clear`, `config:clear`, `route:clear`, `view:clear`, `optimize`), tanpa perintah destruktif.

**Tools Khusus Murni Produksi (Tambahan — Read-Only):**
9. **Log Produksi Viewer** (`/dev-panel/production-logs`) — read-only dari tabel `log_produksi` (`LogProduksi::with(['product', 'createdBy'])`), paginated + filter pencarian sederhana (produk / pembuat / tanggal).
   - *Catatan implementasi:* di migrasi `log_produksi.description` bertipe `string`, namun di model `LogProduksi` di-cast sebagai `array`. View Dev Panel wajib aman menangani keduanya (`is_array` → `json_encode`, selain itu tampilkan sebagai teks).
10. **Status Storage & Symlink** (`/dev-panel/storage-status`) — read-only: cek apakah symlink `public/storage` aktif & mengarah ke `storage/app/public`, status keberadaan & izin tulis (`is_writable`) folder `storage/logs`, `storage/framework`, `storage/app/backups`, `storage/app/public`, `storage/app/public/settings`, serta jumlah file & total ukuran folder upload.
11. **API & Token Overview** (`/dev-panel/api-tokens`) — read-only: ringkasan jumlah token Sanctum aktif (`personal_access_tokens`), daftar nama token, pemilik (`tokenable_id` / nama user), `abilities`, `last_used_at`, `created_at`, `expires_at` (**tanpa pernah menampilkan nilai hash `token`**), serta tautan ke halaman dokumentasi API bawaan Scramble (`/docs/api`).

> **Tidak ada tombol destruktif DB:** tidak ada `migrate:fresh`, `truncate`, atau eksekusi raw SQL di Dev Panel. Tombol hapus di Dev Panel khusus untuk riwayat backup / file Google Drive backup dengan konfirmasi eksplisit.

---

## 6. Variabel `.env` yang Diperlukan

```env
# Label environment di nama file backup
DB_BACKUP_ENV_LABEL=dev

# Driver dump: auto | mysqldump | php
DB_BACKUP_DRIVER=auto
DB_BACKUP_MYSQLDUMP_BINARY=
DB_BACKUP_INSERT_BATCH_SIZE=300
DB_BACKUP_TIMEOUT=300

# Google Drive OAuth 2.0 (pisahkan GOOGLE_DRIVE_FOLDER_ID dari inventory-toko-murni-v2!)
GOOGLE_DRIVE_ENABLED=false
GOOGLE_DRIVE_CLIENT_ID=
GOOGLE_DRIVE_CLIENT_SECRET=
GOOGLE_DRIVE_REFRESH_TOKEN=
GOOGLE_DRIVE_FOLDER_ID=
GOOGLE_DRIVE_TIMEOUT=120

# Notifikasi Bot Telegram ke Channel
TELEGRAM_BACKUP_ENABLED=false
TELEGRAM_BOT_TOKEN=
TELEGRAM_CHANNEL_ID=
TELEGRAM_TIMEOUT=10

# Developer Panel (login & session terpisah)
DEV_PANEL_ENABLED=false
DEV_PANEL_PREFIX=dev-panel
DEV_PANEL_USERNAME=
# Jika hash bcrypt ($2y$...), WAJIB bungkus kutip tunggal '...'
DEV_PANEL_PASSWORD=
```

> **Penting:** Pisahkan `GOOGLE_DRIVE_FOLDER_ID` antara `murni-produksi-web` dan `inventory-toko-murni-v2` (serta pisahkan folder `dev` vs `prod`) agar file backup tidak tercampur.

---

## 7. Daftar File yang Akan Dibuat / Diubah

### Copy-Adapt dari `inventory-toko-murni-v2` (File Baru)
- `config/backup.php`
- `database/migrations/xxxx_create_database_backups_table.php`
- `app/Models/DatabaseBackup.php` *(adaptasi: hapus `->withTrashed()`, ganti `hasRole('Super Admin')` → `isOwner()`)*
- `app/Services/DatabaseBackupService.php`
- `app/Services/GoogleDriveService.php`
- `app/Services/TelegramNotificationService.php`
- `app/Http/Controllers/DatabaseBackupController.php` *(adaptasi: `isOwner()`, `destroy()` hanya boleh dipanggil `owner` + dukungan `delete_from_drive`)*
- `app/Http/Controllers/DevPanel/DevPanelAuthController.php`
- `app/Http/Controllers/DevPanel/DevPanelController.php` *(adaptasi: `suggestedFolder` → `murni-produksi-backup-{env}`, tambah method `deleteBackup()`, `productionLogs()`, `storageStatus()`, `apiTokens()`)*
- `app/Http/Middleware/DevPanelAuth.php`
- `routes/dev_panel.php` *(tambah route `DELETE /backups/{databaseBackup}`, `production-logs`, `storage-status`, `api-tokens`)*
- `resources/js/Pages/DatabaseBackups/Index.vue` *(adaptasi: prop `isOwner`, tombol hapus + opsi hapus file cloud hanya tampil bila `isOwner`)*
- `resources/views/dev-panel/`:
  - Copy-adapt 9 blade file dari referensi: `layout`, `login`, `dashboard`, `backups` *(+ form hapus dengan opsi hapus file Drive)*, `drive-test`, `telegram-test`, `db-health`, `migrations`, `optimize`
  - Tambah 3 blade file baru: `production-logs.blade.php`, `storage-status.blade.php`, `api-tokens.blade.php`

### Dokumentasi yang Sudah Ada (Tidak Perlu Disalin Lagi)
- `docs/feat-backup-db/GDRIVE_OAUTH_SETUP.md` *(sudah disalin)*
- `docs/feat-backup-db/TELEGRAM_BOT_SETUP.md` *(sudah disalin)*

### File Existing yang Diubah (Minimal)
- `composer.json` / `composer.lock` (via `composer require rap2hpoutre/laravel-log-viewer:^2.5`)
- `.env.example` (tambah template variabel `.env` backup, Google Drive, Telegram, Dev Panel)
- `bootstrap/app.php` (daftarkan `routes/dev_panel.php` di `withRouting(then: ...)` dan alias `dev.panel.auth`)
- `routes/web.php` (tambah route group `system/database-backups`: `index`, `store`, `download`, `destroy` khusus `role:owner`)
- `resources/js/Config/menus.js` (tambah menu `Backup Database` di bawah divider `SYSTEM`, `roles: ["owner", "admin"]`)

---

## 8. Urutan Eksekusi & Verifikasi

1. `composer require rap2hpoutre/laravel-log-viewer:^2.5`
2. Buat `config/backup.php`, migration `database_backups`, model `DatabaseBackup`, dan 3 service (`DatabaseBackupService`, `GoogleDriveService`, `TelegramNotificationService`).
3. Copy-adapt Dev Panel (middleware, controllers, routes, 9 Blade views referensi + 3 Blade views tambahan) dan daftarkan di `bootstrap/app.php`.
4. Buat `DatabaseBackupController` (`destroy` khusus `owner` + `delete_from_drive`), daftarkan routes di `routes/web.php`, buat `resources/js/Pages/DatabaseBackups/Index.vue` (tombol hapus hanya untuk `owner`), dan tambahkan menu di `resources/js/Config/menus.js`.
5. Update `.env.example` (`GDRIVE_OAUTH_SETUP.md` & `TELEGRAM_BOT_SETUP.md` sudah ada di `docs/feat-backup-db/`).
6. Jalankan `php artisan migrate` (bukan `migrate:fresh`).
7. Jalankan `npm run build` (memastikan client build dan SSR build sama-sama lulus).
8. Verifikasi:
   - Login aplikasi utama sebagai `owner` (lihat semua riwayat + bisa hapus riwayat/file Drive) vs `admin` (hanya lihat milik sendiri + tidak ada tombol hapus & `DELETE` ditolak `403`).
   - Uji buat backup & download lokal.
   - Login `/dev-panel` → cek seluruh 11 menu (8 inti/tools + 3 tambahan read-only) dan tombol hapus riwayat/file Drive di Dev Panel.
   - Pastikan logout Dev Panel tidak memutus session user aplikasi utama.
   - Pastikan `DEV_PANEL_ENABLED=false` mengembalikan `404`.
   - Uji restore file `.sql.gz` ke DB baru kosong untuk memastikan struktur & jumlah baris cocok.

---

## 9. Catatan Teknis & Hal yang Perlu Diperhatikan (Tidak Diubah di Task Ini)

Hal-hal berikut ditemukan saat pengecekan codebase dan **sengaja tidak diubah** di luar scope fitur backup (bisa ditindaklanjuti terpisah bila diinginkan):

1. **`log_produksi.created_by` memakai `onDelete('cascade')` + `User` tanpa `SoftDeletes`**:
   - Di `2026_02_02_025613_create_log_produksi.php`, FK `created_by` memiliki `onDelete('cascade')`, sementara `app/Models/User.php` belum memakai `SoftDeletes`. Artinya jika user dihapus lewat `UserController::destroy()`, seluruh riwayat `log_produksi` milik user tersebut akan ikut terhapus permanen. *(Berbeda dengan tabel `database_backups` baru yang memakai `nullOnDelete()` sehingga riwayat backup tetap aman.)*
2. **Akses role `operator` di web**:
   - Saat ini seluruh menu web selain `/dashboard` berada di dalam `role:owner,admin`. Jadi fitur Backup DB ditempatkan mengikuti pola tersebut (`owner` lihat semua, `admin` lihat milik sendiri). Jika nanti `operator` juga diizinkan membuka web Backup DB, tinggal memindahkan route ke grup `auth` dan menyesuaikan `roles` di `menus.js`.
3. **Tentang link dokumentasi API (`/docs/api` dari Scramble)**:
   - `murni-produksi-web` sudah memakai package **Scramble** (`dedoc/scramble`) yang otomatis membuat halaman daftar endpoint API di URL `/docs/api`.
   - Secara default di `config/scramble.php`, halaman `/docs/api` hanya bisa dibuka di lokal (`APP_ENV=local`). Di **production**, Scramble sengaja memblokir halaman itu (`403 Forbidden`) supaya orang luar tidak bisa mengintip daftar endpoint API.
   - Jadi jika nanti link `/docs/api` di Dev Panel menghasilkan `403` saat di server live, itu **bukan error Dev Panel** — itu pengaman bawaan Scramble. (Tidak perlu diubah kecuali memang mau dibuka untuk user tertentu lewat Gate `viewApiDocs`.)
4. **Pengaman kuota Google Drive 15 GB**:
   - Karena `owner` dan developer bisa menghapus backup dengan opsi `delete_from_drive=1`, kuota 15 GB bisa langsung dikosongkan dari aplikasi atau Dev Panel tanpa perlu membuka Google Drive manual.
5. **Validasi `AppSetting` / `APP_NAME`**:
   - Pastikan `APP_NAME` di `.env` server production `murni-produksi-web` berbeda dari `inventory-toko-murni-v2` agar notifikasi Telegram langsung jelas berasal dari aplikasi mana.
