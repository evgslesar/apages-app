<?php

namespace App\Jobs;

use App\Models\Landing;
use App\Services\LandingBuilderService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rebuilds the compiled payload of a landing off the request path.
 *
 * The job is unique per landing: repeated dispatches for the same landing are
 * collapsed while one is pending, so a burst of admin saves cannot flood the
 * queue with the same expensive Tailwind build.
 */
class BuildLandingJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(public int $landingId) {}

    public function uniqueId(): string
    {
        return (string) $this->landingId;
    }

    public function handle(LandingBuilderService $builder): void
    {
        $landing = Landing::query()->find($this->landingId);

        if (! $landing instanceof Landing) {
            return;
        }

        $builder->build($landing);
    }
}
