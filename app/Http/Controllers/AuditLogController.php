<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('audit_logs.view');

        $query = AuditLog::with(['user', 'device']);

        if ($request->filled('action')) {
            $escapedAction = addcslashes(trim((string) $request->action), '%_\\');
            $query->where('action', 'like', "%{$escapedAction}%");
        }

        if ($request->filled('outcome')) {
            $query->where('outcome', (string) $request->outcome);
        }

        if ($request->filled('device_uid')) {
            $escapedDevice = addcslashes(trim((string) $request->device_uid), '%_\\');
            $query->where('device_uid', 'like', "%{$escapedDevice}%");
        }

        if ($request->filled('search')) {
            $escapedSearch = addcslashes(trim((string) $request->search), '%_\\');
            $query->whereHas('user', function ($q) use ($escapedSearch) {
                $q->where('name', 'like', "%{$escapedSearch}%")
                    ->orWhere('username', 'like', "%{$escapedSearch}%");
            });
        }

        $auditLogs = $query->latest()->paginate(20)->withQueryString();

        return view('audit_logs.index', compact('auditLogs'));
    }
}
