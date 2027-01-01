<?php

namespace App\Http\Controllers\DevPanel;

use App\Http\Controllers\Controller;
use App\Models\DatabaseBackup;
use App\Models\LogProduksi;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Services\GoogleDriveService;
use App\Services\TelegramNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DevPanelController extends Controller
{
    public function __construct(
        protected DatabaseBackupService $backupService,
        protected GoogleDriveService $googleDriveService,
        protected TelegramNotificationService $telegramService
    ) {}

    /**
     * Menu Tambahan 1: Info Server & Environment (read-only, tanpa secret .env)
     */
    public function dashboard(): View
    {
        $capabilities = $this->backupService->getEnvironmentCapabilities();
        $diskFree = @disk_free_space(base_path());
        $diskTotal = @disk_total_space(base_path());

        $dbDriver = (string) config('database.default');
        $dbName = (string) DB::connection()->getDatabaseName();
        $dbVersion = null;
        try {
            $dbVersion = (string) (DB::selectOne('SELECT VERSION() AS version')->version ?? '-');
        } catch (Throwable) {
            $dbVersion = '-';
        }

        $info = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'app_env' => (string) config('app.env'),
            'app_debug' => config('app.debug') ? 'true' : 'false',
            'app_timezone' => (string) config('app.timezone'),
            'db_driver' => $dbDriver,
            'db_name' => $dbName,
            'db_version' => $dbVersion,
            'memory_limit' => (string) ini_get('memory_limit'),
            'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
            'post_max_size' => (string) ini_get('post_max_size'),
            'max_execution_time' => (string) ini_get('max_execution_time'),
            'disk_free' => $diskFree !== false ? $this->formatBytes((int) $diskFree) : '-',
            'disk_total' => $diskTotal !== false ? $this->formatBytes((int) $diskTotal) : '-',
            'config_cached' => file_exists(base_path('bootstrap/cache/config.php')),
            'route_cached' => file_exists(base_path('bootstrap/cache/routes-v7.php')),
            'gdrive_enabled' => $this->googleDriveService->isEnabled(),
            'gdrive_configured' => $this->googleDriveService->isConfigured(),
            'telegram_enabled' => $this->telegramService->isEnabled(),
            'telegram_configured' => $this->telegramService->isConfigured(),
        ];

        $stats = [
            'total_backups' => DatabaseBackup::count(),
            'completed_backups' => DatabaseBackup::where('status', DatabaseBackup::STATUS_COMPLETED)->count(),
            'failed_backups' => DatabaseBackup::whereIn('status', [
                DatabaseBackup::STATUS_FAILED,
                DatabaseBackup::STATUS_GDRIVE_FAILED,
            ])->count(),
            'latest_backup' => DatabaseBackup::latest('created_at')->first(),
        ];

        return view('dev-panel.dashboard', compact('info', 'capabilities', 'stats'));
    }

    /**
     * Menu Inti 1: Riwayat Backup DB (semua user lintas sistem)
     */
    public function backups(): View
    {
        $backups = DatabaseBackup::query()
            ->with(['creator:id,name,email'])
            ->latest('created_at')
            ->paginate(20);

        return view('dev-panel.backups', [
            'backups' => $backups,
            'capabilities' => $this->backupService->getEnvironmentCapabilities(),
            'gdriveEnabled' => $this->googleDriveService->isEnabled(),
            'gdriveConfigured' => $this->googleDriveService->isConfigured(),
        ]);
    }

    public function storeBackup(): BinaryFileResponse|RedirectResponse
    {
        try {
            $result = $this->backupService->createBackup(
                null,
                DatabaseBackup::TYPE_MANUAL_DEV_PANEL
            );

            $backup = $result['backup'];
            $filePath = $result['file_path'];

            return response()
                ->download($filePath, $backup->file_name, [
                    'Content-Type' => 'application/gzip',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'X-Backup-Status' => (string) $backup->status,
                    'X-Backup-File-Name' => $backup->file_name,
                    'X-Backup-Message' => rawurlencode(str_replace(["\r", "\n"], ' ', (string) ($backup->error_message ?? ''))),
                ])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return redirect()
                ->route('dev-panel.backups')
                ->with('error', 'Backup gagal: '.$e->getMessage());
        }
    }

    public function downloadBackup(DatabaseBackup $databaseBackup): StreamedResponse|RedirectResponse
    {
        if (empty($databaseBackup->gdrive_file_id)) {
            return back()->with('error', 'Backup ini tidak memiliki file di Google Drive.');
        }

        try {
            return $this->googleDriveService->streamDownload(
                $databaseBackup->gdrive_file_id,
                $databaseBackup->file_name,
                'application/gzip'
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal download dari Google Drive: '.$e->getMessage());
        }
    }

    public function deleteBackup(Request $request, DatabaseBackup $databaseBackup): RedirectResponse
    {
        $deleteFromDrive = $request->boolean('delete_from_drive', false);
        $hasDriveFile = ! empty($databaseBackup->gdrive_file_id);

        if ($deleteFromDrive && $hasDriveFile) {
            try {
                $deleted = $this->googleDriveService->deleteFile($databaseBackup->gdrive_file_id);
                if (! $deleted) {
                    return back()->with('error', 'Gagal menghapus file di Google Drive. Catatan riwayat backup tidak dihapus.');
                }
            } catch (Throwable $e) {
                return back()->with('error', 'Gagal menghapus file di Google Drive: '.$e->getMessage());
            }
        }

        $fileName = $databaseBackup->file_name;
        $databaseBackup->delete();

        return redirect()
            ->route('dev-panel.backups')
            ->with('success', $deleteFromDrive && $hasDriveFile
                ? "Riwayat backup \"{$fileName}\" dan file di Google Drive berhasil dihapus."
                : "Riwayat backup \"{$fileName}\" berhasil dihapus (file di Google Drive tetap tersimpan).");
    }

    /**
     * Menu Tambahan 2: Test Koneksi Google Drive + Buat Folder Otomatis (scope drive.file)
     */
    public function driveTest(): View
    {
        $envLabel = (string) config('backup.env_label', config('app.env', 'local'));
        $suggestedFolder = 'murni-produksi-backup-'.preg_replace('/[^a-z0-9_-]+/', '-', strtolower($envLabel));

        return view('dev-panel.drive-test', [
            'gdriveEnabled' => $this->googleDriveService->isEnabled(),
            'hasOAuthCredentials' => $this->googleDriveService->hasOAuthCredentials(),
            'isConfigured' => $this->googleDriveService->isConfigured(),
            'missingKeys' => $this->googleDriveService->getMissingConfigKeys(),
            'folderIdConfigured' => filled(config('backup.google_drive.folder_id')),
            'suggestedFolder' => $suggestedFolder,
            'testResult' => session('drive_test_result'),
            'createdFolder' => session('drive_created_folder'),
        ]);
    }

    public function runDriveTest(): RedirectResponse
    {
        $result = $this->googleDriveService->testConnection();

        return redirect()
            ->route('dev-panel.drive-test')
            ->with('drive_test_result', $result);
    }

    public function createDriveFolder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'folder_name' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_\- ]+$/'],
        ]);

        try {
            $folder = $this->googleDriveService->createFolder(trim($validated['folder_name']));

            return redirect()
                ->route('dev-panel.drive-test')
                ->with('drive_created_folder', $folder)
                ->with('success', "Folder \"{$folder['name']}\" berhasil dibuat. Salin ID folder ke GOOGLE_DRIVE_FOLDER_ID di .env.");
        } catch (Throwable $e) {
            return redirect()
                ->route('dev-panel.drive-test')
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Test Koneksi & Pengiriman Bot Telegram ke Channel
     */
    public function telegramTest(): View
    {
        return view('dev-panel.telegram-test', [
            'telegramEnabled' => $this->telegramService->isEnabled(),
            'isConfigured' => $this->telegramService->isConfigured(),
            'missingKeys' => $this->telegramService->getMissingConfigKeys(),
            'chatIdMasked' => $this->maskChatId((string) config('backup.telegram.chat_id', '')),
            'testResult' => session('telegram_test_result'),
        ]);
    }

    public function runTelegramTest(): RedirectResponse
    {
        $result = $this->telegramService->testConnection();

        return redirect()
            ->route('dev-panel.telegram-test')
            ->with('telegram_test_result', $result);
    }

    protected function maskChatId(string $chatId): string
    {
        if ($chatId === '') {
            return '-';
        }
        if (str_starts_with($chatId, '@')) {
            return $chatId;
        }
        $len = strlen($chatId);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($chatId, 0, 4).str_repeat('*', $len - 7).substr($chatId, -3);
    }

    /**
     * Menu Tambahan 3: Database Health & Audit Foreign Key (read-only)
     */
    public function dbHealth(): View
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $database = (string) $connection->getDatabaseName();

        $tables = [];
        $totalBytes = 0;
        $totalRows = 0;
        $totalFks = 0;
        $orphanFindings = [];
        $error = null;

        try {
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $tableRows = DB::select(
                    'SELECT TABLE_NAME AS table_name, ENGINE AS engine, TABLE_ROWS AS approx_rows,
                            COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS size_bytes
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = "BASE TABLE"
                     ORDER BY size_bytes DESC, TABLE_NAME ASC',
                    [$database]
                );

                foreach ($tableRows as $row) {
                    $size = (int) $row->size_bytes;
                    $rows = (int) $row->approx_rows;
                    $totalBytes += $size;
                    $totalRows += $rows;
                    $tables[] = [
                        'name' => $row->table_name,
                        'engine' => $row->engine ?? '-',
                        'approx_rows' => $rows,
                        'size_bytes' => $size,
                        'formatted_size' => $this->formatBytes($size),
                    ];
                }

                $fks = DB::select(
                    'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name,
                            REFERENCED_TABLE_NAME AS ref_table, REFERENCED_COLUMN_NAME AS ref_column,
                            CONSTRAINT_NAME AS constraint_name
                     FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL
                     ORDER BY TABLE_NAME, COLUMN_NAME',
                    [$database]
                );

                $totalFks = count($fks);

                foreach ($fks as $fk) {
                    $t = $this->quoteIdentifier($fk->table_name);
                    $c = $this->quoteIdentifier($fk->column_name);
                    $rt = $this->quoteIdentifier($fk->ref_table);
                    $rc = $this->quoteIdentifier($fk->ref_column);

                    $countRow = DB::selectOne(
                        "SELECT COUNT(*) AS orphan_count
                         FROM {$t} t
                         LEFT JOIN {$rt} r ON t.{$c} = r.{$rc}
                         WHERE t.{$c} IS NOT NULL AND r.{$rc} IS NULL"
                    );

                    $orphanCount = (int) ($countRow->orphan_count ?? 0);
                    if ($orphanCount > 0) {
                        $orphanFindings[] = [
                            'table' => $fk->table_name,
                            'column' => $fk->column_name,
                            'ref_table' => $fk->ref_table,
                            'ref_column' => $fk->ref_column,
                            'constraint' => $fk->constraint_name,
                            'orphans' => $orphanCount,
                        ];
                    }
                }
            } else {
                $error = "Audit ukuran tabel & FK otomatis saat ini mendukung MySQL/MariaDB (driver aktif: {$driver}).";
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('dev-panel.db-health', [
            'database' => $database,
            'driver' => $driver,
            'tables' => $tables,
            'totalTables' => count($tables),
            'totalRows' => $totalRows,
            'totalSizeFormatted' => $this->formatBytes($totalBytes),
            'totalFks' => $totalFks,
            'orphanFindings' => $orphanFindings,
            'error' => $error,
        ]);
    }

    /**
     * Menu Tambahan 4: Migration Status (read-only)
     */
    public function migrations(): View
    {
        $output = '';
        $error = null;

        try {
            Artisan::call('migrate:status', ['--no-ansi' => true]);
            $output = trim(Artisan::output());
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('dev-panel.migrations', compact('output', 'error'));
    }

    /**
     * Menu Tambahan 5: Clear Cache / Optimize (hanya perintah aman, tanpa perintah destruktif)
     */
    public function optimize(): View
    {
        return view('dev-panel.optimize', [
            'configCached' => file_exists(base_path('bootstrap/cache/config.php')),
            'routeCached' => file_exists(base_path('bootstrap/cache/routes-v7.php')),
            'resultOutput' => session('optimize_output'),
            'resultAction' => session('optimize_action'),
        ]);
    }

    /**
     * Menu Tambahan 9: Log Produksi Viewer (read-only)
     */
    public function productionLogs(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $date = trim((string) $request->query('date', ''));
        $error = null;
        $logs = null;

        try {
            if (! Schema::hasTable('log_produksi')) {
                $error = 'Tabel log_produksi belum tersedia di database.';
            } else {
                $query = LogProduksi::query()
                    ->with(['product', 'createdBy:id,name,email'])
                    ->latest('created_at');

                if ($search !== '') {
                    $query->where(function ($q) use ($search) {
                        $q->where('product_id', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhereHas('product', function ($pq) use ($search) {
                                $pq->where('product_name', 'like', "%{$search}%");
                            })
                            ->orWhereHas('createdBy', function ($uq) use ($search) {
                                $uq->where('name', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%");
                            });
                    });
                }

                if ($date !== '') {
                    $query->whereDate('created_at', $date);
                }

                $logs = $query->paginate(20)->withQueryString();
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('dev-panel.production-logs', [
            'logs' => $logs,
            'search' => $search,
            'date' => $date,
            'error' => $error,
        ]);
    }

    /**
     * Menu Tambahan 10: Status Storage & Symlink (read-only)
     */
    public function storageStatus(): View
    {
        $publicLinkPath = public_path('storage');
        $expectedTarget = storage_path('app/public');
        $linkExists = file_exists($publicLinkPath) || is_link($publicLinkPath);
        $isSymlink = is_link($publicLinkPath);
        $linkTarget = $isSymlink ? @readlink($publicLinkPath) : null;
        $realLinkTarget = $linkExists ? @realpath($publicLinkPath) : false;
        $realExpected = @realpath($expectedTarget);
        $symlinkOk = $isSymlink && $realLinkTarget !== false && $realExpected !== false && $realLinkTarget === $realExpected;

        $directories = [
            ['label' => 'Logs', 'path' => storage_path('logs')],
            ['label' => 'Framework', 'path' => storage_path('framework')],
            ['label' => 'Backup Temp (Private)', 'path' => $this->backupService->getTempPath()],
            ['label' => 'Public Uploads', 'path' => storage_path('app/public')],
            ['label' => 'Settings Logo', 'path' => storage_path('app/public/settings')],
        ];

        $dirStatuses = [];
        foreach ($directories as $dir) {
            $exists = is_dir($dir['path']);
            $writable = $exists && is_writable($dir['path']);
            $stats = $exists ? $this->getDirectoryStats($dir['path']) : ['files' => 0, 'bytes' => 0];

            $dirStatuses[] = [
                'label' => $dir['label'],
                'path' => $dir['path'],
                'exists' => $exists,
                'writable' => $writable,
                'files' => $stats['files'],
                'formatted_size' => $this->formatBytes($stats['bytes']),
            ];
        }

        return view('dev-panel.storage-status', [
            'publicLinkPath' => $publicLinkPath,
            'expectedTarget' => $expectedTarget,
            'linkExists' => $linkExists,
            'isSymlink' => $isSymlink,
            'linkTarget' => $linkTarget,
            'symlinkOk' => $symlinkOk,
            'dirStatuses' => $dirStatuses,
            'defaultDisk' => (string) config('filesystems.default', 'local'),
        ]);
    }

    /**
     * Menu Tambahan 11: API & Token Overview (read-only, tanpa menampilkan hash token)
     */
    public function apiTokens(): View
    {
        $error = null;
        $tokens = null;
        $stats = [
            'total_tokens' => 0,
            'active_tokens' => 0,
            'expired_tokens' => 0,
        ];
        $userMap = collect();

        try {
            if (! Schema::hasTable('personal_access_tokens')) {
                $error = 'Tabel personal_access_tokens belum tersedia di database.';
            } else {
                $now = now();
                $stats['total_tokens'] = DB::table('personal_access_tokens')->count();
                $stats['expired_tokens'] = DB::table('personal_access_tokens')
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $now)
                    ->count();
                $stats['active_tokens'] = max(0, $stats['total_tokens'] - $stats['expired_tokens']);

                $tokens = DB::table('personal_access_tokens')
                    ->select([
                        'id',
                        'tokenable_type',
                        'tokenable_id',
                        'name',
                        'abilities',
                        'last_used_at',
                        'expires_at',
                        'created_at',
                    ])
                    ->orderByDesc('last_used_at')
                    ->orderByDesc('created_at')
                    ->paginate(20);

                $userIds = collect($tokens->items())
                    ->where('tokenable_type', User::class)
                    ->pluck('tokenable_id')
                    ->unique()
                    ->filter()
                    ->values();

                if ($userIds->isNotEmpty()) {
                    $userMap = User::query()
                        ->whereIn('id', $userIds)
                        ->get(['id', 'name', 'email', 'role'])
                        ->keyBy('id');
                }
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('dev-panel.api-tokens', [
            'tokens' => $tokens,
            'stats' => $stats,
            'userMap' => $userMap,
            'docsUrl' => url('/docs/api'),
            'appEnv' => (string) config('app.env', 'local'),
            'error' => $error,
        ]);
    }

    /**
     * @return array{files: int, bytes: int}
     */
    protected function getDirectoryStats(string $path): array
    {
        $files = 0;
        $bytes = 0;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $files++;
                    $bytes += (int) $file->getSize();
                }
            }
        } catch (Throwable) {
            return ['files' => 0, 'bytes' => 0];
        }

        return ['files' => $files, 'bytes' => $bytes];
    }

    public function runOptimize(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:optimize,optimize_clear,cache_clear,config_clear,route_clear,view_clear'],
        ]);

        $commandMap = [
            'optimize' => 'optimize',
            'optimize_clear' => 'optimize:clear',
            'cache_clear' => 'cache:clear',
            'config_clear' => 'config:clear',
            'route_clear' => 'route:clear',
            'view_clear' => 'view:clear',
        ];

        $command = $commandMap[$validated['action']];

        try {
            Log::info('Dev Panel artisan command executed', [
                'command' => $command,
                'ip' => $request->ip(),
            ]);

            Artisan::call($command, ['--no-ansi' => true]);
            $output = trim(Artisan::output());

            return redirect()
                ->route('dev-panel.optimize')
                ->with('success', "Perintah `php artisan {$command}` selesai dijalankan.")
                ->with('optimize_action', $command)
                ->with('optimize_output', $output ?: '(Selesai tanpa output)');
        } catch (Throwable $e) {
            return redirect()
                ->route('dev-panel.optimize')
                ->with('error', "Gagal menjalankan `{$command}`: ".$e->getMessage());
        }
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2).' '.$units[$power];
    }

    protected function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }
}
