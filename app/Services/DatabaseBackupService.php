<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    public function __construct(
        protected GoogleDriveService $googleDriveService,
        protected TelegramNotificationService $telegramService
    ) {}

    /**
     * Buat backup .sql.gz sementara, upload ke Google Drive (jika aktif),
     * catat riwayat di tabel database_backups, lalu kembalikan path file temp
     * untuk di-stream download ke browser dan dihapus setelah terkirim.
     *
     * @return array{backup: DatabaseBackup, file_path: string}
     */
    public function createBackup(?int $userId, string $backupType = DatabaseBackup::TYPE_MANUAL_APP): array
    {
        @set_time_limit((int) config('backup.dump_timeout', 300));

        $this->ensureTempDirectoryExists();

        $fileName = $this->generateUniqueFileName($userId, $backupType);
        $filePath = $this->getTempPath().DIRECTORY_SEPARATOR.$fileName;
        $driverUsed = $this->resolveDriver();

        $backup = DatabaseBackup::create([
            'file_name' => $fileName,
            'backup_driver' => $driverUsed,
            'backup_type' => $backupType,
            'status' => DatabaseBackup::STATUS_PROCESSING,
            'created_by' => $userId,
        ]);

        try {
            if ($driverUsed === DatabaseBackup::DRIVER_MYSQLDUMP) {
                $this->dumpWithMysqldump($filePath);
            } else {
                $this->dumpWithPhpPdo($filePath);
            }

            if (! is_file($filePath) || filesize($filePath) === 0) {
                throw new RuntimeException('File backup gagal dibuat atau berukuran 0 byte.');
            }

            $sizeBytes = (int) filesize($filePath);
            $backup->size_bytes = $sizeBytes;
            $backup->local_downloaded_at = now();

            if ($this->googleDriveService->isEnabled()) {
                try {
                    $uploaded = $this->googleDriveService->uploadFile($filePath, $fileName, 'application/gzip');
                    $backup->gdrive_file_id = $uploaded['id'] ?? null;
                    $backup->gdrive_url = $uploaded['webViewLink'] ?? null;
                    $backup->status = DatabaseBackup::STATUS_COMPLETED;
                    $backup->error_message = null;
                } catch (Throwable $e) {
                    Log::error('Google Drive backup upload failed', [
                        'backup_id' => $backup->id,
                        'file_name' => $fileName,
                        'error' => $e->getMessage(),
                    ]);

                    $backup->status = DatabaseBackup::STATUS_GDRIVE_FAILED;
                    $backup->error_message = 'Upload Google Drive gagal: '.$e->getMessage();
                }
            } else {
                $backup->status = DatabaseBackup::STATUS_COMPLETED;
                $backup->error_message = 'Google Drive nonaktif (backup hanya di-download lokal).';
            }

            $backup->save();
            $backup = $backup->fresh();

            $this->telegramService->sendBackupNotification($backup);

            return [
                'backup' => $backup,
                'file_path' => $filePath,
            ];
        } catch (Throwable $e) {
            $this->cleanupFile($filePath);

            $backup->update([
                'status' => DatabaseBackup::STATUS_FAILED,
                'error_message' => $e->getMessage(),
            ]);

            $this->telegramService->sendBackupNotification($backup->fresh());

            Log::error('Database backup failed', [
                'backup_id' => $backup->id,
                'driver' => $driverUsed,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Pola nama file:
     * backup_{env_label}_YYYYMMDD_HHMMSS_user{id}.sql.gz
     * (atau _devpanel jika dipicu dari Dev Panel tanpa user utama)
     */
    public function generateUniqueFileName(?int $userId, string $backupType = DatabaseBackup::TYPE_MANUAL_APP): string
    {
        $rawLabel = (string) config('backup.env_label', config('app.env', 'local'));
        $envLabel = strtolower(trim($rawLabel));
        $envLabel = preg_replace('/[^a-z0-9_-]+/', '-', $envLabel) ?: 'app';
        $envLabel = trim($envLabel, '-_') ?: 'app';

        $timestamp = now()->format('Ymd_His');
        $actor = $userId !== null
            ? 'user'.$userId
            : ($backupType === DatabaseBackup::TYPE_MANUAL_DEV_PANEL ? 'devpanel' : 'system');

        $baseName = "backup_{$envLabel}_{$timestamp}_{$actor}";
        $fileName = "{$baseName}.sql.gz";

        $attempt = 1;
        while (DatabaseBackup::where('file_name', $fileName)->exists()) {
            $fileName = "{$baseName}_{$attempt}.sql.gz";
            $attempt++;
        }

        return $fileName;
    }

    public function resolveDriver(): string
    {
        $configured = strtolower((string) config('backup.driver', 'auto'));

        if ($configured === DatabaseBackup::DRIVER_MYSQLDUMP) {
            if (! $this->canUseMysqldump()) {
                throw new RuntimeException('DB_BACKUP_DRIVER=mysqldump dipilih, tetapi proc_open/binary mysqldump tidak tersedia di server ini.');
            }

            return DatabaseBackup::DRIVER_MYSQLDUMP;
        }

        if ($configured === 'php' || $configured === DatabaseBackup::DRIVER_PHP_PDO) {
            return DatabaseBackup::DRIVER_PHP_PDO;
        }

        // auto (hybrid)
        return $this->canUseMysqldump()
            ? DatabaseBackup::DRIVER_MYSQLDUMP
            : DatabaseBackup::DRIVER_PHP_PDO;
    }

    public function canUseMysqldump(): bool
    {
        if (! $this->isFunctionEnabled('proc_open')) {
            return false;
        }

        return $this->resolveMysqldumpBinary() !== null;
    }

    public function resolveMysqldumpBinary(): ?string
    {
        $configured = config('backup.mysqldump_binary');
        if (is_string($configured) && $configured !== '') {
            return (is_file($configured) && is_executable($configured)) ? $configured : null;
        }

        $candidates = [
            '/usr/local/bin/mysqldump',
            '/opt/homebrew/bin/mysqldump',
            '/usr/bin/mysqldump',
            '/usr/local/mysql/bin/mysqldump',
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }

        if ($this->isFunctionEnabled('exec')) {
            $output = [];
            $code = 1;
            @exec('command -v mysqldump 2>/dev/null', $output, $code);
            if ($code === 0 && ! empty($output[0])) {
                $found = trim($output[0]);
                if (is_file($found) && is_executable($found)) {
                    return $found;
                }
            }
        }

        return null;
    }

    public function isFunctionEnabled(string $functionName): bool
    {
        if (! function_exists($functionName)) {
            return false;
        }

        $disabled = (string) ini_get('disable_functions');
        if ($disabled === '') {
            return true;
        }

        $disabledList = array_map('trim', explode(',', strtolower($disabled)));

        return ! in_array(strtolower($functionName), $disabledList, true);
    }

    public function getTempPath(): string
    {
        return rtrim((string) config('backup.temp_path', storage_path('app/backups')), DIRECTORY_SEPARATOR);
    }

    public function cleanupFile(?string $filePath): void
    {
        if (! $filePath || ! is_file($filePath)) {
            return;
        }

        $realBase = realpath($this->getTempPath());
        $realFile = realpath($filePath);

        if ($realBase && $realFile && str_starts_with($realFile, $realBase.DIRECTORY_SEPARATOR)) {
            @unlink($realFile);
        }
    }

    public function getEnvironmentCapabilities(): array
    {
        return [
            'configured_driver' => (string) config('backup.driver', 'auto'),
            'effective_driver' => $this->resolveEffectiveDriverSafely(),
            'proc_open_enabled' => $this->isFunctionEnabled('proc_open'),
            'exec_enabled' => $this->isFunctionEnabled('exec'),
            'mysqldump_binary' => $this->resolveMysqldumpBinary(),
            'gzip_ext_loaded' => extension_loaded('zlib'),
            'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
            'curl_loaded' => extension_loaded('curl'),
            'temp_path_writable' => $this->isTempDirectoryWritable(),
            'env_label' => (string) config('backup.env_label', config('app.env', 'local')),
        ];
    }

    protected function resolveEffectiveDriverSafely(): string
    {
        try {
            return $this->resolveDriver();
        } catch (Throwable $e) {
            return 'error: '.$e->getMessage();
        }
    }

    protected function isTempDirectoryWritable(): bool
    {
        try {
            $this->ensureTempDirectoryExists();

            return is_writable($this->getTempPath());
        } catch (Throwable) {
            return false;
        }
    }

    protected function ensureTempDirectoryExists(): void
    {
        $path = $this->getTempPath();

        if (! is_dir($path) && ! @mkdir($path, 0750, true) && ! is_dir($path)) {
            throw new RuntimeException("Gagal membuat direktori backup sementara: {$path}");
        }
    }

    protected function dumpWithMysqldump(string $outputGzPath): void
    {
        if (! extension_loaded('zlib')) {
            throw new RuntimeException('Ekstensi PHP zlib tidak tersedia untuk membuat file .sql.gz.');
        }

        $binary = $this->resolveMysqldumpBinary();
        if (! $binary) {
            throw new RuntimeException('Binary mysqldump tidak ditemukan.');
        }

        $connectionName = (string) config('database.default');
        $dbConfig = config("database.connections.{$connectionName}");

        if (! is_array($dbConfig) || ! in_array($dbConfig['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Fitur backup database saat ini mendukung koneksi MySQL/MariaDB.');
        }

        $database = (string) ($dbConfig['database'] ?? '');
        $username = (string) ($dbConfig['username'] ?? '');
        $password = (string) ($dbConfig['password'] ?? '');
        $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $port = (string) ($dbConfig['port'] ?? '3306');
        $socket = (string) ($dbConfig['unix_socket'] ?? '');

        if ($database === '') {
            throw new RuntimeException('Nama database belum dikonfigurasi.');
        }

        // Simpan kredensial ke file sementara berizin 0600 agar password tidak tampil di ps / CLI args
        $defaultsFile = tempnam($this->getTempPath(), 'mycnf_');
        if ($defaultsFile === false) {
            throw new RuntimeException('Gagal membuat file konfigurasi sementara mysqldump.');
        }

        @chmod($defaultsFile, 0600);

        $cnfLines = [
            '[client]',
            'user="'.$this->escapeMyCnfValue($username).'"',
            'password="'.$this->escapeMyCnfValue($password).'"',
        ];

        if ($socket !== '') {
            $cnfLines[] = 'socket="'.$this->escapeMyCnfValue($socket).'"';
        } else {
            $cnfLines[] = 'host="'.$this->escapeMyCnfValue($host).'"';
            $cnfLines[] = 'port='.$port;
        }

        file_put_contents($defaultsFile, implode("\n", $cnfLines)."\n");

        $command = [
            $binary,
            '--defaults-extra-file='.$defaultsFile,
            '--single-transaction',
            '--quick',
            '--skip-add-drop-table',
            '--no-tablespaces',
            '--hex-blob',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            $database,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $gz = null;
        $process = null;

        try {
            $gz = @gzopen($outputGzPath, 'wb6');
            if ($gz === false) {
                throw new RuntimeException('Gagal membuka file output .sql.gz untuk ditulis.');
            }

            $process = @proc_open($command, $descriptors, $pipes);
            if (! is_resource($process)) {
                throw new RuntimeException('Gagal menjalankan proses mysqldump.');
            }

            fclose($pipes[0]);

            $this->writeSqlHeader($gz, $database, 'mysqldump');

            while (! feof($pipes[1])) {
                $line = fgets($pipes[1], 65536);
                if ($line === false) {
                    break;
                }

                // Pengaman ekstra: pastikan tidak ada statement DROP TABLE IF EXISTS
                if (preg_match('/^\s*DROP\s+TABLE\s+IF\s+EXISTS\b/i', $line)) {
                    continue;
                }

                gzwrite($gz, $line);
            }

            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);

            $exitCode = proc_close($process);
            $process = null;

            if ($exitCode !== 0) {
                $errorDetail = trim((string) $stderr) ?: "Exit code {$exitCode}";
                throw new RuntimeException("mysqldump gagal: {$errorDetail}");
            }

            $this->writeSqlFooter($gz);
            gzclose($gz);
            $gz = null;
        } catch (Throwable $e) {
            if (is_resource($process)) {
                @proc_close($process);
            }
            if ($gz !== false && $gz !== null) {
                @gzclose($gz);
            }
            $this->cleanupFile($outputGzPath);
            throw $e;
        } finally {
            if (is_file($defaultsFile)) {
                @unlink($defaultsFile);
            }
        }
    }

    protected function dumpWithPhpPdo(string $outputGzPath): void
    {
        if (! extension_loaded('zlib')) {
            throw new RuntimeException('Ekstensi PHP zlib tidak tersedia untuk membuat file .sql.gz.');
        }

        $connection = DB::connection();
        $driver = $connection->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Pure PHP dumper saat ini hanya mendukung MySQL/MariaDB (aktif: {$driver}).");
        }

        $database = (string) $connection->getDatabaseName();
        $batchSize = max(50, (int) config('backup.insert_batch_size', 300));
        $pdo = $connection->getPdo();

        $gz = @gzopen($outputGzPath, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Gagal membuka file output .sql.gz untuk ditulis.');
        }

        try {
            $this->writeSqlHeader($gz, $database, 'php_pdo');

            $fullTables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            $baseTables = [];
            $views = [];

            foreach ($fullTables as $row) {
                $name = (string) ($row[0] ?? '');
                $type = strtoupper((string) ($row[1] ?? 'BASE TABLE'));
                if ($type === 'VIEW') {
                    $views[] = $name;
                } else {
                    $baseTables[] = $name;
                }
            }

            foreach ($baseTables as $table) {
                $quotedTable = $this->quoteIdentifier($table);
                $createRow = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM);
                $createSql = $createRow[1] ?? null;

                if (! $createSql) {
                    continue;
                }

                gzwrite($gz, "\n-- --------------------------------------------------------\n");
                gzwrite($gz, "-- Table structure for table {$quotedTable}\n");
                gzwrite($gz, "-- --------------------------------------------------------\n\n");
                gzwrite($gz, $createSql.";\n\n");

                $this->dumpTableData($pdo, $gz, $table, $quotedTable, $batchSize);
            }

            foreach ($views as $view) {
                $quotedView = $this->quoteIdentifier($view);
                $createViewRow = $pdo->query("SHOW CREATE VIEW {$quotedView}")->fetch(PDO::FETCH_NUM);
                $createViewSql = $createViewRow[1] ?? null;

                if (! $createViewSql) {
                    continue;
                }

                gzwrite($gz, "\n-- --------------------------------------------------------\n");
                gzwrite($gz, "-- Structure for view {$quotedView}\n");
                gzwrite($gz, "-- --------------------------------------------------------\n\n");
                gzwrite($gz, $createViewSql.";\n\n");
            }

            $this->writeSqlFooter($gz);
            gzclose($gz);
        } catch (Throwable $e) {
            @gzclose($gz);
            $this->cleanupFile($outputGzPath);
            throw $e;
        }
    }

    /**
     * @param  resource  $gz
     */
    protected function dumpTableData(PDO $pdo, $gz, string $table, string $quotedTable, int $batchSize): void
    {
        $columnsStmt = $pdo->query("SHOW COLUMNS FROM {$quotedTable}");
        $columns = $columnsStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($columns)) {
            return;
        }

        $columnNames = array_map(fn ($col) => $this->quoteIdentifier((string) $col['Field']), $columns);
        $binaryColumns = [];
        foreach ($columns as $col) {
            $type = strtolower((string) ($col['Type'] ?? ''));
            $binaryColumns[(string) $col['Field']] = (bool) preg_match('/\b(blob|binary|bit|geometry|point|linestring|polygon)\b/', $type);
        }

        $columnList = implode(', ', $columnNames);
        $insertPrefix = "INSERT INTO {$quotedTable} ({$columnList}) VALUES\n";

        $stmt = $pdo->prepare("SELECT * FROM {$quotedTable}");
        $stmt->execute();

        $batch = [];
        $hasRows = false;

        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            if (! $hasRows) {
                gzwrite($gz, "-- Dumping data for table {$quotedTable}\n\n");
                $hasRows = true;
            }

            $values = [];
            foreach ($row as $colName => $value) {
                $values[] = $this->formatSqlValue($pdo, $value, $binaryColumns[$colName] ?? false);
            }

            $batch[] = '('.implode(', ', $values).')';

            if (count($batch) >= $batchSize) {
                gzwrite($gz, $insertPrefix.implode(",\n", $batch).";\n");
                $batch = [];
            }
        }

        if (! empty($batch)) {
            gzwrite($gz, $insertPrefix.implode(",\n", $batch).";\n");
        }

        if ($hasRows) {
            gzwrite($gz, "\n");
        }
    }

    protected function formatSqlValue(PDO $pdo, mixed $value, bool $isBinary = false): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $str = (string) $value;

        if ($isBinary) {
            return $str === '' ? "''" : '0x'.bin2hex($str);
        }

        return $pdo->quote($str);
    }

    /**
     * @param  resource  $gz
     */
    protected function writeSqlHeader($gz, string $database, string $driver): void
    {
        $appName = (string) config('backup.app_name', config('app.name', 'Laravel'));
        $timestamp = now()->toDateTimeString();
        $header = <<<SQL
-- {$appName} — Database Backup
-- Database : `{$database}`
-- Generated: {$timestamp}
-- Driver   : {$driver}
-- Note     : Without DROP TABLE IF EXISTS; FOREIGN_KEY_CHECKS disabled during import.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS=0;
SET NAMES utf8mb4;


SQL;

        gzwrite($gz, $header);
    }

    /**
     * @param  resource  $gz
     */
    protected function writeSqlFooter($gz): void
    {
        gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS=1;\n");
    }

    protected function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    protected function escapeMyCnfValue(string $value): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $value);
    }
}
