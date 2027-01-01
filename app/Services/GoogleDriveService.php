<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class GoogleDriveService
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';
    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';
    private const CACHE_KEY_PREFIX = 'gdrive_access_token_';
    private const UPLOAD_CHUNK_SIZE = 5 * 1024 * 1024; // 5 MB (kelipatan 256 KB sesuai syarat Google Drive)

    public function isEnabled(): bool
    {
        return (bool) config('backup.google_drive.enabled', false);
    }

    public function isConfigured(): bool
    {
        return $this->hasOAuthCredentials()
            && filled(config('backup.google_drive.folder_id'));
    }

    public function hasOAuthCredentials(): bool
    {
        return filled(config('backup.google_drive.client_id'))
            && filled(config('backup.google_drive.client_secret'))
            && filled(config('backup.google_drive.refresh_token'));
    }

    public function getMissingOAuthKeys(): array
    {
        $map = [
            'GOOGLE_DRIVE_CLIENT_ID' => 'backup.google_drive.client_id',
            'GOOGLE_DRIVE_CLIENT_SECRET' => 'backup.google_drive.client_secret',
            'GOOGLE_DRIVE_REFRESH_TOKEN' => 'backup.google_drive.refresh_token',
        ];

        $missing = [];
        foreach ($map as $envKey => $configKey) {
            if (! filled(config($configKey))) {
                $missing[] = $envKey;
            }
        }

        return $missing;
    }

    public function getMissingConfigKeys(): array
    {
        $map = [
            'GOOGLE_DRIVE_CLIENT_ID' => 'backup.google_drive.client_id',
            'GOOGLE_DRIVE_CLIENT_SECRET' => 'backup.google_drive.client_secret',
            'GOOGLE_DRIVE_REFRESH_TOKEN' => 'backup.google_drive.refresh_token',
            'GOOGLE_DRIVE_FOLDER_ID' => 'backup.google_drive.folder_id',
        ];

        $missing = [];
        foreach ($map as $envKey => $configKey) {
            if (! filled(config($configKey))) {
                $missing[] = $envKey;
            }
        }

        return $missing;
    }

    public function getAccessToken(bool $forceRefresh = false): string
    {
        if (! $this->hasOAuthCredentials()) {
            $missing = implode(', ', $this->getMissingOAuthKeys());
            throw new RuntimeException("Kredensial OAuth Google Drive belum lengkap. Cek .env: {$missing}");
        }

        $cacheKey = self::CACHE_KEY_PREFIX.sha1((string) config('backup.google_drive.client_id'));

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $timeout = (int) config('backup.google_drive.timeout', 120);

        $response = Http::asForm()
            ->timeout($timeout)
            ->post(self::TOKEN_URL, [
                'client_id' => (string) config('backup.google_drive.client_id'),
                'client_secret' => (string) config('backup.google_drive.client_secret'),
                'refresh_token' => (string) config('backup.google_drive.refresh_token'),
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            $error = $response->json('error_description') ?? $response->json('error') ?? $response->body();
            throw new RuntimeException('Gagal mengambil access token Google Drive: '.$error);
        }

        $token = (string) $response->json('access_token', '');
        $expiresIn = (int) $response->json('expires_in', 3600);

        if ($token === '') {
            throw new RuntimeException('Response OAuth Google Drive tidak menyertakan access_token.');
        }

        Cache::put($cacheKey, $token, now()->addSeconds(max(60, $expiresIn - 60)));

        return $token;
    }

    /**
     * Upload file menggunakan Google Drive Resumable Upload API
     * agar file berukuran besar tetap hemat RAM.
     *
     * @return array{id: string, name: string, size: int|null, webViewLink: string|null}
     */
    public function uploadFile(string $localPath, string $fileName, string $mimeType = 'application/gzip'): array
    {
        if (! is_file($localPath)) {
            throw new RuntimeException("File backup tidak ditemukan: {$localPath}");
        }

        $fileSize = (int) filesize($localPath);
        if ($fileSize <= 0) {
            throw new RuntimeException('File backup kosong (0 byte), batal upload ke Google Drive.');
        }

        $accessToken = $this->getAccessToken();
        $folderId = (string) config('backup.google_drive.folder_id');
        if ($folderId === '') {
            throw new RuntimeException('GOOGLE_DRIVE_FOLDER_ID belum diisi di .env.');
        }
        $timeout = (int) config('backup.google_drive.timeout', 120);

        // Step 1: Inisiasi sesi resumable upload
        $initResponse = Http::withToken($accessToken)
            ->timeout($timeout)
            ->withHeaders([
                'X-Upload-Content-Type' => $mimeType,
                'X-Upload-Content-Length' => (string) $fileSize,
            ])
            ->post(self::UPLOAD_URL.'?uploadType=resumable&fields=id,name,size,webViewLink', [
                'name' => $fileName,
                'parents' => [$folderId],
            ]);

        if (! $initResponse->successful()) {
            $message = $initResponse->json('error.message') ?? $initResponse->body();
            throw new RuntimeException("Gagal memulai upload Google Drive: {$message}");
        }

        $uploadUrl = (string) $initResponse->header('Location');
        if ($uploadUrl === '') {
            throw new RuntimeException('Google Drive tidak mengembalikan URL resumable upload (Location header).');
        }

        // Step 2: Kirim file per chunk (5 MB) untuk menjaga penggunaan memori tetap kecil
        $handle = @fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Gagal membaca file backup lokal: {$localPath}");
        }

        $offset = 0;
        $lastBody = null;

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, self::UPLOAD_CHUNK_SIZE);
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca chunk file backup saat upload.');
                }

                $chunkLength = strlen($chunk);
                if ($chunkLength === 0) {
                    break;
                }

                $endByte = $offset + $chunkLength - 1;

                $chunkResponse = Http::withToken($accessToken)
                    ->timeout($timeout)
                    ->withHeaders([
                        'Content-Length' => (string) $chunkLength,
                        'Content-Range' => "bytes {$offset}-{$endByte}/{$fileSize}",
                    ])
                    ->withBody($chunk, $mimeType)
                    ->put($uploadUrl);

                $status = $chunkResponse->status();

                if ($status === 308) {
                    // Chunk diterima, lanjut ke chunk berikutnya
                    $offset += $chunkLength;
                    continue;
                }

                if ($status === 200 || $status === 201) {
                    $lastBody = $chunkResponse->json();
                    $offset += $chunkLength;
                    break;
                }

                $message = $chunkResponse->json('error.message') ?? $chunkResponse->body();
                throw new RuntimeException("Upload chunk Google Drive gagal (HTTP {$status}): {$message}");
            }
        } finally {
            fclose($handle);
        }

        if (! is_array($lastBody) || empty($lastBody['id'])) {
            throw new RuntimeException('Upload selesai tetapi Google Drive tidak mengembalikan file ID.');
        }

        return [
            'id' => (string) $lastBody['id'],
            'name' => (string) ($lastBody['name'] ?? $fileName),
            'size' => isset($lastBody['size']) ? (int) $lastBody['size'] : $fileSize,
            'webViewLink' => isset($lastBody['webViewLink']) ? (string) $lastBody['webViewLink'] : null,
        ];
    }

    /**
     * Stream file langsung dari Google Drive API ke browser tanpa menyimpan file di server.
     */
    public function streamDownload(string $fileId, string $downloadFileName, string $mimeType = 'application/gzip'): StreamedResponse
    {
        $accessToken = $this->getAccessToken();
        $url = self::FILES_URL.'/'.rawurlencode($fileId).'?alt=media';
        $timeout = (int) config('backup.google_drive.timeout', 120);

        // Cek metadata dulu agar error 404/403 tidak dikirim sebagai file korup
        $meta = $this->getFileMetadata($fileId, $accessToken);
        $size = isset($meta['size']) ? (int) $meta['size'] : null;

        $headers = [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'attachment; filename="'.addcslashes($downloadFileName, '"\\').'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ];

        if ($size !== null && $size > 0) {
            $headers['Content-Length'] = (string) $size;
        }

        return response()->stream(function () use ($url, $accessToken, $timeout) {
            if (! extension_loaded('curl')) {
                $response = Http::withToken($accessToken)->timeout($timeout)->get($url);
                echo $response->body();

                return;
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_HTTPHEADER => ["Authorization: Bearer {$accessToken}"],
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_TIMEOUT => max(60, $timeout),
                CURLOPT_WRITEFUNCTION => function ($ch, string $data) {
                    echo $data;
                    if (ob_get_level() > 0) {
                        @ob_flush();
                    }
                    flush();

                    return strlen($data);
                },
            ]);

            curl_exec($ch);
            curl_close($ch);
        }, 200, $headers);
    }

    public function getFileMetadata(string $fileId, ?string $accessToken = null): array
    {
        $token = $accessToken ?? $this->getAccessToken();
        $timeout = (int) config('backup.google_drive.timeout', 120);

        $response = Http::withToken($token)
            ->timeout($timeout)
            ->get(self::FILES_URL.'/'.rawurlencode($fileId), [
                'fields' => 'id,name,size,mimeType,trashed,webViewLink',
            ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Gagal membaca metadata file Google Drive (HTTP {$response->status()}): {$message}");
        }

        $data = $response->json();
        if (! is_array($data) || ($data['trashed'] ?? false) === true) {
            throw new RuntimeException('File backup tidak ditemukan atau berada di Trash Google Drive.');
        }

        return $data;
    }

    public function deleteFile(string $fileId): bool
    {
        $token = $this->getAccessToken();
        $timeout = (int) config('backup.google_drive.timeout', 120);

        $response = Http::withToken($token)
            ->timeout($timeout)
            ->delete(self::FILES_URL.'/'.rawurlencode($fileId));

        return $response->successful() || $response->status() === 404;
    }

    /**
     * Buat folder baru langsung oleh aplikasi (penting untuk scope minimal `drive.file`,
     * karena Google Drive API hanya mengizinkan akses folder yang dibuat oleh aplikasi itu sendiri).
     *
     * @return array{id: string, name: string, webViewLink: string|null}
     */
    public function createFolder(string $folderName): array
    {
        $token = $this->getAccessToken(true);
        $timeout = (int) config('backup.google_drive.timeout', 120);

        $response = Http::withToken($token)
            ->timeout($timeout)
            ->post(self::FILES_URL.'?fields=id,name,webViewLink', [
                'name' => $folderName,
                'mimeType' => 'application/vnd.google-apps.folder',
            ]);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?? $response->body();
            throw new RuntimeException("Gagal membuat folder Google Drive (HTTP {$response->status()}): {$message}");
        }

        $data = $response->json();
        if (! is_array($data) || empty($data['id'])) {
            throw new RuntimeException('Google Drive tidak mengembalikan ID folder baru.');
        }

        return [
            'id' => (string) $data['id'],
            'name' => (string) ($data['name'] ?? $folderName),
            'webViewLink' => isset($data['webViewLink']) ? (string) $data['webViewLink'] : null,
        ];
    }

    /**
     * Test koneksi OAuth 2.0 & akses folder tujuan tanpa upload file.
     *
     * @return array{ok: bool, enabled: bool, configured: bool, message: string, folder?: array, checked_at: string}
     */
    public function testConnection(): array
    {
        $checkedAt = now()->toDateTimeString();
        $enabled = $this->isEnabled();
        $configured = $this->isConfigured();

        if (! $configured) {
            return [
                'ok' => false,
                'enabled' => $enabled,
                'configured' => false,
                'message' => 'Konfigurasi belum lengkap: '.implode(', ', $this->getMissingConfigKeys()),
                'checked_at' => $checkedAt,
            ];
        }

        try {
            $token = $this->getAccessToken(true);
            $folderId = (string) config('backup.google_drive.folder_id');

            $response = Http::withToken($token)
                ->timeout((int) config('backup.google_drive.timeout', 120))
                ->get(self::FILES_URL.'/'.rawurlencode($folderId), [
                    'fields' => 'id,name,mimeType,trashed,webViewLink',
                ]);

            if (! $response->successful()) {
                $message = $response->json('error.message') ?? $response->body();
                $hint = $response->status() === 404
                    ? ' (Dengan scope drive.file, folder yang dibuat manual di web Drive tidak bisa diakses — gunakan tombol "Buat Folder Backup Otomatis" di halaman ini.)'
                    : '';

                return [
                    'ok' => false,
                    'enabled' => $enabled,
                    'configured' => true,
                    'message' => "Token OAuth valid, tetapi folder tujuan tidak bisa diakses (HTTP {$response->status()}): {$message}{$hint}",
                    'checked_at' => $checkedAt,
                ];
            }

            $folder = $response->json();
            if (($folder['trashed'] ?? false) === true) {
                return [
                    'ok' => false,
                    'enabled' => $enabled,
                    'configured' => true,
                    'message' => 'Folder tujuan berada di Trash Google Drive.',
                    'checked_at' => $checkedAt,
                ];
            }

            if (($folder['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
                return [
                    'ok' => false,
                    'enabled' => $enabled,
                    'configured' => true,
                    'message' => 'GOOGLE_DRIVE_FOLDER_ID bukan merupakan folder Google Drive.',
                    'checked_at' => $checkedAt,
                ];
            }

            return [
                'ok' => true,
                'enabled' => $enabled,
                'configured' => true,
                'message' => $enabled
                    ? 'Koneksi Google Drive OAuth 2.0 berhasil & folder tujuan siap digunakan.'
                    : 'Koneksi OAuth berhasil, tetapi GOOGLE_DRIVE_ENABLED masih false di .env.',
                'folder' => [
                    'id' => (string) ($folder['id'] ?? ''),
                    'name' => (string) ($folder['name'] ?? ''),
                    'webViewLink' => (string) ($folder['webViewLink'] ?? ''),
                ],
                'checked_at' => $checkedAt,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'enabled' => $enabled,
                'configured' => true,
                'message' => $e->getMessage(),
                'checked_at' => $checkedAt,
            ];
        }
    }
}
