<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PrivacyConsent;
use App\Models\Student;
use App\Services\Audit\Audit;
use Illuminate\Contracts\Auth\Authenticatable;

final class PrivacyPolicy
{
    /** Must equal privacyConsentVersion in the TypeScript policy file. */
    public const VERSION = '1.0';

    public static function hasConsented(Authenticatable $patient): bool
    {
        [$type, $number] = self::identify($patient);

        if ($type === null) {
            return false;
        }

        return PrivacyConsent::where('patient_type', $type)
            ->where('patient_number', $number)
            ->where('policy_version', self::VERSION)
            ->exists();
    }

    public static function record(Authenticatable $patient, ?string $ip): void
    {
        [$type, $number] = self::identify($patient);

        if ($type === null) {
            return;
        }

        $consent = PrivacyConsent::firstOrCreate(
            ['patient_type' => $type, 'patient_number' => $number, 'policy_version' => self::VERSION],
            ['accepted_at' => now(), 'ip_address' => $ip],
        );

        if (! $consent->wasRecentlyCreated) {
            return;
        }

        // Never the patient name or number here, same rule as a patient cancellation.
        Audit::record(AuditLog::PRIVACY_CONSENT_ACCEPTED, null, [
            'by' => 'patient',
            'patient_type' => $type,
            'policy_version' => self::VERSION,
        ]);
    }

    /** @return array{0: ?string, 1: ?int} */
    private static function identify(Authenticatable $patient): array
    {
        if ($patient instanceof Student) {
            return ['student', $patient->student_number];
        }

        if ($patient instanceof Employee) {
            return ['employee', $patient->employee_number];
        }

        return [null, null];
    }
}
