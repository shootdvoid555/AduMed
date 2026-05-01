<?php

namespace App\Http\Controllers;

use App\Services\DashboardInsightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DashboardInsightController extends Controller
{
    /**
     * Generate AI insights from dashboard metrics.
     */
    public function generate(Request $request, DashboardInsightService $insightService): JsonResponse
    {
        Log::info('Dashboard insights request received', ['ip' => $request->ip(), 'user_id' => optional($request->user())->id ?? null]);

        Log::debug('Dashboard insights payload', ['payload' => $request->all()]);

        $validated = $request->validate([
            'summary' => 'required|array',
            'summary.todayAppointments' => 'required|integer',
            'summary.pendingAppointments' => 'required|integer',
            'summary.activeStaffCount' => 'required|integer',
            'summary.upcomingWeekAppointments' => 'required|integer',
            'charts' => 'required|array',
            'charts.dailyTrend' => 'required|array',
            'charts.appointmentsByBranch' => 'required|array',
            'charts.appointmentsByType' => 'required|array',
        ]);

        try {
            $insights = $insightService->generateInsights(
                $validated['summary'],
                $validated['charts']
            );

            Log::info('Dashboard insights generated', ['success' => $insights['success'] ?? false]);

            return response()->json($insights);
        } catch (\Throwable $e) {
            Log::error('Dashboard insights failed', ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'error' => 'Insight generation failed'], 500);
        }
    }
}
