<?php

namespace App\Console\Commands;

use App\Support\NotificationSamples;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Sends one of every patient-facing notification to an email address you
 * supply, against an unsaved in-memory patient and appointment.
 *
 * Nothing is written to the database, so this is safe to run against
 * production — useful for checking a template renders before a real patient
 * ever sees it, and for demonstrating the feature without seeding data.
 *
 * The samples themselves live in App\Support\NotificationSamples.
 */
class TestNotificationsCommand extends Command
{
    protected $signature = 'notifications:test
                            {--to= : Email address to send the samples to}
                            {--only= : Send just one sample by key, e.g. account-created}';

    protected $description = 'Send a sample of each patient notification to a given email address';

    public function handle(): int
    {
        $email = trim((string) $this->option('to'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Pass --to with a valid email address, e.g. --to="you@example.com".');

            return self::FAILURE;
        }

        ['patient' => $patient, 'notifications' => $samples] = NotificationSamples::build($email);

        if ($only = trim((string) $this->option('only'))) {
            if (! array_key_exists($only, $samples)) {
                $this->error("Unknown sample '{$only}'. Valid keys: ".implode(', ', array_keys($samples)).'.');

                return self::FAILURE;
            }

            $samples = [$only => $samples[$only]];
        }

        $this->info(sprintf('Sending %d sample(s) by email.', count($samples)));

        foreach ($samples as $label => $notification) {
            Notification::sendNow($patient, $notification, ['mail']);
            $this->line("  sent: {$label}");
        }

        $this->newLine();
        $this->info('Done. With MAIL_MAILER=log, check the log rather than an inbox.');

        return self::SUCCESS;
    }
}
