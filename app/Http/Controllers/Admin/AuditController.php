<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditFilterRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Tz;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(AuditFilterRequest $request): View
    {
        $this->authorize('viewAny', AuditLog::class);
        $filters = $request->validated();

        $logs = AuditLog::query()
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['entity_type'] ?? null, fn ($q, $type) => $q->where('entity_type', $type))
            ->when($filters['date_from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Tz::dayStartUtc($d)))
            ->when($filters['date_to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Tz::dayEndUtc($d)))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::orderBy('login')->get(),
            'entities' => AuditLog::query()->distinct()->orderBy('entity_type')->pluck('entity_type'),
        ]);
    }
}
