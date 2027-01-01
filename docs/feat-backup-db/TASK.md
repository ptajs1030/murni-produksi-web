# TASK — Backup DB + Google Drive + Telegram + Dev Panel (`murni-produksi-web`)

Daftar tugas terstruktur untuk memantau progress implementasi berdasarkan keputusan yang sudah dikunci di [PLAN.md](PLAN.md).

> **Legenda status:** `[ ]` Belum mulai · `[/]` Sedang dikerjakan · `[x]` Selesai

---

## Fase 1 — Persiapan & Dependency

- [x] Install `"rap2hpoutre/laravel-log-viewer": "^2.5"` di `composer.json` & `composer.lock` (`v2.5.0`) + `vendor/` via `herd composer update rap2hpoutre/laravel-log-viewer`
- [x] Dokumentasi setup sudah tersedia di `docs/feat-backup-db/` ([GDRIVE_OAUTH_SETUP.md](GDRIVE_OAUTH_SETUP.md) & [TELEGRAM_BOT_SETUP.md](TELEGRAM_BOT_SETUP.md))

---

## Fase 2 — Konfigurasi & Database Backup

- [x] Buat file konfigurasi `config/backup.php` (`app_name`, `env_label`, `driver`, `mysqldump_binary`, `insert_batch_size`, `dump_timeout`, `temp_path`, `google_drive`, `telegram`, `dev_panel`)
- [x] Tambahkan placeholder variabel baru ke `.env.example` (tanpa nilai secret asli; pisahkan `GOOGLE_DRIVE_FOLDER_ID` dari `inventory-toko-murni-v2`)
- [x] Buat migration `database/migrations/2027_01_01_102500_create_database_backups_table.php` (`created_by` nullable dengan `nullOnDelete()`, index `['created_by', 'created_at']` dan `status`; jalankan dengan `php artisan migrate`, **dilarang `migrate:fresh`**)
- [x] Buat model `app/Models/DatabaseBackup.php`:
  - Relasi `creator()` **tanpa** `->withTrashed()` (karena `users` tidak memakai `SoftDeletes`)
  - `scopeAccessibleBy()` & `canBeAccessedBy()` (`$user->isOwner()` lihat semua, selain itu `created_by = $user->id`)
  - Accessor `formatted_size`

---

## Fase 3 — Core Services (Dump Hybrid + Google Drive + Telegram)

- [x] Copy-adapt `app/Services/DatabaseBackupService.php`:
  - Nama file unik `backup_{env_label}_YYYYMMDD_HHMMSS_user{id}.sql.gz` (atau `_devpanel`)
  - Mode **Hybrid (`auto`)**: `mysqldump` (dengan `--defaults-extra-file` izin `0600`, `--skip-add-drop-table`, `--single-transaction`, `--routines`, `--triggers`, `--hex-blob`, `--no-tablespaces`) & fallback pure PHP (`PDO` + `gzopen`/`gzwrite`, batch insert 300 baris)
  - Header `SET FOREIGN_KEY_CHECKS=0;` & footer `SET FOREIGN_KEY_CHECKS=1;`, **tanpa** `DROP TABLE IF EXISTS`
  - Storage sementara private di `storage/app/backups/` + helper `cleanupFile()` dengan validasi `realpath`
  - Panggil `TelegramNotificationService` otomatis (fail-safe) untuk semua hasil (`completed`, `gdrive_failed`, `failed`)
- [x] Copy-adapt `app/Services/GoogleDriveService.php` (OAuth 2.0, scope `drive.file`, Laravel `Http` + cURL streaming):
  - Refresh token → access token (cached)
  - Resumable upload chunk 5 MB
  - Stream download langsung (`?alt=media`) setelah cek metadata
  - `deleteFile()` untuk hapus file di Drive (dipakai oleh `owner` & developer)
  - `testConnection()` & `createFolder()` (khusus scope `drive.file`)
- [x] Copy-adapt `app/Services/TelegramNotificationService.php`:
  - Bot API `sendMessage`, `parse_mode: 'HTML'`, wajib HTML-escape & truncate `error_message` (maks. 1.200 karakter)
  - Fail-safe (`try/catch`, catat ke `Log::warning`)
  - Format pesan standar seragam (`completed`, `gdrive_failed`, `failed`, tes koneksi)

---

## Fase 4 — Fitur Backup DB di Aplikasi Utama

- [x] Buat `app/Http/Controllers/DatabaseBackupController.php`:
  - `index()` — `owner` lihat semua riwayat, selain `owner` (`admin`) hanya milik sendiri
  - `store()` — buat backup, upload Drive, notif Telegram, stream download lokal (`deleteFileAfterSend(true)`), pesan HTTP `500` generik & header `X-Backup-Message` aman
  - `download()` — cek `canBeAccessedBy()`, stream dari Google Drive
  - `destroy()` — **khusus `owner`** (`isOwner()`), dukung `delete_from_drive=1`; bila hapus di Drive gagal, batalkan hapus catatan DB agar tidak meninggalkan file yatim
- [x] Daftarkan route `system/database-backups` di `routes/web.php` di dalam grup `auth` + `role:owner,admin` (`DELETE` diproteksi tambahan `middleware('role:owner')`)
- [x] Buat `resources/js/Pages/DatabaseBackups/Index.vue`:
  - UI ramah pengguna (tanpa info teknis `ENV`/`DRIVER`/`GOOGLE DRIVE`/exception mentah)
  - `fetch()` download Blob membaca cookie `XSRF-TOKEN` (`X-XSRF-TOKEN`) dengan fallback `<meta name="csrf-token">`, aman untuk **SSR**
  - Tombol hapus + modal opsi hapus file di cloud **hanya tampil untuk `owner`** (`isOwner === true`)
  - Status badge ramah pengguna (`Berhasil`, `Tersimpan Lokal`, `Gagal`, `Diproses`), link/download cloud, pagination
