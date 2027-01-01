@extends('dev-panel.layout')
@section('title', 'Migration Status')

@section('content')
    <div class="page-header">
        <div>
            <h2>Migration Status</h2>
            <p>Output read-only dari <code>php artisan migrate:status</code>.</p>
        </div>
    </div>

    @if ($error)
        <div class="alert alert-danger">{{ $error }}</div>
    @else
        <div class="card">
            <pre>{{ $output }}</pre>
        </div>
    @endif
@endsection
