<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Ai;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Prompts\AgentPrompt;
use Illuminate\Support\Collection;

class DashboardInsightService
{
    /**
     * Generate AI insights from dashboard metrics.
     */
    public function generateInsights(array $metrics, array $charts): array
    {
        $cacheKey = 'dashboard_insights_' . md5(json_encode($metrics) . json_encode($charts));

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($metrics, $charts) {
            try {
                $prompt = $this->buildPrompt($metrics, $charts);

                $agent = new AnonymousAgent(
                    'You are a clinic operations analyst. Provide concise JSON insights based on provided data.',
                    [],
                    []
                );

                $provider = Ai::textProvider('openrouter');

                $agentPrompt = new AgentPrompt(
                    $agent,
                    $prompt,
                    Collection::make([]),
                    $provider,
                    'deepseek/deepseek-chat:free'
                );

                $response = Ai::prompt($agentPrompt);

                $responseText = (string) $response;

                return $this->parseResponse($responseText);
            } catch (\Exception $e) {
                // Fallback if AI call fails
                return $this->fallbackInsights($metrics, $charts);
            }
        });
    }

    /**
     * Build the prompt for AI analysis.
     */
    private function buildPrompt(array $metrics, array $charts): string
    {
        $dailyTrend = $charts['dailyTrend'] ?? [];
        $byBranch = $charts['appointmentsByBranch'] ?? [];
        $byType = $charts['appointmentsByType'] ?? [];

        return <<<PROMPT
You are a clinic operations analyst. Analyze this dental clinic dashboard data and provide concise JSON insights.

**Current Metrics:**
- Today's Appointments: {$metrics['todayAppointments']}
- Pending Queue: {$metrics['pendingAppointments']}
- Active Staff: {$metrics['activeStaffCount']}
- Next 7 Days: {$metrics['upcomingWeekAppointments']}

**7-Day Trend:** {$this->formatChart($dailyTrend)}

**By Branch (30d):** {$this->formatChart($byBranch)}

**By Type (30d):** {$this->formatChart($byType)}

Respond ONLY with valid JSON (no markdown, no extra text):
{
  "keyTrends": ["trend 1", "trend 2", "trend 3"],
  "risks": ["risk 1", "risk 2"],
  "recommendations": ["action 1", "action 2", "action 3"]
}

Keep insights concise, actionable, and specific to clinic operations.
PROMPT;
    }

    /**
     * Format chart data for prompt.
     */
    private function formatChart(array $data): string
    {
        return implode(', ', array_map(
            fn ($item) => "{$item['label']}: {$item['total']}",
            $data
        ));
    }

    /**
     * Parse AI response into structured format.
     */
    private function parseResponse(string $response): array
    {
        try {
            $decoded = json_decode($response, true);

            return [
                'success' => true,
                'keyTrends' => $decoded['keyTrends'] ?? [],
                'risks' => $decoded['risks'] ?? [],
                'recommendations' => $decoded['recommendations'] ?? [],
            ];
        } catch (\Exception $e) {
            return $this->fallbackInsights([], []);
        }
    }

    /**
     * Fallback insights if AI fails.
     */
    private function fallbackInsights(array $metrics, array $charts): array
    {
        return [
            'success' => false,
            'keyTrends' => [
                'Monitor appointment booking trends',
                'Track staff utilization patterns',
            ],
            'risks' => [
                'Pending queue may indicate scheduling backlog',
            ],
            'recommendations' => [
                'Review branch capacity distribution',
                'Consider staff allocation optimization',
            ],
        ];
    }
}
