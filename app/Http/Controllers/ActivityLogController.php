<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->input('category'), fn ($q, $v) => $q->where('category', $v))
            ->when($request->input('user_id'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->input('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->input('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('action', 'like', "%{$t}%")->orWhere('reference', 'like', "%{$t}%")->orWhere('reason', 'like', "%{$t}%")))
            ->latest('id')->paginate(50)->withQueryString();

        return view('activity.index', ['logs' => $logs, 'users' => User::orderBy('name')->pluck('name', 'id')]);
    }
}
