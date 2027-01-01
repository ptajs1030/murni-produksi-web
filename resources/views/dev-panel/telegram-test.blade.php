@extends('dev-panel.layout')
@section('title', 'Test Telegram')

@section('content')
    <div class="page-header">
        <div>
            <h2>Test Notifikasi Bot Telegram</h2>
            <p>Kirim pesan uji coba ke channel tujuan untuk memastikan bot token dan izin admin channel sudah benar.</p>
        </div>
    </div>

    <div class="card">
        <h3>Status Konfigurasi</h3>
        <table class="kv-table">
            <tr>
                <td>TELEGRAM_BACKUP_ENABLED</td>
                <td><span class="badge {{ $telegramEnabled ? 'badge-success' : 'badge-muted' }}">{{ $telegramEnabled ? 'true' : 'false' }}</span></td>
            </tr>
            <tr>
                <td>Bot Token &amp; Channel ID</td>
                <td><span class="badge {{ $isConfigured ? 'badge-success' : 'badge-danger' }}">{{ $isConfigured ? 'Lengkap (2/2)' : 'Belum Lengkap' }}</span></td>
            </tr>
            <tr>
                <td>Target Channel</td>
                <td><code>{{ $chatIdMasked }}</code></td>
            </tr>
        </table>

        @if (! empty($missingKeys))
            <div class="alert alert-warning" style="margin-top:14px; margin-bottom:0;">
                Variabel yang masih kosong: <code>{{ implode(', ', $missingKeys) }}</code>
            </div>
        @endif

        <form method="POST" action="{{ route('dev-panel.telegram-test.run') }}" style="margin-top:16px;">
            @csrf
            <button type="submit" class="btn">Kirim Pesan Uji Coba</button>
        </form>
    </div>

    @if (! $isConfigured)
        <div class="card">
            <h3>Panduan Setup Bot Token &amp; Channel ID</h3>
            <p class="muted" style="margin-top:0; font-size:13px;">
                Ikuti langkah berurutan di bawah ini untuk melengkapi konfigurasi notifikasi Telegram:
            </p>
            <ol style="padding-left:20px; margin:0; display:flex; flex-direction:column; gap:10px; font-size:13px;">
                <li>
                    <strong>Buat Bot di Telegram:</strong>
                    Cari <code>@BotFather</code> (centang biru resmi) → kirim <code>/newbot</code> → isi nama bot &amp; username bot (wajib berakhiran <code>bot</code>).
                    Salin token yang diberikan untuk nilai <code>TELEGRAM_BOT_TOKEN</code>.
                </li>
                <li>
                    <strong>Buat Channel Tujuan:</strong>
                    Buat channel baru di Telegram (disarankan <strong>Private Channel</strong> agar riwayat backup &amp; error tidak terbaca publik).
                </li>
                <li>
                    <strong>Jadikan Bot sebagai Admin Channel:</strong>
                    Buka <em>Info Channel → Administrators → Add Admin</em> → pilih bot yang tadi dibuat → aktifkan izin <strong>Post Messages</strong> → simpan.
                </li>
                <li>
                    <strong>Ambil Channel ID (<code>TELEGRAM_CHANNEL_ID</code>):</strong>
                    <ul style="padding-left:18px; margin-top:6px; display:flex; flex-direction:column; gap:6px;">
                        <li><strong>Channel Public:</strong> langsung gunakan <code>@nama_channel_kamu</code>.</li>
                        <li>
                            <strong>Channel Private:</strong> kirim 1 pesan baru di channel (misal <code>tes</code>), lalu buka di browser:<br>
                            <code>https://api.telegram.org/bot&lt;BOT_TOKEN&gt;/getUpdates</code><br>
                            Ambil nilai <code>channel_post.chat.id</code> lengkap dengan tanda minus (contoh: <code>-1001234567890</code>).
                            <span class="muted">(Jika <code>result</code> masih kosong, pastikan bot sudah jadi Admin lalu kirim pesan baru lagi di channel.)</span>
                        </li>
                    </ul>
                </li>
                <li>
                    <strong>Simpan ke Konfigurasi Server (<code>.env</code>):</strong>
                    <pre style="margin-top:8px;">TELEGRAM_BACKUP_ENABLED=true
TELEGRAM_BOT_TOKEN=7123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
TELEGRAM_CHANNEL_ID=-1001234567890
TELEGRAM_TIMEOUT=10</pre>
                </li>
                <li>
                    <strong>Refresh halaman ini &amp; Uji:</strong>
                    Pastikan status sudah <strong>Lengkap (2/2)</strong>, lalu klik <strong>Kirim Pesan Uji Coba</strong>.
                </li>
            </ol>
            <p class="muted" style="font-size:12px; margin-top:14px; margin-bottom:0;">
                Panduan lengkap juga tersedia di <code>docs/feat-backup-db/TELEGRAM_BOT_SETUP.md</code>.
            </p>
        </div>
    @endif

    @if ($testResult)
        <div class="card">
            <h3>Hasil Test Terakhir ({{ $testResult['checked_at'] }})</h3>
            <div class="alert {{ $testResult['ok'] ? 'alert-success' : 'alert-danger' }}" style="margin-bottom:0;">
                {{ $testResult['message'] }}
            </div>
        </div>
    @endif
@endsection
