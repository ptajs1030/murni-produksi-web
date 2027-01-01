<?php

use App\Http\Controllers\DevPanel\DevPanelAuthController;
use App\Http\Controllers\DevPanel\DevPanelController;
use App\Http\Middleware\DevPanelAuth;
use Illuminate\Support\Facades\Route;
use Rap2hpoutre\LaravelLogViewer\LogViewerController;

$prefix = trim((string) config('backup.dev_panel.prefix', 'dev-panel'), '/');

Route::prefix($prefix)->name('dev-panel.')->group(function () {
    // Guest routes (login terpisah, dilindungi throttle anti brute force)
    Route::get('/login', [DevPanelAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [DevPanelAuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('login.post');

    // Authenticated Dev Panel routes (session khusus Dev Panel, terpisah dari auth utama)
    Route::middleware(DevPanelAuth::class)->group(function () {
        Route::post('/logout', [DevPanelAuthController::class, 'logout'])->name('logout');

        // Tools 3: Info Server & Environment (read-only)
        Route::get('/', [DevPanelController::class, 'dashboard'])->name('dashboard');

        // Inti 1: Riwayat Backup DB (semua user + hapus riwayat/file Drive untuk developer)
        Route::get('/backups', [DevPanelController::class, 'backups'])->name('backups');
        Route::post('/backups', [DevPanelController::class, 'storeBackup'])->name('backups.store');
        Route::get('/backups/{databaseBackup}/download', [DevPanelController::class, 'downloadBackup'])->name('backups.download');
        Route::delete('/backups/{databaseBackup}', [DevPanelController::class, 'deleteBackup'])->name('backups.destroy');

        // Inti 2: Laravel Logs (reuse rap2hpoutre/laravel-log-viewer)
        Route::get('/logs', [LogViewerController::class, 'index'])->name('logs');

        // Tools 4: Test Koneksi Google Drive
        Route::get('/drive-test', [DevPanelController::class, 'driveTest'])->name('drive-test');
        Route::post('/drive-test', [DevPanelController::class, 'runDriveTest'])->name('drive-test.run');
        Route::post('/drive-test/create-folder', [DevPanelController::class, 'createDriveFolder'])->name('drive-test.create-folder');

        // Tools 5: Test Notifikasi Bot Telegram
        Route::get('/telegram-test', [DevPanelController::class, 'telegramTest'])->name('telegram-test');
        Route::post('/telegram-test', [DevPanelController::class, 'runTelegramTest'])->name('telegram-test.run');

        // Tools 6: DB Health & Audit FK (read-only)
        Route::get('/db-health', [DevPanelController::class, 'dbHealth'])->name('db-health');

        // Tools 7: Migration Status (read-only)
        Route::get('/migrations', [DevPanelController::class, 'migrations'])->name('migrations');

        // Tools 8: Clear Cache / Optimize
        Route::get('/optimize', [DevPanelController::class, 'optimize'])->name('optimize');
        Route::post('/optimize', [DevPanelController::class, 'runOptimize'])->name('optimize.run');

        // Tambahan 9: Log Produksi Viewer (read-only)
        Route::get('/production-logs', [DevPanelController::class, 'productionLogs'])->name('production-logs');

        // Tambahan 10: Status Storage & Symlink (read-only)
        Route::get('/storage-status', [DevPanelController::class, 'storageStatus'])->name('storage-status');

        // Tambahan 11: API & Token Overview (read-only)
        Route::get('/api-tokens', [DevPanelController::class, 'apiTokens'])->name('api-tokens');
    });
});
