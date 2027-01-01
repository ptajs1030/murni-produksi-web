<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TelegramNotificationService
{
    private const API_BASE = 'https://api.telegram.org';
    private const MAX_MESSAGE_LENGTH = 4000;

    public function isEnabled(): bool
    {
        return (bool) config('backup.telegram.enabled', false);
    }

    public function isConfigured(): bool
    {
        return filled(config('backup.telegram.bot_token'))
            && filled(config('backup.telegram.chat_id'));
    }

    public function getMissingConfigKeys(): array
    {
        $missing = [];
        if (! filled(config('backup.telegram.bot_token'))) {
            $missing[] = 'TELEGRAM_BOT_TOKEN';
        }
        if (! filled(config('backup.telegram.chat_id'))) {
            $missing[] = 'TELEGRAM_CHANNEL_ID';
        }

        return $missing;
    }

    /**
     * Kirim pesan uji coba ke channel Telegram untuk memastikan token & hak admin channel valid.
     *
     * @return array{ok: bool, enabled: bool, configured: bool, message: string, checked_at: string}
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
            $envLabel = strtoupper((string) config('backup.env_label', config('app.env', 'local')));
            $appName = (string) config('backup.app_name', config('app.name', 'Laravel'));
            $timezone = (string) config('app.timezone', 'Asia/Jakarta');
            $timestamp = now()->timezone($timezone)->format('d-m-Y H:i:s');

            $htmlMessage = implode("\n", [
                "🧪 <b>TES KONEKSI BOT TELEGRAM [{$this->escape($envLabel)}]</b>",
                '',
                "<b>Aplikasi:</b> {$this->escape($appName)}",
                "<b>Waktu:</b> {$this->escape($timestamp)} ({$this->escape($timezone)})",
                '<b>Status:</b> Koneksi bot & izin posting channel berfungsi.',
            ]);

            $botToken = (string) config('backup.telegram.bot_token');
            $chatId = (string) config('backup.telegram.chat_id');
            $timeout = max(3, (int) config('backup.telegram.timeout', 10));

            $response = Http::timeout($timeout)->post(self::API_BASE."/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $htmlMessage,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if (! $response->successful() || $response->json('ok') !== true) {
                $desc = (string) ($response->json('description') ?? "HTTP {$response->status()}");

                return [
                    'ok' => false,
                    'enabled' => $enabled,
                    'configured' => true,
                    'message' => "Telegram menolak pengiriman pesan (HTTP {$response->status()}): {$desc}",
                    'checked_at' => $checkedAt,
                ];
            }

            return [
                'ok' => true,
                'enabled' => $enabled,
                'configured' => true,
                'message' => $enabled
                    ? 'Pesan uji coba berhasil terkirim ke channel Telegram.'
                    : 'Pesan uji coba terkirim, tetapi TELEGRAM_BACKUP_ENABLED masih false di .env.',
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

    /**
     * Kirim notifikasi hasil backup database ke channel Telegram.
     * Bersifat fail-safe: error pengiriman Telegram dicatat ke log dan tidak menggagalkan backup.
     */
    public function sendBackupNotification(DatabaseBackup $backup): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        if (! $this->isConfigured()) {
            Log::warning('Telegram backup notification skipped: TELEGRAM_BOT_TOKEN atau TELEGRAM_CHANNEL_ID belum diisi.');

            return false;
        }

        try {
            $message = $this->formatBackupMessage($backup);

            return $this->sendMessage($message);
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim notifikasi backup ke Telegram', [
                'backup_id' => $backup->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function formatBackupMessage(DatabaseBackup $backup): string
    {
        $backup->loadMissing('creator:id,name,email');

        $envLabel = strtoupper((string) config('backup.env_label', config('app.env', 'local')));
        $appName = (string) config('backup.app_name', config('app.name', 'Laravel'));
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $timestamp = ($backup->created_at ?? now())->copy()->timezone($timezone)->format('d-m-Y H:i:s');

        $statusMeta = match ($backup->status) {
            DatabaseBackup::STATUS_COMPLETED => ['icon' => '✅', 'label' => 'BERHASIL'],
            DatabaseBackup::STATUS_GDRIVE_FAILED => ['icon' => '⚠️', 'label' => 'LOKAL BERHASIL, UPLOAD GDRIVE GAGAL'],
            DatabaseBackup::STATUS_FAILED => ['icon' => '❌', 'label' => 'GAGAL'],
            default => ['icon' => 'ℹ️', 'label' => strtoupper((string) $backup->status)],
        };

        $actor = $backup->creator
            ? "{$backup->creator->name} (ID: {$backup->creator->id})"
            : ($backup->backup_type === DatabaseBackup::TYPE_MANUAL_DEV_PANEL ? 'Dev Panel' : 'System');

        $source = $backup->backup_type === DatabaseBackup::TYPE_MANUAL_DEV_PANEL
            ? 'Dev Panel'
            : 'Aplikasi Utama';

        $lines = [
            "{$statusMeta['icon']} <b>BACKUP DATABASE [{$this->escape($envLabel)}]</b>",
            '',
            "<b>Aplikasi:</b> {$this->escape($appName)}",
            "<b>Status:</b> {$this->escape($statusMeta['label'])}",
            "<b>Oleh:</b> {$this->escape($actor)}",
            "<b>Sumber:</b> {$this->escape($source)}",
            "<b>Waktu:</b> {$this->escape($timestamp)} ({$this->escape($timezone)})",
            "<b>File:</b> <code>{$this->escape($backup->file_name)}</code>",
            "<b>Ukuran:</b> {$this->escape($backup->formatted_size)}",
            "<b>Driver:</b> <code>{$this->escape((string) ($backup->backup_driver ?? '-'))}</code>",
        ];

        if (! empty($backup->gdrive_url)) {
            $safeUrl = htmlspecialchars((string) $backup->gdrive_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $lines[] = "<b>Google Drive:</b> <a href=\"{$safeUrl}\">Buka File</a>";
        }

        if (! empty($backup->error_message)) {
            $errorText = Str::limit(trim((string) $backup->error_message), 1200, '...');
            $prefix = $backup->status === DatabaseBackup::STATUS_COMPLETED ? 'Catatan' : 'Pesan Error';
            $lines[] = '';
            $lines[] = "<b>{$prefix}:</b>";
            $lines[] = "<pre>{$this->escape($errorText)}</pre>";
        }

        $text = implode("\n", $lines);

        if (mb_strlen($text) > self::MAX_MESSAGE_LENGTH) {
            return mb_substr($text, 0, self::MAX_MESSAGE_LENGTH - 3).'...';
        }

        return $text;
    }

    protected function sendMessage(string $htmlMessage): bool
    {
        $botToken = (string) config('backup.telegram.bot_token');
        $chatId = (string) config('backup.telegram.chat_id');
        $timeout = max(3, (int) config('backup.telegram.timeout', 10));

        $url = self::API_BASE."/bot{$botToken}/sendMessage";

        $response = Http::timeout($timeout)->post($url, [
            'chat_id' => $chatId,
            'text' => $htmlMessage,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            Log::warning('Telegram API mengembalikan response gagal', [
                'http_status' => $response->status(),
                'description' => $response->json('description') ?? $response->body(),
            ]);

            return false;
        }

        return true;
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
