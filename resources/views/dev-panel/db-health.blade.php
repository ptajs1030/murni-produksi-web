@extends('dev-panel.layout')
@section('title', 'DB Health & Audit FK')

@section('content')
    <div class="page-header">
        <div>
            <h2>Database Health & Audit Foreign Key</h2>
            <p>Pemeriksaan read-only ukuran tabel dan deteksi orphan foreign key pada <code>{{ $database }}</code>.</p>
        </div>
    </div>

    @if ($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @endif

    <div class="grid grid-4" style="margin-bottom:18px;">
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Total Tabel</div>
            <div class="stat-value">{{ $totalTables }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Perkiraan Total Baris</div>
            <div class="stat-value">{{ number_format($totalRows) }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">Total Ukuran (Data + Index)</div>
            <div class="stat-value" style="font-size:20px; margin-top:8px;">{{ $totalSizeFormatted }}</div>
        </div>
        <div class="card" style="margin-bottom:0;">
            <div class="stat-label">FK Bermasalah / Total FK</div>
            <div class="stat-value" style="color: {{ count($orphanFindings) > 0 ? '#fcd34d' : '#86efac' }};">
                {{ count($orphanFindings) }} / {{ $totalFks }}
            </div>
        </div>
    </div>

    <div class="card">
        <h3>Hasil Audit Orphan Foreign Key</h3>
        @if (count($orphanFindings) === 0)
            <div class="alert alert-success" style="margin-bottom:0;">
                Semua {{ $totalFks }} foreign key bersih (0 baris orphan).
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Tabel & Kolom</th>
                        <th>Referensi</th>
                        <th>Constraint</th>
                        <th>Jumlah Orphan</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orphanFindings as $item)
                        <tr>
                            <td><code>{{ $item['table'] }}.{{ $item['column'] }}</code></td>
                            <td><code>{{ $item['ref_table'] }}.{{ $item['ref_column'] }}</code></td>
                            <td class="muted">{{ $item['constraint'] }}</td>
                            <td><span class="badge badge-warning">{{ $item['orphans'] }} baris</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card">
        <h3>Ukuran Tabel (Diurutkan Terbesar)</h3>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>#</th>
                    <th>Nama Tabel</th>
                    <th>Engine</th>
                    <th>Perkiraan Baris</th>
                    <th>Ukuran</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($tables as $i => $table)
                    <tr>
                        <td class="muted">{{ $i + 1 }}</td>
                        <td><code>{{ $table['name'] }}</code></td>
                        <td>{{ $table['engine'] }}</td>
                        <td>{{ number_format($table['approx_rows']) }}</td>
                        <td style="white-space:nowrap;">{{ $table['formatted_size'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted" style="text-align:center;">Tidak ada data tabel.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
