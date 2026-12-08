<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        try {
            $perPage = $request->query('per_page', 20);
            $query = AuditLog::query();

            if ($request->has('domain')) {
                $query->where('domain', $request->domain);
            }

            if ($request->has('action')) {
                $query->where('action', $request->action);
            }

            if ($request->has('auditable_type')) {
                $query->where('auditable_type', $request->auditable_type);
            }

            if ($request->has('auditable_id')) {
                $query->where('auditable_id', $request->auditable_id);
            }

            if ($request->has('user_id')) {
                $query->where('user_id', $request->user_id);
            }

            if ($request->has('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            return response()->json($query->latest('id')->paginate($perPage));
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }

    public function show(AuditLog $auditLog)
    {
        try {
            return response()->json($auditLog);
        } catch (\Exception $e) {
            return response()->json(['message' => 'An error occurred: '.$e->getMessage()], 500);
        }
    }
}
