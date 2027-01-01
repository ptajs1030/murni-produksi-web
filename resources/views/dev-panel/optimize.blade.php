@extends('dev-panel.layout')
@section('title', 'Clear Cache / Optimize')

@section('content')
    <div class="page-header">
        <div>
            <h2>Clear Cache / Optimize</h2>
            <p>Shortcut aman untuk perintah cache & optimasi Laravel (tanpa perintah destruktif database).</p>
        </div>
    </div>

    <div class="card">
        <h3>Status Cache Saat Ini</h3>
        <div style="display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px;">
            <span class="badge {{ $configCached ? 'badge-warning' : 'badge-muted' }}">
                Config Cache: {{ $configCached ? 'Aktif' : 'Nonaktif' }}
            </span>
            <span class="badge {{ $routeCached ? 'badge-info' : 'badge-muted' }}">
                Route Cache: {{ $routeCached ? 'Aktif' : 'Nonaktif' }}
            </span>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            @php
                $actions = [
                    ['key' => 'optimize_clear', 'label' => 'optimize:clear', 'class' => 'btn-warning'],
                    ['key' => 'optimize', 'label' => 'optimize (prod)', 'class' => 'btn-success'],
                    ['key' => 'cache_clear', 'label' => 'cache:clear', 'class' => 'btn-secondary'],
                    ['key' => 'config_clear', 'label' => 'config:clear', 'class' => 'btn-secondary'],
                    ['key' => 'route_clear', 'label' => 'route:clear', 'class' => 'btn-secondary'],
                    ['key' => 'view_clear', 'label' => 'view:clear', 'class' => 'btn-secondary'],
                ];
            @endphp

            @foreach ($actions as $action)
                <form method="POST" action="{{ route('dev-panel.optimize.run') }}" onsubmit="return confirm('Jalankan php artisan {{ $action['label'] }}?');">
                    @csrf
                    <input type="hidden" name="action" value="{{ $action['key'] }}">
                    <button type="submit" class="btn {{ $action['class'] }}">{{ $action['label'] }}</button>
                </form>
            @endforeach
        </div>

        <p class="muted" style="font-size:12px; margin-top:16px; margin-bottom:0;">
            Catatan: di environment <strong>local/dev</strong>, hindari menjalankan <code>optimize</code> agar <code>config:cache</code> tidak menimpa konfigurasi <code>phpunit.xml</code> saat testing.
        </p>
    </div>

    @if ($resultOutput)
        <div class="card">
            <h3>Output Terakhir: <code>php artisan {{ $resultAction }}</code></h3>
            <pre>{{ $resultOutput }}</pre>
        </div>
    @endif
@endsection
