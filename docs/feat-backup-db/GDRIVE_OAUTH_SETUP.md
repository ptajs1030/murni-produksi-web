# Panduan Setup Google Drive OAuth 2.0 (Gratis & Aman)

Panduan singkat untuk mendapatkan nilai `.env` Google Drive (`CLIENT_ID`, `CLIENT_SECRET`, `REFRESH_TOKEN`, `FOLDER_ID`) dengan scope minimal `https://www.googleapis.com/auth/drive.file`.

---

## 1. Siapkan Akun Gmail Khusus Backup

1. Disarankan buat **1 akun Gmail khusus backup** (15 GB gratis, terpisah dari Drive pribadi).
2. **Penting soal scope `drive.file`:** Karena scope ini sangat aman (hanya boleh mengakses file/folder yang **dibuat oleh aplikasi itu sendiri**), **jangan buat folder secara manual** di web Google Drive — folder manual biasanya akan mengembalikan error `404 File not found` saat diuji dengan `drive.file`.
3. Setelah langkah 2–5 selesai, cukup isi `CLIENT_ID`, `CLIENT_SECRET`, dan `REFRESH_TOKEN` di `.env`, lalu klik tombol **"Buat Folder Backup Otomatis"** di **Dev Panel → Test Koneksi Google Drive**. Aplikasi akan membuatkan folder (`murni-backup-dev` / `murni-backup-prod`) dan menampilkan `GOOGLE_DRIVE_FOLDER_ID` yang tinggal di-copy ke `.env`.

---

## 2. Buat Project & Aktifkan Google Drive API

1. Buka [Google Cloud Console](https://console.cloud.google.com/) menggunakan akun Gmail backup.
2. Buat project baru, misal: `murni-db-backup`.
3. Masuk ke **APIs & Services → Library**, cari **Google Drive API**, lalu klik **Enable**.

---

## 3. Konfigurasi OAuth Consent Screen *(WAJIB: In Production)*

1. Masuk ke **APIs & Services → OAuth consent screen**.
2. Pilih User Type: **External** → **Create**.
3. Isi nama aplikasi (misal `Murni Backup`), email support, dan email developer.
4. Pada bagian **Scopes**, tambahkan:
   - `https://www.googleapis.com/auth/drive.file`
5. Simpan, lalu klik tombol **Publish App** agar status berubah menjadi **In production**.
   - **Penting:** Jika status dibiarkan **Testing**, `refresh_token` otomatis **kedaluwarsa tiap 7 hari**. Dengan scope `drive.file` untuk akun sendiri, tidak wajib submit verifikasi Google berbayar.

---

## 4. Buat OAuth Client ID

1. Masuk ke **APIs & Services → Credentials → Create Credentials → OAuth client ID**.
2. Application type: **Web application**.
3. Name: `murni-backup-oauth`.
4. Di bagian **Authorized redirect URIs**, tambahkan:
   - `https://developers.google.com/oauthplayground`
5. Klik **Create**, lalu catat:
   - **Client ID** (`GOOGLE_DRIVE_CLIENT_ID`)
   - **Client Secret** (`GOOGLE_DRIVE_CLIENT_SECRET`)

---

## 5. Ambil Refresh Token lewat OAuth Playground

1. Buka [Google OAuth 2.0 Playground](https://developers.google.com/oauthplayground/).
2. Klik ikon gerigi (⚙️ **OAuth 2.0 configuration**) di kanan atas:
   - Centang **Use your own OAuth credentials**
   - Masukkan **OAuth Client ID** dan **OAuth Client secret** milikmu
3. Di panel kiri (Step 1), pada kolom *Input your own scopes*, ketik:
   ```
   https://www.googleapis.com/auth/drive.file
   ```
   lalu klik **Authorize APIs**.
4. Login dengan **akun Gmail khusus backup**.
   - Bila muncul layar *"Google hasn't verified this app"*, klik **Advanced → Go to Murni Backup (unsafe) → Continue**.
5. Di Step 2, klik **Exchange authorization code for tokens**.
6. Salin nilai **`Refresh token`** → simpan ke `GOOGLE_DRIVE_REFRESH_TOKEN` di `.env`.

---

## 6. Isi `.env` & Uji Koneksi

### Server Production
```env
DB_BACKUP_ENV_LABEL=prod
DB_BACKUP_DRIVER=auto

GOOGLE_DRIVE_ENABLED=true
GOOGLE_DRIVE_CLIENT_ID=...
GOOGLE_DRIVE_CLIENT_SECRET=...
GOOGLE_DRIVE_REFRESH_TOKEN=...
GOOGLE_DRIVE_FOLDER_ID=FOLDER_ID_PROD
```

### Server Development / Lokal
```env
DB_BACKUP_ENV_LABEL=dev
DB_BACKUP_DRIVER=auto

GOOGLE_DRIVE_ENABLED=false
# Bila ingin uji upload di dev, isi true dan gunakan FOLDER_ID_DEV (berbeda dari prod)
GOOGLE_DRIVE_CLIENT_ID=...
GOOGLE_DRIVE_CLIENT_SECRET=...
GOOGLE_DRIVE_REFRESH_TOKEN=...
GOOGLE_DRIVE_FOLDER_ID=FOLDER_ID_DEV
```

Setelah mengisi `.env`, buka **Dev Panel → Test Koneksi Google Drive** untuk memastikan token OAuth & `FOLDER_ID` bisa diakses sebelum menjalankan backup.
