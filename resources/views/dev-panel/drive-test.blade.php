@extends('dev-panel.layout')
@section('title', 'Test Google Drive')

@section('content')
    <div class="page-header">
        <div>
            <h2>Test Koneksi Google Drive (OAuth 2.0)</h2>
            <p>Cek validitas refresh token dan akses folder tujuan tanpa mengunggah file database.</p>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <h3>Status Konfigurasi <code>.env</code></h3>
            <table class="kv-table">
                <tr>
                    <td>GOOGLE_DRIVE_ENABLED</td>
                    <td><span class="badge {{ $gdriveEnabled ? 'badge-success' : 'badge-muted' }}">{{ $gdriveEnabled ? 'true' : 'false' }}</span></td>
                </tr>
                <tr>
                    <td>OAuth Credentials</td>
                    <td><span class="badge {{ $hasOAuthCredentials ? 'badge-success' : 'badge-danger' }}">{{ $hasOAuthCredentials ? 'Lengkap (3/3)' : 'Belum Lengkap' }}</span></td>
                </tr>
                <tr>
                    <td>GOOGLE_DRIVE_FOLDER_ID</td>
                    <td><span class="badge {{ $folderIdConfigured ? 'badge-success' : 'badge-warning' }}">{{ $folderIdConfigured ? 'Terisi' : 'Kosong' }}</span></td>
                </tr>
            </table>

            @if (! empty($missingKeys))
                <div class="alert alert-warning" style="margin-top:14px; margin-bottom:0;">
                    Variabel yang masih kosong: <code>{{ implode(', ', $missingKeys) }}</code>
                </div>
            @endif

            <form method="POST" action="{{ route('dev-panel.drive-test.run') }}" style="margin-top:16px;">
                @csrf
                <button type="submit" class="btn">Jalankan Test Koneksi</button>
            </form>
        </div>

        <div class="card">
            <h3>Buat Folder Backup Otomatis (Scope <code>drive.file</code>)</h3>
            <p class="muted" style="font-size:13px; margin-top:0;">
                Karena scope <code>drive.file</code> hanya memberi akses ke folder yang dibuat oleh aplikasi itu sendiri,
                gunakan tombol ini untuk membuat folder baru lalu salin ID-nya ke <code>GOOGLE_DRIVE_FOLDER_ID</code> di <code>.env</code>.
            </p>
            <form method="POST" action="{{ route('dev-panel.drive-test.create-folder') }}">
                @csrf
                <label class="muted" style="display:block; font-size:12px; margin-bottom:6px;">Nama Folder</label>
                <input type="text" name="folder_name" class="input" value="{{ old('folder_name', $suggestedFolder) }}" required style="margin-bottom:12px;">
                <button type="submit" class="btn btn-success">Buat Folder di Google Drive</button>
            </form>

            @if ($createdFolder)
                <div class="alert alert-success" style="margin-top:14px; margin-bottom:0;">
                    <div><strong>Folder berhasil dibuat:</strong> {{ $createdFolder['name'] }}</div>
                    <div style="margin-top:6px;"><code>GOOGLE_DRIVE_FOLDER_ID={{ $createdFolder['id'] }}</code></div>
                    @if (! empty($createdFolder['webViewLink']))
                        <div style="margin-top:6px;">
                            <a href="{{ $createdFolder['webViewLink'] }}" target="_blank" rel="noopener noreferrer">Buka Folder di Drive ↗</a>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($testResult)
        <div class="card">
            <h3>Hasil Test Terakhir ({{ $testResult['checked_at'] }})</h3>
            <div class="alert {{ $testResult['ok'] ? 'alert-success' : 'alert-danger' }}" style="margin-bottom:0;">
                {{ $testResult['message'] }}
                @if (! empty($testResult['folder']))
                    <div style="margin-top:8px;">
                        Folder: <strong>{{ $testResult['folder']['name'] }}</strong> (<code>{{ $testResult['folder']['id'] }}</code>)
                        @if (! empty($testResult['folder']['webViewLink']))
                            — <a href="{{ $testResult['folder']['webViewLink'] }}" target="_blank" rel="noopener noreferrer">Buka ↗</a>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
@endsection
