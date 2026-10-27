<?php

namespace App\Services\Reports;

use App\Services\Reports\Definitions as D;

final class ReportRegistry
{
    /** @var array<string, class-string<ReportDefinition>> */
    private const MAP = [
        'disease-trend' => D\DiseaseTrend::class,
        'outbreak-monitoring' => D\OutbreakMonitoring::class,
        'patient-demographics' => D\PatientDemographics::class,
        'inventory-status' => D\InventoryStatus::class,
        'dispensation-summary' => D\DispensationSummary::class,
        'expiring-medicines' => D\ExpiringMedicines::class,
        'foot-traffic' => D\FootTraffic::class,
        'provider-utilization' => D\ProviderUtilization::class,
        'ape-compliance' => D\ApeCompliance::class,
    ];

    public static function find(string $key): ReportDefinition
    {
        abort_unless(isset(self::MAP[$key]), 404);

        return app(self::MAP[$key]);
    }
}
