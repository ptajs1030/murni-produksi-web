<?php

namespace App\Http\Controllers;

use App\Models\DatabaseBackup;
use App\Services\DatabaseBackupService;
use App\Services\GoogleDriveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DatabaseBackupController extends Controller
{
    public function __construct(
        protected DatabaseBackupService $backupService,
        protected GoogleDriveService $googleDriveService
    ) {}

    public function index(Request $request): Response
    {
        $user = Auth::user();
        $isOwner = $user->isOwner();

        $backups = DatabaseBackup::query()
            ->with(['creator:id,name,email'])
            ->accessibleBy($user)
            ->latest('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('DatabaseBackups/Index', [
            'backups' => $backups,
            'isOwner' => $isOwner,
        ]);
    }

    public function store(Request $request): BinaryFileResponse|JsonResponse
    {
        $user = Auth::user();

        try {
            $result = $this->backupService->createBackup(
                $user->id,
                DatabaseBackup::TYPE_MANUAL_APP
            );

            $backup = $result['backup'];
            $filePath = $result['file_path'];

            return response()
                ->download($filePath, $backup->file_name, [
                    'Content-Type' => 'application/gzip',
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'X-Backup-Id' => (string) $backup->id,
                    'X-Backup-Status' => (string) $backup->status,
                    'X-Backup-File-Name' => $backup->file_name,
                    'X-Backup-Driver' => (string) $backup->backup_driver,
                    'X-Backup-Message' => rawurlencode(str_replace(["\r", "\n"], ' ', (string) ($backup->error_message ?? ''))),
                    'Access-Control-Expose-Headers' => 'Content-Disposition, X-Backup-Id, X-Backup-Status, X-Backup-File-Name, X-Backup-Driver, X-Backup-Message',
                ])
                ->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Maaf, backup belum berhasil dibuat. Silakan coba lagi atau hubungi tim teknis.',
            ], 500);
        }
    }

    public function download(DatabaseBackup $databaseBackup): StreamedResponse|RedirectResponse
    {
        $user = Auth::user();

        if (! $databaseBackup->canBeAccessedBy($user)) {
            abort(403, 'Anda tidak memiliki akses untuk mengunduh backup ini.');
        }

        if (empty($databaseBackup->gdrive_file_id)) {
            toast_error('Backup ini tidak memiliki file di penyimpanan cloud.');

            return back();
        }

        try {
            return $this->googleDriveService->streamDownload(
                $databaseBackup->gdrive_file_id,
                $databaseBackup->file_name,
                'application/gzip'
            );
        } catch (Throwable $e) {
            toast_error('Gagal mengunduh file backup dari penyimpanan cloud.');

            return back();
        }
    }

    public function destroy(Request $request, DatabaseBackup $databaseBackup): RedirectResponse
    {
        $user = Auth::user();

        if (! $user->isOwner()) {
            abort(403, 'Hanya owner yang memiliki akses untuk menghapus riwayat backup.');
        }

        $deleteFromDrive = $request->boolean('delete_from_drive', false);

        if ($deleteFromDrive && ! empty($databaseBackup->gdrive_file_id)) {
            try {
                $deleted = $this->googleDriveService->deleteFile($databaseBackup->gdrive_file_id);
                if (! $deleted) {
                    toast_error('Gagal menghapus file di penyimpanan cloud. Riwayat backup tidak dihapus.');

                    return back();
                }
            } catch (Throwable $e) {
                toast_error('Gagal menghapus file di penyimpanan cloud: '.$e->getMessage());

                return back();
            }
        }

        $databaseBackup->delete();

        toast_success($deleteFromDrive && ! empty($databaseBackup->gdrive_file_id)
            ? 'Riwayat backup dan file di penyimpanan cloud berhasil dihapus.'
            : 'Riwayat backup berhasil dihapus (file di penyimpanan cloud tetap tersimpan).');

        return back();
    }
}
