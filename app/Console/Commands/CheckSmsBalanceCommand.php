<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Semaphore is prepaid, and it signals an empty balance the same way it signals
 * everything else — HTTP 200 with an error body. Without a balance check the
 * first sign of running out is patients silently not receiving texts.
 */
class CheckSmsBalanceCommand extends Command
{
    protected $signature = 'sms:check-balance {--threshold=50 : Warn when the balance falls below this many credits}';

    protected $description = 'Warn when the Semaphore credit balance is running low';

    public function handle(): int
    {
        if (config('services.sms.provider') !== 'semaphore') {
            $this->line('SMS provider is not Semaphore; nothing to check.');

            return self::SUCCESS;
        }

        try {
            $response = Http::timeout((int) config('services.sms.timeout', 10))
                ->connectTimeout(5)
                ->get('https://api.semaphore.co/api/v4/account', [
                    'apikey' => config('services.sms.api_key'),
                ]);
        } catch (ConnectionException $e) {
            Log::warning('sms:check-balance: could not reach Semaphore.', ['error' => $e->getMessage()]);
            $this->error('Could not reach Semaphore: '.$e->getMessage());

            return self::FAILURE;
        }

        $balance = $response->json('credit_balance');

        if ($response->failed() || ! is_numeric($balance)) {
            Log::warning('sms:check-balance: unreadable balance response.', ['status' => $response->status()]);
            $this->error('Semaphore did not return a readable credit balance.');

            return self::FAILURE;
        }

        $threshold = (int) $this->option('threshold');

        if ((float) $balance < $threshold) {
            Log::warning('sms:check-balance: Semaphore credit balance is low.', [
                'balance' => $balance,
                'threshold' => $threshold,
            ]);
            $this->warn("Semaphore credit balance is low: {$balance} (threshold {$threshold}).");

            return self::SUCCESS;
        }

        $this->info("Semaphore credit balance: {$balance}.");

        return self::SUCCESS;
    }
}
