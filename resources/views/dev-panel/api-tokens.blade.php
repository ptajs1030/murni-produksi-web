@extends('dev-panel.layout')
@section('title', 'API & Token Overview')

@section('content')
    <div class="page-header">
        <div>
            <h2>API &amp; Token Overview</h2>
            <p>Ringkasan read-only token Sanctum aktif (nilai hash token tidak pernah ditampilkan).</p>
        </div>
        <a href="{{ $docsUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
            Buka API Docs (/docs/api) ↗
        </a>
    </div>

    @if ($appEnv !== 'local')
        <div class="alert alert-warning">
            Catatan: di environment <code>{{ $appEnv }}</code>, halaman <code>/docs/api</code> bawaan Scramble otomatis diblokir (<code>403 Forbidden</code>) untuk keamanan. Itu perilaku normal, bukan error Dev Panel.
        </div>
    @endif

    @if ($error)
        <div class="alert alert-warning">{{ $error }}</div>
    @else
        <div class="grid grid-4" style="margin-bottom:18px;">
            <div class="card" style="margin-bottom:0;">
                <div class="stat-label">Total Token</div>
                <div class="stat-value">{{ number_format($stats['total_tokens']) }}</div>
            </div>
            <div class="card" style="margin-bottom:0;">
                <div class="stat-label">Token Aktif</div>
                <div class="stat-value" style="color:#86efac;">{{ number_format($stats['active_tokens']) }}</div>
            </div>
            <div class="card" style="margin-bottom:0;">
                <div class="stat-label">Token Kedaluwarsa</div>
                <div class="stat-value" style="color:{{ $stats['expired_tokens'] > 0 ? '#fcd34d' : '#94a3b8' }};">{{ number_format($stats['expired_tokens']) }}</div>
            </div>
            <div class="card" style="margin-bottom:0;">
                <div class="stat-label">APP_ENV</div>
                <div class="stat-value" style="font-size:18px; margin-top:8px;">{{ $appEnv }}</div>
            </div>
        </div>

        <div class="card">
            <h3>Daftar Token Sanctum</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Pemilik</th>
                        <th>Nama Token</th>
                        <th>Abilities</th>
                        <th>Terakhir Dipakai</th>
                        <th>Kedaluwarsa</th>
                        <th>Dibuat</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($tokens as $index => $token)
                        @php
                            $owner = $userMap->get($token->tokenable_id);
                            $abilities = json_decode((string) ($token->abilities ?? '[]'), true);
                            $abilitiesText = is_array($abilities) ? implode(', ', $abilities) : (string) ($token->abilities ?? '-');
                            $isExpired = ! empty($token->expires_at) && \Illuminate\Support\Carbon::parse($token->expires_at)->isPast();
                        @endphp
                        <tr>
                            <td class="muted">{{ ($tokens->firstItem() ?? 1) + $index }}</td>
                            <td>
                                @if ($owner)
                                    <strong>{{ $owner->name }}</strong>
                                    <div class="muted" style="font-size:11px;">
                                        ID: {{ $owner->id }} · <span class="badge badge-muted">{{ $owner->role }}</span>
                                    </div>
                                @else
                                    <span class="muted">ID: {{ $token->tokenable_id }}</span>
                                @endif
                            </td>
                            <td><code>{{ $token->name }}</code></td>
                            <td style="font-size:12px;"><code>{{ $abilitiesText !== '' ? $abilitiesText : '-' }}</code></td>
                            <td style="white-space:nowrap; font-size:12px;">{{ $token->last_used_at ?? 'Belum pernah' }}</td>
                            <td style="white-space:nowrap; font-size:12px;">
                                @if ($token->expires_at)
                                    <span class="badge {{ $isExpired ? 'badge-danger' : 'badge-success' }}">
                                        {{ $token->expires_at }}
                                    </span>
                                @else
                                    <span class="badge badge-muted">Tidak terbatas</span>
                                @endif
                            </td>
                            <td style="white-space:nowrap; font-size:12px;">{{ $token->created_at ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="muted" style="text-align:center; padding:28px;">
                                Belum ada token API Sanctum yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if ($tokens && $tokens->hasPages())
                <div class="pagination">
                    @foreach ($tokens->getUrlRange(1, $tokens->lastPage()) as $page => $url)
                        @if ($page === $tokens->currentPage())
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
