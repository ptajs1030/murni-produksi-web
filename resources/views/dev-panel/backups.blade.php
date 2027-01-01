@extends('dev-panel.layout')
@section('title', 'Riwayat Backup DB')

@section('content')
    <div class="page-header">
        <div>
            <h2>Riwayat Backup DB</h2>
            <p>
                Menampilkan seluruh riwayat backup dari semua user.
                Driver aktif: <code>{{ $capabilities['effective_driver'] }}</code> ·
                Google Drive:
                <span class="badge {{ $gdriveEnabled && $gdriveConfigured ? 'badge-success' : 'badge-muted' }}">
                    {{ $gdriveEnabled ? ($gdriveConfigured ? 'Aktif' : 'Belum Lengkap') : 'Nonaktif' }}
                </span>
            </p>
        </div>
        <form method="POST" action="{{ route('dev-panel.backups.store') }}">
            @csrf
            <button type="submit" class="btn">Backup & Download Sekarang</button>
        </form>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>#</th>
                    <th>Nama File</th>
                    <th>Pembackup</th>
                    <th>Tipe</th>
                    <th>Driver</th>
                    <th>Ukuran</th>
                    <th>Status</th>
                    <th>Waktu</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($backups as $index => $backup)
                    <tr>
                        <td class="muted">{{ ($backups->firstItem() ?? 1) + $index }}</td>
                        <td>
                            <code>{{ $backup->file_name }}</code>
                            @if ($backup->error_message)
                                <div style="color:#fca5a5; font-size:12px; margin-top:4px; max-width:340px;">
                                    {{ $backup->error_message }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if ($backup->creator)
                                {{ $backup->creator->name }}
                                <div class="muted" style="font-size:11px;">ID: {{ $backup->creator->id }}</div>
                            @elseif ($backup->backup_type === 'manual_dev_panel')
                                <span class="badge badge-info">Dev Panel</span>
                            @else
                                <span class="muted">-</span>
                            @endif
                        </td>
                        <td><span class="badge badge-muted">{{ $backup->backup_type }}</span></td>
                        <td><code>{{ $backup->backup_driver ?? '-' }}</code></td>
                        <td style="white-space:nowrap;">{{ $backup->formatted_size }}</td>
                        <td>
                            @php
                                $badgeClass = match ($backup->status) {
                                    'completed' => 'badge-success',
                                    'gdrive_failed' => 'badge-warning',
                                    'failed' => 'badge-danger',
                                    default => 'badge-info',
                                };
                            @endphp
                            <span class="badge {{ $badgeClass }}">{{ $backup->status }}</span>
                        </td>
                        <td style="white-space:nowrap; font-size:12px;">{{ $backup->created_at?->toDateTimeString() }}</td>
                        <td style="white-space:nowrap;">
                            <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                @if ($backup->gdrive_file_id)
                                    <a href="{{ route('dev-panel.backups.download', $backup->id) }}" class="btn btn-sm">Download</a>
                                @endif
                                @if ($backup->gdrive_url)
                                    <a href="{{ $backup->gdrive_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">Drive ↗</a>
                                @endif
                                <button
                                    type="button"
                                    class="btn btn-danger btn-sm"
                                    onclick="openDeleteModal({{ $backup->id }}, @js($backup->file_name), {{ $backup->gdrive_file_id ? 'true' : 'false' }})"
                                >
                                    Hapus
                                </button>
                            </div>
                            @if (! $backup->gdrive_file_id)
                                <div class="muted" style="font-size:11px; margin-top:4px;">Tanpa file Drive</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="muted" style="text-align:center; padding:28px;">
                            Belum ada riwayat backup database.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($backups->hasPages())
            <div class="pagination">
                @foreach ($backups->getUrlRange(1, $backups->lastPage()) as $page => $url)
                    @if ($page === $backups->currentPage())
                        <span class="active">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    <div
        id="deleteBackupModal"
        style="display:none; position:fixed; inset:0; background:rgba(2,6,23,.75); z-index:9999; align-items:center; justify-content:center; padding:16px;"
        onclick="if (event.target === this) closeDeleteModal();"
    >
        <div class="card" style="width:100%; max-width:440px; margin-bottom:0;">
            <h3 style="margin-bottom:8px;">Hapus Riwayat Backup</h3>
            <p class="muted" style="margin-top:0; font-size:13px;">
                Yakin ingin menghapus catatan backup berikut?
            </p>
            <div style="margin-bottom:14px;">
                <code id="deleteBackupFileName" style="display:block; word-break:break-all; padding:8px 10px;"></code>
            </div>

            <form id="deleteBackupForm" method="POST" action="">
                @csrf
                @method('DELETE')
                <div id="deleteDriveOptionWrap" style="margin-bottom:16px;">
                    <label style="display:flex; gap:8px; align-items:flex-start; font-size:13px; cursor:pointer;">
                        <input id="deleteFromDriveCheckbox" type="checkbox" name="delete_from_drive" value="1" style="margin-top:3px;">
                        <span>
                            Hapus juga file cadangan di Google Drive
                            <span class="muted" style="display:block; font-size:12px;">
                                Centang untuk mengosongkan kuota Google Drive 15 GB. Jika tidak dicentang, file di Drive tetap tersimpan.
                            </span>
                        </span>
                    </label>
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px;">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="closeDeleteModal()">Batal</button>
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const deleteBaseUrl = @js(url(trim((string) config('backup.dev_panel.prefix', 'dev-panel'), '/').'/backups'));

        function openDeleteModal(id, fileName, hasDrive) {
            const modal = document.getElementById('deleteBackupModal');
            const form = document.getElementById('deleteBackupForm');
            const fileEl = document.getElementById('deleteBackupFileName');
            const driveWrap = document.getElementById('deleteDriveOptionWrap');
            const driveCheck = document.getElementById('deleteFromDriveCheckbox');

            form.action = deleteBaseUrl + '/' + id;
            fileEl.textContent = fileName;
            driveCheck.checked = false;
            driveWrap.style.display = hasDrive ? 'block' : 'none';
            modal.style.display = 'flex';
        }

        function closeDeleteModal() {
            document.getElementById('deleteBackupModal').style.display = 'none';
        }
    </script>
@endsection