- [x] Tambahkan menu **`Backup Database`** di `resources/js/Config/menus.js` di bawah divider `SYSTEM` (`icon: "fas fa-database"`, `roles: ["owner", "admin"]`)

---

## Fase 5 — Developer Panel (Login Terpisah — 11 Menu)

- [x] Copy-adapt `app/Http/Middleware/DevPanelAuth.php` (`DEV_PANEL_ENABLED=false` → `404`, session key khusus `dev_panel_authenticated`)
- [x] Copy-adapt `app/Http/Controllers/DevPanel/DevPanelAuthController.php` (`hash_equals` / `password_verify`, `regenerate()`, `throttle:5,1`, logout hanya hapus session Dev Panel, tanpa hint `.env` di UI login)
- [x] Copy-adapt & perluas `app/Http/Controllers/DevPanel/DevPanelController.php`:
  - **Inti 1 — Riwayat Backup DB** (`/dev-panel/backups`): semua user + kolom `Driver` + `error_message` teknis + download Drive + tombol backup manual (`manual_dev_panel`, `created_by = null`) + **`deleteBackup()`** dengan opsi `delete_from_drive=1`
  - **Inti 2 — Laravel Logs** (`/dev-panel/logs` memakai `rap2hpoutre/laravel-log-viewer`)
  - **Tools 3 — Info Server & Env** (read-only, tanpa secret `.env`)
  - **Tools 4 — Test Google Drive** + **Buat Folder Otomatis** (default `murni-produksi-backup-{env_label}`)
  - **Tools 5 — Test Telegram** (masking `chat_id` + panduan urut bila belum terkonfigurasi)
  - **Tools 6 — DB Health & Audit FK** (read-only)
  - **Tools 7 — Migration Status** (read-only)
  - **Tools 8 — Clear Cache / Optimize** (hanya perintah aman, tanpa perintah destruktif DB)
  - **Tambahan 9 — Log Produksi Viewer** (`/dev-panel/production-logs`, read-only dari `LogProduksi`, aman tangani `description` bertipe `array` maupun `string`, pakai `product_name` sesuai skema `core_products`)
  - **Tambahan 10 — Status Storage & Symlink** (`/dev-panel/storage-status`, read-only cek `public/storage`, izin tulis folder `storage/`, ukuran folder upload)
  - **Tambahan 11 — API & Token Overview** (`/dev-panel/api-tokens`, read-only `personal_access_tokens` tanpa nilai hash `token`, + link `/docs/api`)
- [x] Buat `routes/dev_panel.php` & daftarkan di `bootstrap/app.php` lewat `withRouting(then: ...)` + alias `dev.panel.auth`
- [x] Copy-adapt 9 standalone Blade views (`layout`, `login`, `dashboard`, `backups` + modal hapus, `drive-test`, `telegram-test`, `db-health`, `migrations`, `optimize`) tanpa Vite/CDN
- [x] Buat 3 Blade views tambahan: `production-logs.blade.php`, `storage-status.blade.php`, `api-tokens.blade.php`

---

## Fase 6 — Verifikasi & Uji Coba

- [x] Setup Herd lokal: `herd link && herd isolate 8.2` (`http://murni-produksi-web.test`, PHP 8.2)
- [x] Review `git status` — hanya file dalam scope yang tersentuh
- [x] Install dependency `composer update rap2hpoutre/laravel-log-viewer` (`vendor/` + `v2.5.0` terpasang)
- [x] Syntax check (`php -l`) seluruh 13 file PHP baru & yang diubah — **0 syntax error**
- [x] Jalankan `php artisan migrate` (tanpa `migrate:fresh`) — `2027_01_01_102500_create_database_backups_table` DONE (`428.63ms`)
- [x] Cek daftar route (`4` route `system/database-backups`, `21` route `dev-panel`)
- [x] `npm install && npm run build` — client build & SSR build lulus tanpa error
- [ ] Uji **Akses Role Aplikasi Utama**:
  - `owner`: lihat semua riwayat + tombol hapus muncul + bisa hapus catatan / sekaligus hapus file Google Drive
  - `admin`: hanya lihat & download milik sendiri + tidak ada tombol hapus + `DELETE` ditolak `403`
- [ ] Uji **Backup Hybrid** (`mysqldump` & `DB_BACKUP_DRIVER=php`): cek `.sql.gz` valid, ada `SET FOREIGN_KEY_CHECKS=0/1`, tidak ada `DROP TABLE IF EXISTS`, dan uji restore ke **DB baru kosong**
- [ ] Uji **OAuth Google Drive** (isi `.env` sesuai `GDRIVE_OAUTH_SETUP.md`): buat folder otomatis → test koneksi → upload → download ulang → uji hapus file di Drive
- [ ] Uji **Fallback saat Google Drive nonaktif/gagal**: backup tetap ter-download lokal, status `gdrive_failed`, file temp terhapus
- [ ] Uji **Notifikasi Telegram Channel** (isi `.env` sesuai `TELEGRAM_BOT_SETUP.md`): test koneksi + notif berhasil, `gdrive_failed`, dan gagal
- [ ] Uji **Dev Panel**: `DEV_PANEL_ENABLED=false` → `404`, login salah & `throttle:5,1`, isolasi session dari login utama, cek semua **11 menu**, dan uji hapus backup / file Drive dari `/dev-panel/backups`
