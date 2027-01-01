@extends('dev-panel.layout')
@section('title', 'Info Server & Environment')

@section('content')
    <div class="page-header">
        <div>
            <h2>Info Server & Environment</h2>
            <p>Ringkasan read-only server, runtime PHP, dan kesiapan fitur backup (tidak menampilkan nilai secret <code>.env</code>).</p>
        </div>
        <a href="{{ route('dev-panel.backups') }}" class="btn">Buka Riwayat Backup</a>
    </div>

    <div class="grid grid-4" style="margin-bottom: 18px;">
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Total Riwayat Backup</div>
            <div class="stat-value">{{ $stats['total_backups'] }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Backup Selesai</div>
            <div class="stat-value" style="color: #86efac;">{{ $stats['completed_backups'] }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Backup / Drive Gagal</div>
            <div class="stat-value" style="color: {{ $stats['failed_backups'] > 0 ? '#fca5a5' : '#86efac' }};">{{ $stats['failed_backups'] }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Driver Dump Aktif</div>
            <div class="stat-value" style="font-size:18px; margin-top:8px;">{{ $capabilities['effective_driver'] }}</div>
        </div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <h3>Runtime & Database</h3>
            <table class="kv-table">
                <tr><td>PHP Version</td><td><code>{{ $info['php_version'] }}</code></td></tr>
                <tr><td>Laravel Version</td><td><code>{{ $info['laravel_version'] }}</code></td></tr>
                <tr><td>APP_ENV</td><td><span class="badge badge-info">{{ $info['app_env'] }}</span></td></tr>
                <tr><td>APP_DEBUG</td><td><span class="badge {{ $info['app_debug'] === 'true' ? 'badge-warning' : 'badge-success' }}">{{ $info['app_debug'] }}</span></td></tr>
                <tr><td>Timezone</td><td><code>{{ $info['app_timezone'] }}</code></td></tr>
                <tr><td>Database Driver</td><td><code>{{ $info['db_driver'] }}</code></td></tr>
                <tr><td>Database Name</td><td><code>{{ $info['db_name'] }}</code></td></tr>
                <tr><td>DB Version</td><td><code>{{ $info['db_version'] }}</code></td></tr>
                <tr><td>Config Cached</td><td><span class="badge {{ $info['config_cached'] ? 'badge-warning' : 'badge-muted' }}">{{ $info['config_cached'] ? 'Ya' : 'Tidak' }}</span></td></tr>
                <tr><td>Route Cached</td><td><span class="badge {{ $info['route_cached'] ? 'badge-info' : 'badge-muted' }}">{{ $info['route_cached'] ? 'Ya' : 'Tidak' }}</span></td></tr>
            </table>
        </div>

        <div class="card">
            <h3>Kesiapan Backup & PHP Limits</h3>
            <table class="kv-table">
                <tr><td>Env Label Backup</td><td><code>{{ $capabilities['env_label'] }}</code></td></tr>
                <tr><td>Configured Driver</td><td><code>{{ $capabilities['configured_driver'] }}</code></td></tr>
                <tr><td>proc_open()</td><td><span class="badge {{ $capabilities['proc_open_enabled'] ? 'badge-success' : 'badge-warning' }}">{{ $capabilities['proc_open_enabled'] ? 'Aktif' : 'Nonaktif' }}</span></td></tr>
                <tr><td>exec()</td><td><span class="badge {{ $capabilities['exec_enabled'] ? 'badge-success' : 'badge-warning' }}">{{ $capabilities['exec_enabled'] ? 'Aktif' : 'Nonaktif' }}</span></td></tr>
                <tr><td>mysqldump Binary</td><td><code>{{ $capabilities['mysqldump_binary'] ?: 'Tidak ditemukan' }}</code></td></tr>
                <tr><td>Ext: zlib / pdo_mysql / curl</td><td>
                    <span class="badge {{ $capabilities['gzip_ext_loaded'] ? 'badge-success' : 'badge-danger' }}">zlib</span>
                    <span class="badge {{ $capabilities['pdo_mysql_loaded'] ? 'badge-success' : 'badge-danger' }}">pdo_mysql</span>
                    <span class="badge {{ $capabilities['curl_loaded'] ? 'badge-success' : 'badge-warning' }}">curl</span>
                </td></tr>
                <tr><td>Temp Folder Writable</td><td><span class="badge {{ $capabilities['temp_path_writable'] ? 'badge-success' : 'badge-danger' }}">{{ $capabilities['temp_path_writable'] ? 'Ya' : 'Tidak' }}</span></td></tr>
                <tr><td>Google Drive</td><td>
                    <span class="badge {{ $info['gdrive_enabled'] && $info['gdrive_configured'] ? 'badge-success' : 'badge-muted' }}">
                        {{ $info['gdrive_enabled'] ? ($info['gdrive_configured'] ? 'Aktif & Lengkap' : 'Aktif, Belum Lengkap') : 'Nonaktif' }}
                    </span>
                </td></tr>
                <tr><td>Telegram Notif</td><td>
                    <span class="badge {{ $info['telegram_enabled'] && $info['telegram_configured'] ? 'badge-success' : 'badge-muted' }}">
                        {{ $info['telegram_enabled'] ? ($info['telegram_configured'] ? 'Aktif & Lengkap' : 'Aktif, Belum Lengkap') : 'Nonaktif' }}
                    </span>
                </td></tr>
                <tr><td>memory / upload / post</td><td><code>{{ $info['memory_limit'] }} / {{ $info['upload_max_filesize'] }} / {{ $info['post_max_size'] }}</code></td></tr>
                <tr><td>max_execution_time</td><td><code>{{ $info['max_execution_time'] }}s</code></td></tr>
                <tr><td>Disk (Free / Total)</td><td><code>{{ $info['disk_free'] }} / {{ $info['disk_total'] }}</code></td></tr>
            </table>
        </div>
    </div>

    @if ($stats['latest_backup'])
        <div class="card">
            <h3>Backup Terakhir</h3>
            <p class="muted" style="margin:0;">
                <code>{{ $stats['latest_backup']->file_name }}</code> —
                {{ $stats['latest_backup']->formatted_size }} —
                {{ $stats['latest_backup']->backup_driver }} —
                {{ $stats['latest_backup']->created_at?->toDateTimeString() }}
            </p>
        </div>
    @endif
@endsection
