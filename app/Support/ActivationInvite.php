<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Student;
use App\Notifications\PatientAccountCreatedNotification;
use Throwable;

/**
 * Sends a patient their account-activation invite.
 *
 * The email goes out during the request — a direct call to the mail
 * provider (Resend's REST API in production), not a queued job — so it does
 * not wait for a queue worker or the scheduler. Only the mail channel is
 * sent that way; the SMS stays queued exactly as before.
 *
 * A failed send is not retried here: a timeout is ambiguous (the provider
 * may have accepted it), so retrying could deliver twice. The patient stays
 * pending and staff can send the link again from Patient Management; a
 * second invite is harmless, since the link works only once.
 */
class ActivationInvite
{
    public const SENT = 'sent';

    /** No email on file: nothing to send; the account stays pending. */
    public const NO_EMAIL = 'no-email';

    public const FAILED = 'failed';

    /**
     * @return self::SENT|self::NO_EMAIL|self::FAILED
     */
    public static function sendNow(Student|Employee $patient): string
    {
        $status = self::sendMail($patient);

        // The SMS tells the patient to check their email (or, with none on
        // file, to ask the clinic for one): don't send it for an email that
        // didn't go out.
        if ($status !== self::FAILED) {
            self::queueSms($patient);
        }

        return $status;
    }

    /**
     * The original fully queued delivery, for bulk paths (CSV import) where
     * one provider call per row would run into its rate limit and the
     * request's time limit.
     */
    public static function queue(Student|Employee $patient): void
    {
        $patient->notify(new PatientAccountCreatedNotification($patient));
    }

    private static function sendMail(Student|Employee $patient): string
    {
        $notification = (new PatientAccountCreatedNotification($patient))->onlyChannels(['mail']);

        // via() still decides: no address, no mail.
        if ($notification->via($patient) === []) {
            return self::NO_EMAIL;
        }

        try {
            $patient->notifyNow($notification);
        } catch (Throwable $e) {
            MailDeliveryFailure::log('account-activation', $patient, $e);

            return self::FAILED;
        }

        return self::SENT;
    }

    private static function queueSms(Student|Employee $patient): void
    {
        $patient->notify((new PatientAccountCreatedNotification($patient))->onlyChannels(['sms']));
    }
}
