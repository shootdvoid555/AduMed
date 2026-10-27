<?php

namespace App\Http\Controllers\ClinicStaff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Reports\ReportRange;
use App\Support\Reports\ReportScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'integer'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $range = ReportRange::fromInput($filters['start_date'] ?? null, $filters['end_date'] ?? null);
        $clinicId = ReportScope::clinicLock(null);

        $query = AuditLog::with('user:id,name')
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->when(filled($filters['action'] ?? null), fn ($q) => $q->where('action', 'like', $filters['action'].'%'))
            ->when(filled($filters['user_id'] ?? null), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when($range, fn ($q) => $q->whereBetween('created_at', [$range->start, $range->end]))
            ->latest('created_at');

        $page = $query->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('ClinicStaff/AuditLog', [
            'logs' => $page,
            'filters' => array_merge($filters, $range ? $range->toQuery() : []),
        ]);
    }
}
