<?php

namespace App\Console\Commands;

use App\Support\NotificationSamples;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Sends one of every patient-facing notification to an address or number you
 * supply, against an unsaved in-memory patient and appointment.
 *
 * Nothing is written to the database, so this is safe to run against
 * production — useful for checking a template renders before a real patient
 * ever sees it, and for demonstrating the feature without seeding data.
 *
 * The samples themselves live in App\Support\NotificationSamples, shared with
 * the staff Notification Test page.
 */
class TestNotificationsCommand extends Command
{
    protected $signature = 'notifications:test
                            {--to= : Email address and/or mobile number, comma-separated}
                            {--channel=* : Limit to specific channels (mail, sms)}
                            {--only= : Send just one sample by key, e.g. account-created}';

    protected $description = 'Send a sample of each patient notification to a given address or number';

    public function handle(): int
    {
        $targets = collect(explode(',', (string) $this->option('to')))
            ->map(fn (string $value): string => trim($value))
            ->filter()
            ->all();

        if ($targets === []) {
            $this->error('Pass --to with an email address and/or a mobile number, e.g. --to="you@example.com,09171234567".');

            return self::FAILURE;
        }

        $email = collect($targets)->first(fn (string $t): bool => filter_var($t, FILTER_VALIDATE_EMAIL) !== false);
        $phone = collect($targets)->first(fn (string $t): bool => PhoneNumber::isValid($t));

        $channels = $this->option('channel') ?: array_values(array_filter([
            $email ? 'mail' : null,
            $phone ? 'sms' : null,
        ]));

        if ($channels === []) {
            $this->error('Nothing to send on: --to contained neither a valid email address nor a PH mobile number.');

            return self::FAILURE;
        }

        ['patient' => $patient, 'notifications' => $samples] = NotificationSamples::build($email, $phone);

        // On a live provider every extra sample is a billed SMS, so --only lets
        // you verify one template without paying for the other four.
        if ($only = trim((string) $this->option('only'))) {
            if (! array_key_exists($only, $samples)) {
                $this->error("Unknown sample '{$only}'. Valid keys: ".implode(', ', array_keys($samples)).'.');

                return self::FAILURE;
            }

            $samples = [$only => $samples[$only]];
        }

        $this->info(sprintf('Sending %d sample(s) over: %s', count($samples), implode(', ', $channels)));

        foreach ($samples as $label => $notification) {
            Notification::sendNow($patient, $notification, $channels);
            $this->line("  sent: {$label}");
        }

        $this->newLine();
        $this->info('Done. With MAIL_MAILER=log / SMS_PROVIDER=log, check the log rather than an inbox.');

        return self::SUCCESS;
    }
}
