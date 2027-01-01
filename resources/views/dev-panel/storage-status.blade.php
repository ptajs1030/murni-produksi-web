@extends('dev-panel.layout')
@section('title', 'Status Storage & Symlink')

@section('content')
    <div class="page-header">
        <div>
            <h2>Status Storage &amp; Symlink</h2>
            <p>Pemeriksaan read-only symlink <code>public/storage</code>, izin tulis direktori, dan ukuran folder upload.</p>
        </div>
    </div>

    <div class="card">
        <h3>Symlink Public Storage</h3>
        <table class="kv-table">
            <tr>
                <td>Default Filesystem Disk</td>
                <td><code>{{ $defaultDisk }}</code></td>
            </tr>
            <tr>
                <td>Path Symlink</td>
                <td><code>{{ $publicLinkPath }}</code></td>
            </tr>
            <tr>
                <td>Target yang Diharapkan</td>
                <td><code>{{ $expectedTarget }}</code></td>
            </tr>
            <tr>
                <td>Status Symlink</td>
                <td>
                    @if ($symlinkOk)
                        <span class="badge badge-success">Aktif &amp; Valid</span>
                    @elseif ($linkExists && ! $isSymlink)
                        <span class="badge badge-danger">Ada Folder Biasa (Bukan Symlink)</span>
                    @elseif ($isSymlink)
                        <span class="badge badge-warning">Symlink Mengarah ke Target Berbeda</span>
                    @else
                        <span class="badge badge-danger">Belum Dibuat</span>
                    @endif
                </td>
            </tr>
            @if ($linkTarget)
                <tr>
                    <td>Target Aktual</td>
                    <td><code>{{ $linkTarget }}</code></td>
                </tr>
            @endif
        </table>

        @if (! $symlinkOk)
            <div class="alert alert-warning" style="margin-top:14px; margin-bottom:0;">
                Jalankan <code>php artisan storage:link</code> di server bila gambar produk atau logo aplikasi tidak tampil.
            </div>
        @endif
    </div>

    <div class="card">
        <h3>Izin Tulis &amp; Ukuran Folder</h3>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Folder</th>
                    <th>Path</th>
                    <th>Ada</th>
                    <th>Writable</th>
                    <th>Jumlah File</th>
                    <th>Total Ukuran</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($dirStatuses as $dir)
                    <tr>
                        <td><strong>{{ $dir['label'] }}</strong></td>
                        <td><code style="word-break:break-all;">{{ $dir['path'] }}</code></td>
                        <td>
                            <span class="badge {{ $dir['exists'] ? 'badge-success' : 'badge-warning' }}">
                                {{ $dir['exists'] ? 'Ya' : 'Belum' }}
                            </span>
                        </td>
                        <td>
                            <span class="badge {{ $dir['writable'] ? 'badge-success' : 'badge-danger' }}">
                                {{ $dir['writable'] ? 'Ya' : 'Tidak' }}
                            </span>
                        </td>
                        <td>{{ number_format($dir['files']) }}</td>
                        <td style="white-space:nowrap;">{{ $dir['formatted_size'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
