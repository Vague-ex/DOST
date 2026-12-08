<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Services\BackupService;
use Illuminate\Support\Facades\Auth;

class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index()
    {
        $all = Backup::latest()->get();

        return view('admin.backups', [
            'title'    => 'Backup',
            'wide'     => true,
            'backups'  => $all,
            'verified' => $all->where('status', 'verified')->count(),
            'last'     => $all->first(),
        ]);
    }

    public function run()
    {
        $backup = $this->backups->run();
        ActivityLog::record('ran a backup (' . $backup->filename . ')');

        return back()->with('success', 'Backup <code>' . e($backup->filename) . '</code> written, '
            . $backup->rows_captured . ' rows captured. Verify it to complete the cycle.');
    }

    public function verify(Backup $backup)
    {
        [$status, $detail] = $this->backups->verify($backup);
        $backup->update(['status' => $status, 'verified_at' => now()]);
        ActivityLog::record('verified a backup (' . $backup->filename . '): ' . $status);

        return back()->with($status === 'verified' ? 'success' : 'error',
            '<strong>' . ucfirst($status) . '</strong> &mdash; ' . e($detail));
    }

    public function restore(Backup $backup)
    {
        try {
            $applied = $this->backups->restore($backup);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        /* The signed-in account may not exist in the restored data. */
        if (! \App\Models\User::whereKey(Auth::id())->exists()) {
            Auth::logout();
            return redirect()->route('login')
                ->with('warn', 'Archive restored. Your account was not in that backup, so you have been signed out.');
        }

        ActivityLog::record('restored the archive from ' . $backup->filename);

        return back()->with('success', 'Restored ' . $applied . ' statements from <code>'
            . e($backup->filename) . '</code>. The archive is back at that point in time.');
    }

    public function destroy(Backup $backup)
    {
        @unlink($this->backups->path($backup));
        $backup->delete();

        return back()->with('warn', 'Backup removed.');
    }
}
