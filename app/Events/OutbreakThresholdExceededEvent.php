<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class OutbreakThresholdExceededEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>  $summary
     * @param  Collection<int, array<string, mixed>>  $outbreakAreas
     */
    public function __construct(
        public array $summary,
        public Collection $outbreakAreas
    ) {}
}
