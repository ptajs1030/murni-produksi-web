<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseBackup extends Model
{
    use HasFactory;

    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_GDRIVE_FAILED = 'gdrive_failed';
    public const STATUS_FAILED = 'failed';

    public const TYPE_MANUAL_APP = 'manual_app';
    public const TYPE_MANUAL_DEV_PANEL = 'manual_dev_panel';

    public const DRIVER_MYSQLDUMP = 'mysqldump';
    public const DRIVER_PHP_PDO = 'php_pdo';

    protected $table = 'database_backups';

    protected $fillable = [
        'file_name',
        'size_bytes',
        'backup_driver',
        'backup_type',
        'gdrive_file_id',
        'gdrive_url',
        'local_downloaded_at',
        'status',
        'error_message',
        'created_by',
    ];

    protected $appends = [
        'formatted_size',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'local_downloaded_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        if ($user->isOwner()) {
            return $query;
        }

        return $query->where('created_by', $user->id);
    }

    public function canBeAccessedBy(User $user): bool
    {
        return $user->isOwner() || (int) $this->created_by === (int) $user->id;
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = $this->size_bytes;

        if ($bytes === null || $bytes <= 0) {
            return '-';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2).' '.$units[$power];
    }
}
