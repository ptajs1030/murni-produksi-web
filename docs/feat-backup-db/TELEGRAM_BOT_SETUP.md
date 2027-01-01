# Panduan Setup Bot Telegram & Channel Notifikasi Backup

Panduan langkah demi langkah untuk menghubungkan notifikasi backup database ke **Channel Telegram** (gratis, aman, dan bisa dipakai untuk **private channel** maupun **public channel**).

---

## 1. Buat Bot Telegram lewat @BotFather

1. Buka Telegram, cari **`@BotFather`** (pastikan centang biru resmi).
2. Kirim pesan:
   ```text
   /newbot
   ```
3. Masukkan **nama tampilan bot**, contoh: `Murni Backup Notifier`.
4. Masukkan **username bot** (wajib berakhiran `bot`), contoh: `murni_backup_bot`.
5. `@BotFather` akan mengirimkan **Bot Token** seperti:
   ```text
   7123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
   ```
   Simpan token ini untuk variabel **`TELEGRAM_BOT_TOKEN`** di `.env`.

> **Keamanan:** Jangan pernah commit `TELEGRAM_BOT_TOKEN` ke Git atau share ke grup umum.

---

## 2. Buat Channel Tujuan & Jadikan Bot sebagai Admin

1. Di Telegram, buat **Channel baru** (disarankan **Private Channel** supaya riwayat backup & pesan error tidak terbaca publik).
   - Contoh nama: `Murni DB Backup Log`
   - *(Opsional)* Buat 1 channel terpisah untuk `dev` dan `prod`, atau pakai 1 channel saja karena tiap pesan sudah berlabel `[DEV]` / `[PROD]`.
2. Buka **Info Channel → Administrators → Add Admin**.
3. Cari username bot yang tadi dibuat (contoh: `@murni_backup_bot`) lalu tambahkan.
4. Pastikan izin **`Post Messages`** aktif, lalu simpan.

---

## 3. Ambil `TELEGRAM_CHANNEL_ID`

### Opsi A — Channel Public
Jika channel memakai username public, langsung gunakan:
```env
TELEGRAM_CHANNEL_ID=@nama_channel_kamu
```

### Opsi B — Channel Private (direkomendasikan)
1. **Kirim 1 pesan percobaan** dulu ke dalam channel (misal: `tes`).
2. Buka URL ini di browser (ganti `<BOT_TOKEN>` dengan token milikmu):
   ```text
   https://api.telegram.org/bot<BOT_TOKEN>/getUpdates
   ```
3. Cari bagian `channel_post` → `chat` → `id`, contoh:
   ```json
   "channel_post": {
     "chat": {
       "id": -1001234567890,
       "title": "Murni DB Backup Log",
       "type": "channel"
     }
   }
   ```
4. Salin angka lengkapnya **termasuk tanda minus `-100...`**:
   ```env
   TELEGRAM_CHANNEL_ID=-1001234567890
   ```

> **Tips jika `result` masih kosong `[]`:**
> - Pastikan bot sudah menjadi **Admin** di channel (bukan sekadar subscriber).
> - Kirim pesan **baru** lagi di channel setelah bot dijadikan admin, lalu refresh URL `getUpdates`.
> - Cara alternatif cepat: forward 1 pesan dari channel tersebut ke bot `@userinfobot` / `@RawDataBot` untuk melihat ID `-100...`.

---

## 4. Isi Variabel `.env`

Tambahkan di file `.env` lokal/server:

```env
TELEGRAM_BACKUP_ENABLED=true
TELEGRAM_BOT_TOKEN=7123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TELEGRAM_CHANNEL_ID=-1001234567890
TELEGRAM_TIMEOUT=10
```

*(Kalau di lokal belum ingin kirim notif ke channel, cukup set `TELEGRAM_BACKUP_ENABLED=false`.)*

---

## 5. Test Cepat Kirim Pesan (Opsional)

Uji langsung dari browser atau terminal sebelum menjalankan backup:

```bash
curl -X POST "https://api.telegram.org/bot<BOT_TOKEN>/sendMessage" \
  -d "chat_id=-1001234567890" \
  -d "text=Tes notifikasi backup database berhasil."
```

Jika response mengembalikan `"ok":true` dan pesan muncul di channel, berarti konfigurasi sudah beres.

Selanjutnya bisa cek status **`Telegram Notif`** di **Dev Panel → Info Server & Env** (harus tampil **`Aktif & Lengkap`**), lalu coba klik tombol backup.

---

## Troubleshooting Singkat

| Error di Log | Penyebab & Solusi |
| --- | --- |
| `401 Unauthorized` | `TELEGRAM_BOT_TOKEN` salah atau ter-revoke di `@BotFather`. |
| `400 Bad Request: chat not found` | `TELEGRAM_CHANNEL_ID` salah (lupa prefix `-100` atau bot belum masuk channel). |
| `403 Forbidden: bot is not a member` / `not enough rights` | Bot belum dijadikan **Admin** channel atau izin **Post Messages** mati. |
| Tidak ada notif & tidak ada error di UI | Memang dibuat **fail-safe** agar backup tidak gagal; cek `storage/logs/laravel.log` untuk detail warning Telegram. |
