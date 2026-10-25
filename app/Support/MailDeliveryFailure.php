<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Student;
use Illuminate\Support\Facades\Log;
use Resend\Exceptions\ErrorException as ResendError;
use Throwable;

/**
 * Logs a failed synchronous email send without anything sensitive.
 *
 * Exception messages are deliberately left out: Resend's echo the request
 * (addresses), and the message itself can carry an activation URL or a reset
 * code. What is logged — purpose, patient key, exception classes and the
 * provider's status code — is enough to tell a timeout from a rejection.
 */
class MailDeliveryFailure
{
    public static function log(string $purpose, Student|Employee $patient, Throwable $e): void
    {
        $classes = [];
        $providerStatus = null;

        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $classes[] = class_basename($current);

            if ($current instanceof ResendError) {
                $providerStatus = $current->getErrorCode();
            }
        }

        Log::error('Email could not be sent.', [
            'purpose' => $purpose,
            'patient_type' => $patient instanceof Student ? 'student' : 'employee',
            'patient_id' => $patient->getKey(),
            'error' => implode(' < ', $classes),
            'provider_status' => $providerStatus,
        ]);
    }
}
