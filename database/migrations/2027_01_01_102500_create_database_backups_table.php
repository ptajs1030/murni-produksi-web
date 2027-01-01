<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->string('file_name')->unique();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('backup_driver', 30)->nullable()->comment('mysqldump | php_pdo');
            $table->string('backup_type', 30)->default('manual_app')->comment('manual_app | manual_dev_panel');
            $table->string('gdrive_file_id')->nullable()->index();
            $table->text('gdrive_url')->nullable();
            $table->timestamp('local_downloaded_at')->nullable();
            $table->string('status', 30)->default('processing')->comment('processing | completed | gdrive_failed | failed');
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['created_by', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
