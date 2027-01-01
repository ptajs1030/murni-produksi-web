@extends('dev-panel.layout')
@section('title', 'Log Produksi Viewer')

@section('content')
    <div class="page-header">
        <div>
            <h2>Log Produksi Viewer</h2>
            <p>Daftar aktivitas produksi terbaru dari tabel <code>log_produksi</code> (read-only).</p>
        </div>
    </div>

    @if ($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @else
        <div class="card">
            <form method="GET" action="{{ route('dev-panel.production-logs') }}" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
                <div style="flex:1; min-width:220px;">
                    <label class="muted" style="display:block; font-size:12px; margin-bottom:6px;">Cari (Produk / ID / Deskripsi / User)</label>
                    <input type="text" name="q" class="input" value="{{ $search }}" placeholder="Kata kunci...">
                </div>
                <div style="width:180px;">
                    <label class="muted" style="display:block; font-size:12px; margin-bottom:6px;">Tanggal</label>
                    <input type="date" name="date" class="input" value="{{ $date }}">
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn">Filter</button>
                    @if ($search !== '' || $date !== '')
                        <a href="{{ route('dev-panel.production-logs') }}" class="btn btn-secondary">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card">
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Produk</th>
                        <th>Qty</th>
                        <th>Deskripsi</th>
                        <th>Dibuat Oleh</th>
                        <th>Waktu</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($logs as $index => $log)
                        @php
                            $desc = $log->description;
                            if (is_array($desc)) {
                                $descText = json_encode($desc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                            } else {
                                $descText = (string) ($desc ?? '-');
                            }
                        @endphp
                        <tr>
                            <td class="muted">{{ ($logs->firstItem() ?? 1) + $index }}</td>
                            <td>
                                <strong>{{ $log->product->product_name ?? '-' }}</strong>
                                <div class="muted" style="font-size:11px;">ID: <code>{{ $log->product_id }}</code></div>
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="badge badge-info">{{ number_format((int) $log->quantity) }}</span>
                            </td>
                            <td style="max-width:360px; word-break:break-word; font-size:12px;">
                                {{ $descText !== '' ? $descText : '-' }}
                            </td>
                            <td>
                                @if ($log->createdBy)
                                    {{ $log->createdBy->name }}
                                    <div class="muted" style="font-size:11px;">ID: {{ $log->createdBy->id }}</div>
                                @else
                                    <span class="muted">User #{{ $log->created_by }}</span>
                                @endif
                            </td>
                            <td style="white-space:nowrap; font-size:12px;">
                                {{ $log->created_at?->toDateTimeString() ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="muted" style="text-align:center; padding:28px;">
                                Tidak ada log produksi yang cocok.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if ($logs && $logs->hasPages())
                <div class="pagination">
                    @foreach ($logs->getUrlRange(1, $logs->lastPage()) as $page => $url)
                        @if ($page === $logs->currentPage())
                            <span class="active">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}">{{ $page }}</a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif
@endsection
