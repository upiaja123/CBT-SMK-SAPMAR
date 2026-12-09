<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;

class SystemAdminController extends Controller
{
    public function index()
    {
        // Require super_admin role
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Akses ditolak.');

        // Server Information
        $serverInfo = [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'os' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')',
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
        ];

        // Database Information
        $dbConnection = DB::connection()->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $dbVersion = DB::select("select version() as version")[0]->version ?? 'Unknown';
        $dbSize = 0;
        
        try {
            $databaseName = DB::connection()->getDatabaseName();
            if ($dbConnection === 'mysql') {
                $sizeQuery = DB::select("SELECT SUM(data_length + index_length) / 1024 / 1024 AS size FROM information_schema.tables WHERE table_schema = ?", [$databaseName]);
                $dbSize = round($sizeQuery[0]->size ?? 0, 2);
            }
        } catch (\Exception $e) {
            // Log error or ignore
        }

        $dbInfo = [
            'connection' => $dbConnection,
            'version' => $dbVersion,
            'size_mb' => $dbSize,
            'name' => DB::connection()->getDatabaseName()
        ];

        // Retrieve Backups
        $diskName = config('backup.backup.destination.disks')[0] ?? 'local';
        $disk = Storage::disk($diskName);
        $backupPath = config('backup.backup.name', config('app.name'));
        
        $backups = [];
        if ($disk->exists($backupPath)) {
            $files = $disk->files($backupPath);
            foreach ($files as $file) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'zip') {
                    $backups[] = [
                        'path' => $file,
                        'name' => basename($file),
                        'size' => round($disk->size($file) / 1024 / 1024, 2),
                        'date' => \Carbon\Carbon::createFromTimestamp($disk->lastModified($file)),
                    ];
                }
            }
        }

        // Sort backups (newest first)
        usort($backups, function($a, $b) {
            return $b['date']->timestamp - $a['date']->timestamp;
        });

        // Maintenance Mode Status
        $isDown = app()->isDownForMaintenance();

        return view('system.index', compact('serverInfo', 'dbInfo', 'backups', 'isDown'));
    }

    public function toggleMaintenance(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Akses ditolak.');

        if (app()->isDownForMaintenance()) {
            Artisan::call('up');
            return back()->with('success', 'Sistem kembali online (Maintenance Dinonaktifkan).');
        } else {
            $secret = \Illuminate\Support\Str::random(32);
            Artisan::call('down', [
                '--secret' => $secret
            ]);
            return back()
                ->with('warning', 'Sistem dalam mode pemeliharaan (Maintenance Aktif). Rute khusus sistem dan login tetap dapat diakses.')
                ->withCookie(\Illuminate\Foundation\Http\MaintenanceModeBypassCookie::create($secret));
        }
    }

    public function runBackup(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Akses ditolak.');
        
        try {
            // For now, only backup DB to avoid timeout and disk space issues
            Artisan::call('backup:run', ['--only-db' => true]);
            
            // AuditLog::record('system.backup.created', null, null, null);
            return back()->with('success', 'Backup database berhasil dilakukan.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal melakukan backup: ' . $e->getMessage());
        }
    }

    public function downloadBackup(Request $request)
    {
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Akses ditolak.');

        $rawPath = (string) $request->query('path', '');
        $diskName = config('backup.backup.destination.disks')[0] ?? 'local';
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk($diskName);
        $backupPath = trim((string) config('backup.backup.name', config('app.name')), '/\\');

        $normalizedRequested = trim(str_replace('\\', '/', $rawPath), '/');
        $fileName = basename($normalizedRequested);
        $expectedPath = $backupPath !== '' ? ($backupPath . '/' . $fileName) : $fileName;

        if (
            $rawPath === '' ||
            $fileName === '' ||
            $fileName === '.' ||
            $fileName === '..' ||
            str_contains($rawPath, '..') ||
            strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) !== 'zip' ||
            ($normalizedRequested !== $expectedPath && $normalizedRequested !== $fileName)
        ) {
            abort(403, 'Akses file backup tidak valid.');
        }

        if ($disk->exists($expectedPath)) {
            return $disk->download($expectedPath, $fileName);
        }

        return back()->with('error', 'File backup tidak ditemukan.');
    }

    public function createStorageLink(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Akses ditolak.');

        Artisan::call('storage:link');
        AuditLog::record('system.storage_link', null, null, null, 'success', 'Storage symlink dibuat oleh Super Admin');

        return back()->with('success', 'Folder penyimpanan publik berhasil dihubungkan.');
    }
}
